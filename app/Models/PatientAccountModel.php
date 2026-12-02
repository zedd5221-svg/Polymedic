<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Patient accounts for online booking.
 *
 * Rules (anti-spam):
 *  - A booking needs a VERIFIED account: the patient proves the email is
 *    theirs by entering a 6-digit code sent to it.
 *  - Codes: valid CODE_TTL minutes, MAX_CODE_ATTEMPTS wrong tries, a new
 *    code at most every RESEND_COOLDOWN seconds and MAX_SENDS_PER_HOUR.
 *  - Sign-in: MAX_FAILED_LOGINS wrong passwords lock the account for LOCK_MINUTES.
 *  - Unverified sign-ups are deleted after UNVERIFIED_TTL_HOURS.
 *  - One appointment at a time: an account can book again only after the
 *    visit AND once that visit's lab / x-ray results are finished.
 *    At most MAX_BOOKINGS_PER_DAY bookings in 24 hours.
 */
class PatientAccountModel extends Model
{
    protected $table         = 'patient_accounts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'full_name', 'contact_number', 'email', 'email_canonical', 'password_hash', 'is_verified', 'verified_at',
        'status', 'patient_id', 'approved_at',
        'code_hash', 'code_expires_at', 'code_attempts', 'code_sent_at', 'code_sends', 'code_window_start',
        'failed_logins', 'locked_until', 'last_login_at', 'created_ip',
    ];

    public const CODE_TTL             = 15;   // minutes
    public const MAX_CODE_ATTEMPTS    = 5;
    public const RESEND_COOLDOWN      = 60;   // seconds
    public const MAX_SENDS_PER_HOUR   = 5;
    public const MAX_FAILED_LOGINS    = 5;
    public const LOCK_MINUTES         = 15;
    public const UNVERIFIED_TTL_HOURS = 24;
    public const MAX_BOOKINGS_PER_DAY = 5;

    /**
     * Account lifecycle: a new account is TEMPORARY. Approving its appointment
     * only confirms the booking. When the patient arrives and the receptionist
     * presses Start (which records the cash payment), the patient has VISITED:
     * the account becomes REGULAR and is linked to the official patient record.
     * Either way, one open appointment at a time.
     */
    public const STATUS_TEMPORARY = 'temporary';
    public const STATUS_REGULAR   = 'regular';

    /** Appointment statuses that count as "active" (not finished or cancelled). */
    public const ACTIVE_APPT = ['pending', 'approved', 'late'];

    /** Session key holding the signed-in, verified patient's account id. */
    public const SESSION_KEY  = 'patient_account_id';
    /** Session key holding the account that is waiting for its code. */
    public const PENDING_KEY  = 'patient_pending_id';

    public static function normaliseEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /** Why a password is not acceptable, or null. */
    public static function passwordError(string $password): ?string
    {
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Use at least 8 characters with both letters and numbers.';
        }
        if (strlen($password) > 72) {
            return 'Use 72 characters or fewer.';
        }
        return null;
    }

    /**
     * The address as the mailbox sees it, for duplicate checks: Gmail
     * ignores dots and anything after "+", so john.doe+x@gmail.com and
     * johndoe@googlemail.com are the same inbox as johndoe@gmail.com.
     */
    public static function canonicalEmail(string $email): string
    {
        $email = self::normaliseEmail($email);
        if (!str_contains($email, '@')) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2);
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local  = str_replace('.', '', explode('+', $local, 2)[0]);
            $domain = 'gmail.com';
        }
        return $local . '@' . $domain;
    }

    public function findByEmail(string $email): ?array
    {
        return $this->where('email_canonical', self::canonicalEmail($email))->first();
    }

    public static function isTemporary(array $account): bool
    {
        return ($account['status'] ?? self::STATUS_TEMPORARY) !== self::STATUS_REGULAR;
    }

    /** Every appointment booked from this account, newest first. */
    public function appointmentsFor(int $accountId): array
    {
        AppointmentModel::expireOverdue();

        $db   = db_connect();
        $rows = $db->table('appointments')
            ->select('id, reference_number, appointment_date, appointment_time, service_type, lab_services, xray_services, visit_reason, reseta_images, status, created_at')
            ->where('patient_account_id', $accountId)
            ->orderBy('appointment_date', 'DESC')
            ->orderBy('appointment_time', 'DESC')
            ->get()->getResultArray();
        if ($rows === []) {
            return [];
        }

        // Lab / x-ray requests created at the visit, and how many are done.
        $progress = [];
        $reqs = $db->table('diagnostic_requests')
            ->select("appointment_id, COUNT(*) AS total, SUM(status <> 'pending') AS started, SUM(status IN ('completed','released')) AS finished", false)
            ->whereIn('appointment_id', array_column($rows, 'id'))
            ->where('status !=', 'cancelled')
            ->groupBy('appointment_id')
            ->get()->getResultArray();
        foreach ($reqs as $r) {
            $progress[(int) $r['appointment_id']] = [(int) $r['total'], (int) $r['started'], (int) $r['finished']];
        }

        foreach ($rows as &$a) {
            [$total, $started, $finished] = $progress[(int) $a['id']] ?? [0, 0, 0];
            $a['stage']   = self::stage((string) $a['status'], $total, $started, $finished);
            $a['is_open'] = in_array($a['stage'], ['pending', 'approved', 'visited'], true);
        }
        return $rows;
    }

    /**
     * The receptionist pressed Start on a lab / x-ray request (cash payment
     * recorded). If it came from an online-booked appointment, the patient
     * has visited: upgrade and link the account.
     */
    public static function visitedFromRequest(array $request): void
    {
        $appointmentId = (int) ($request['appointment_id'] ?? 0);
        if ($appointmentId <= 0) {
            return;
        }
        try {
            $appointment = db_connect()->table('appointments')->where('id', $appointmentId)->get()->getRowArray();
            if (!$appointment || empty($appointment['patient_account_id'])) {
                return;
            }
            $patient = (new PatientModel())->findOrCreateFromAppointment($appointment);
            self::convertFromAppointment($appointment, $patient ?: null);
        } catch (\Throwable $e) {
            // Never let the account upgrade break the Start action.
            log_message('error', 'Account upgrade after Start failed: ' . $e->getMessage());
        }
    }

    /**
     * The patient visited (see visitedFromRequest): if the appointment was
     * booked from a temporary account, make the account regular and link it
     * to the official patient record.
     */
    public static function convertFromAppointment(array $appointment, ?array $patient): void
    {
        $accountId = (int) ($appointment['patient_account_id'] ?? 0);
        if ($accountId <= 0) {
            return;
        }
        $model   = new self();
        $account = $model->find($accountId);
        if (!$account) {
            return;
        }
        $update = [];
        if (self::isTemporary($account)) {
            $update['status']      = self::STATUS_REGULAR;
            $update['approved_at'] = date('Y-m-d H:i:s');
        }
        if (!empty($patient['id']) && empty($account['patient_id'])) {
            $update['patient_id'] = (int) $patient['id'];
        }
        if ($update !== []) {
            $model->update($accountId, $update);
            log_message('info', 'Patient account #' . $accountId . ' visited, now regular' . (!empty($patient['patient_code']) ? ' and linked to ' . $patient['patient_code'] : ''));
        }
    }

    /** Remove sign-ups that never verified their email. */
    public function purgeUnverified(): void
    {
        $this->where('is_verified', 0)
             ->where('created_at <', date('Y-m-d H:i:s', time() - self::UNVERIFIED_TTL_HOURS * 3600))
             ->delete();
    }

    public static function isLocked(array $account): bool
    {
        return !empty($account['locked_until']) && strtotime($account['locked_until']) > time();
    }

    /* ------------------------------------------------------------
       ONE-TIME CODE
       ------------------------------------------------------------ */

    /**
     * Seconds until another code may be sent (0 = now). Also enforces
     * the hourly cap: returns the wait until the window resets.
     */
    public static function resendWait(array $account): int
    {
        $now = time();
        if (!empty($account['code_window_start'])
            && $now - strtotime($account['code_window_start']) < 3600
            && (int) $account['code_sends'] >= self::MAX_SENDS_PER_HOUR) {
            return 3600 - ($now - strtotime($account['code_window_start']));
        }
        if (!empty($account['code_sent_at'])) {
            $since = $now - strtotime($account['code_sent_at']);
            if ($since < self::RESEND_COOLDOWN) {
                return self::RESEND_COOLDOWN - $since;
            }
        }
        return 0;
    }

    /**
     * Create a new code, store its hash, and email it.
     *
     * @return array{ok: bool, message: string, dev_code: ?string}
     *         dev_code is set only outside production when mail could
     *         not be delivered, so the flow can be tested locally.
     */
    public function issueCode(array $account): array
    {
        $wait = self::resendWait($account);
        if ($wait > 0) {
            return ['ok' => false, 'message' => 'Please wait ' . self::humanWait($wait) . ' before asking for another code.', 'dev_code' => null];
        }

        $code   = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now    = date('Y-m-d H:i:s');
        $window = (!empty($account['code_window_start']) && time() - strtotime($account['code_window_start']) < 3600)
            ? $account['code_window_start'] : $now;
        $sends  = $window === $now ? 1 : (int) $account['code_sends'] + 1;

        $this->update($account['id'], [
            'code_hash'         => password_hash($code, PASSWORD_DEFAULT),
            'code_expires_at'   => date('Y-m-d H:i:s', time() + self::CODE_TTL * 60),
            'code_attempts'     => 0,
            'code_sent_at'      => $now,
            'code_sends'        => $sends,
            'code_window_start' => $window,
        ]);

        if ($this->mailCode($account['email'], $code)) {
            return ['ok' => true, 'message' => 'We sent a 6-digit code to ' . $account['email'] . '.', 'dev_code' => null];
        }

        if (ENVIRONMENT !== 'production') {
            log_message('warning', 'Patient verification email not sent (mail not configured). Dev code for ' . $account['email'] . ': ' . $code);
            return ['ok' => true, 'message' => 'Email is not set up on this server, so the code is shown below (development mode only).', 'dev_code' => $code];
        }

        log_message('error', 'Patient verification email could not be sent to ' . $account['email']);
        return ['ok' => false, 'message' => 'We could not send the verification email right now. Please try again later or call the clinic to book.', 'dev_code' => null];
    }

    /**
     * Check a code typed by the patient.
     *
     * @return array{ok: bool, message: string}
     */
    public function checkCode(array $account, string $code): array
    {
        $code = preg_replace('/\D/', '', $code);

        if (empty($account['code_hash']) || empty($account['code_expires_at'])) {
            return ['ok' => false, 'message' => 'Ask for a new code.'];
        }
        if (strtotime($account['code_expires_at']) < time()) {
            return ['ok' => false, 'message' => 'This code has expired. Ask for a new one.'];
        }
        if ((int) $account['code_attempts'] >= self::MAX_CODE_ATTEMPTS) {
            return ['ok' => false, 'message' => 'Too many wrong codes. Ask for a new one.'];
        }

        if (strlen($code) !== 6 || !password_verify($code, $account['code_hash'])) {
            $tries = (int) $account['code_attempts'] + 1;
            $this->update($account['id'], ['code_attempts' => $tries]);
            $left = self::MAX_CODE_ATTEMPTS - $tries;
            return ['ok' => false, 'message' => $left > 0
                ? 'That code is not right. ' . $left . ' ' . ($left === 1 ? 'try' : 'tries') . ' left.'
                : 'Too many wrong codes. Ask for a new one.'];
        }

        $this->update($account['id'], [
            'is_verified'     => 1,
            'verified_at'     => date('Y-m-d H:i:s'),
            'code_hash'       => null,
            'code_expires_at' => null,
            'code_attempts'   => 0,
        ]);

        return ['ok' => true, 'message' => 'Email verified.'];
    }

    /**
     * Email the code. EmailJS (keys in .env) is used when configured;
     * otherwise the CodeIgniter mailer (SMTP settings in .env).
     */
    private function mailCode(string $to, string $code): bool
    {
        $emailJs = new \App\Libraries\EmailJsMailer();
        if ($emailJs->canSend(config('EmailJS')->verifyTemplateId)) {
            return $emailJs->sendVerificationCode($to, $code, self::CODE_TTL);
        }

        $config = config('Email');
        if (trim($config->fromEmail) === '' || ($config->protocol === 'smtp' && trim($config->SMTPHost) === '')) {
            return false;
        }

        $clinic = config('Clinic');
        try {
            $email = service('email');
            $email->setFrom($config->fromEmail, $config->fromName !== '' ? $config->fromName : $clinic->name);
            $email->setTo($to);
            $email->setSubject('Your ' . $clinic->name . ' verification code: ' . $code);
            $email->setMailType('html');
            $email->setMessage(
                '<div style="font-family:Arial,sans-serif;font-size:15px;color:#141C24">'
                . '<p>Use this code to verify your email and book your appointment:</p>'
                . '<p style="font-size:28px;font-weight:700;letter-spacing:6px;margin:16px 0">' . $code . '</p>'
                . '<p style="color:#5D6E80">It expires in ' . self::CODE_TTL . ' minutes. If you did not ask for it, you can ignore this email.</p>'
                . '<p style="color:#5D6E80">' . esc($clinic->name) . ' · ' . esc($clinic->phone) . '</p>'
                . '</div>'
            );
            return (bool) $email->send(false);
        } catch (\Throwable $e) {
            log_message('error', 'Verification email error: ' . $e->getMessage());
            return false;
        }
    }

    public static function humanWait(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' second' . ($seconds === 1 ? '' : 's');
        }
        $m = (int) ceil($seconds / 60);
        return $m . ' minute' . ($m === 1 ? '' : 's');
    }

    /* ------------------------------------------------------------
       BOOKING LIMITS
       ------------------------------------------------------------ */

    /**
     * Why this account may not book right now, or null.
     *
     * One appointment at a time: the account is blocked while it has an
     * OPEN appointment — booked but not yet visited, or visited but the
     * lab / x-ray results are not finished yet (see isOpen()).
     */
    public function bookingLimitError(int $accountId): ?string
    {
        $account = $this->find($accountId);

        foreach ($this->appointmentsFor($accountId) as $a) {
            if (!$a['is_open']) {
                continue;
            }
            $when = strtotime($a['appointment_date'] . ' ' . $a['appointment_time']);
            $on   = date('F j, Y', $when) . ' at ' . date('g:i A', $when);

            if ($a['stage'] === 'visited') {
                return 'Your results from your visit on ' . date('F j, Y', $when) . ' are not ready yet. '
                     . 'You can book your next appointment once your results are released.';
            }
            if ($account && self::isTemporary($account)) {
                return 'Your account must be approved first before you can book another appointment. '
                     . 'It is approved when you visit PolyMedic for your appointment on ' . $on . '.';
            }
            return 'You already have an appointment on ' . $on . ' (Ref. ' . $a['reference_number'] . '). '
                 . 'Only one appointment is allowed at a time — you can book again after your visit, once your results are ready.';
        }

        $today = db_connect()->table('appointments')
            ->where('patient_account_id', $accountId)
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 86400))
            ->countAllResults();
        if ($today >= self::MAX_BOOKINGS_PER_DAY) {
            return 'This account has made too many bookings today. Please try again tomorrow or call the clinic.';
        }

        return null;
    }

    /**
     * Where an appointment is in the visit:
     *  pending    booked, waiting for the clinic to confirm (or late)
     *  approved   confirmed by staff, patient has not come in yet
     *  visited    receptionist pressed Start (cash paid), results in progress
     *  completed  every lab / x-ray request is completed or released
     *  closed     cancelled, no-show or expired (12 h past the booked time)
     * pending / approved / visited block a new booking.
     */
    private static function stage(string $status, int $requests, int $started, int $finished): string
    {
        if (in_array($status, ['pending', 'late'], true)) {
            return 'pending';
        }
        if ($status !== 'approved') {
            return 'closed';
        }
        if ($requests === 0) {
            return 'approved';
        }
        if ($started === 0) {
            return 'approved';
        }
        return $finished >= $requests ? 'completed' : 'visited';
    }

    /** Upcoming appointments of an account (for the booking page header). */
    public function upcomingFor(int $accountId): array
    {
        AppointmentModel::expireOverdue();

        return db_connect()->table('appointments')
            ->select('reference_number, appointment_date, appointment_time, status')
            ->where('patient_account_id', $accountId)
            ->whereIn('status', ['pending', 'approved', 'late'])
            ->where('appointment_date >=', date('Y-m-d'))
            ->orderBy('appointment_date', 'ASC')
            ->orderBy('appointment_time', 'ASC')
            ->get()->getResultArray();
    }
}
