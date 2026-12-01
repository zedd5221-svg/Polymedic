<?php

namespace App\Controllers;

use App\Libraries\PatientName;
use App\Libraries\ResetaUpload;
use App\Models\PatientAccountModel;

/**
 * Patient sign-up / sign-in in front of online booking.
 *
 * appointment/account          Create account | Sign in
 * appointment/account/verify   Enter the 6-digit code sent by email
 *
 * Anti-spam layers: email code verification, per-IP rate limits, login
 * lockout, a hidden bot-trap field, a minimum form-fill time, and the
 * booking caps in PatientAccountModel::bookingLimitError().
 */
class PatientAccount extends BaseController
{
    private const FORM_TS_KEY = 'patient_form_ts';
    private const MIN_FILL_SECONDS = 3;

    private PatientAccountModel $accounts;

    public function __construct()
    {
        $this->accounts = new PatientAccountModel();
    }

    /** The signed-in, verified patient account, or null. */
    public static function current(): ?array
    {
        $id = (int) session()->get(PatientAccountModel::SESSION_KEY);
        if ($id <= 0) {
            return null;
        }
        $account = (new PatientAccountModel())->find($id);
        if (!$account || (int) $account['is_verified'] !== 1) {
            session()->remove(PatientAccountModel::SESSION_KEY);
            return null;
        }
        return $account;
    }

    /* =========================================================
       PAGES
       ========================================================= */

    public function index()
    {
        if (self::current()) {
            return redirect()->to(base_url('appointment/book'));
        }

        session()->set(self::FORM_TS_KEY, time());

        return view('Appointment/account', [
            'tab' => $this->request->getGet('tab') === 'signin' ? 'signin' : (session()->getFlashdata('tab') ?: 'signup'),
        ]);
    }

    /** The patient's own appointments (the only page a temporary account
     *  with a pending appointment can use). */
    public function appointments()
    {
        $account = self::current();
        if (!$account) {
            return redirect()->to(base_url('appointment/account?tab=signin'))
                             ->with('info', 'Sign in to see your appointments.');
        }

        return view('Appointment/my_appointments', [
            'account'      => $account,
            'appointments' => $this->accounts->appointmentsFor((int) $account['id']),
            'limitMessage' => $this->accounts->bookingLimitError((int) $account['id']),
        ]);
    }

    /** A photo of a doctor's request the signed-in patient attached to their own booking. */
    public function reseta($id, $n = 1)
    {
        $account = self::current();
        if (!$account) {
            return redirect()->to(base_url('appointment/account?tab=signin'));
        }

        $appointment = db_connect()->table('appointments')
            ->where('id', (int) $id)
            ->where('patient_account_id', (int) $account['id'])
            ->get()->getRowArray();
        if (!$appointment) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        }

        return ResetaUpload::respond($appointment, max(0, (int) $n - 1));
    }

    public function verify()
    {
        $account = $this->pendingAccount();
        if (!$account) {
            return redirect()->to(base_url('appointment/account'))->with('error', 'Create an account or sign in first.');
        }

        return view('Appointment/verify', [
            'email'    => $account['email'],
            'wait'     => PatientAccountModel::resendWait($account),
            'dev_code' => session()->getFlashdata('dev_code'),
        ]);
    }

    /* =========================================================
       ACTIONS
       ========================================================= */

    public function register()
    {
        if ($blocked = $this->guard('register', 5, 3600, true)) {
            return $blocked;
        }

        [$fullName, $nameError] = PatientName::fromRequest($this->request, 'full_name');
        $contact  = trim((string) $this->request->getPost('contact_number'));
        $email    = PatientAccountModel::normaliseEmail((string) $this->request->getPost('email'));
        $password = (string) $this->request->getPost('password');
        $confirm  = (string) $this->request->getPost('password_confirm');

        $back = fn (string $msg) => redirect()->to(base_url('appointment/account'))->withInput()
                                              ->with('error', $msg)->with('tab', 'signup');

        if ($nameError !== null) {
            return $back($nameError);
        }
        if (mb_strlen($fullName) > 150) {
            return $back('That name is too long.');
        }
        // Philippine mobile, stored as 09XXXXXXXXX. Accepts 0912…, 912… or +63912….
        $digits = preg_replace('/\D/', '', $contact);
        if (strlen($digits) === 12 && str_starts_with($digits, '63')) {
            $digits = substr($digits, 2);
        }
        $digits = ltrim($digits, '0');
        if (!preg_match('/^9\d{9}$/', $digits)) {
            return $back('Enter your mobile number after +63, e.g. 912 345 6789.');
        }
        $contact = '0' . $digits;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            return $back('Enter a valid email address.');
        }
        if ($error = PatientAccountModel::passwordError($password)) {
            return $back($error);
        }
        if (!hash_equals($password, $confirm)) {
            return $back('The two passwords do not match.');
        }

        $this->accounts->purgeUnverified();
        $existing = $this->accounts->findByEmail($email);

        // One account per mailbox. Gmail look-alikes (dots, +tags) count as
        // the same address — see PatientAccountModel::canonicalEmail().
        if ($existing && (int) $existing['is_verified'] === 1) {
            log_message('info', 'Sign-up blocked: email already connected to patient account #' . $existing['id']);
            return redirect()->to(base_url('appointment/account?tab=signin'))->withInput()
                             ->with('email_taken', [
                                 'gmail'   => str_ends_with(PatientAccountModel::canonicalEmail($email), '@gmail.com'),
                                 'pending' => PatientAccountModel::isTemporary($existing),
                             ])
                             ->with('tab', 'signin');
        }

        $profile = [
            'full_name'       => $fullName,
            'contact_number'  => $contact,
            'email'           => $email,
            'email_canonical' => PatientAccountModel::canonicalEmail($email),
            'password_hash'   => password_hash($password, PASSWORD_DEFAULT),
        ];

        if ($existing) {
            // Unverified earlier attempt: take the new details, send a new code.
            $this->accounts->update($existing['id'], $profile);
            $account = $this->accounts->find($existing['id']);
        } else {
            $id = $this->accounts->insert($profile + [
                'is_verified' => 0,
                'status'      => PatientAccountModel::STATUS_TEMPORARY,
                'created_ip'  => $this->request->getIPAddress(),
            ]);
            $account = $this->accounts->find($id);
        }

        return $this->sendCodeAndGo($account);
    }

    public function login()
    {
        if ($blocked = $this->guard('login', 10, 600, true)) {
            return $blocked;
        }

        $email    = PatientAccountModel::normaliseEmail((string) $this->request->getPost('email'));
        $password = (string) $this->request->getPost('password');
        $fail     = fn (string $msg) => redirect()->to(base_url('appointment/account?tab=signin'))->withInput()
                                                  ->with('error', $msg)->with('tab', 'signin');

        $account = $email !== '' ? $this->accounts->findByEmail($email) : null;

        if ($account && PatientAccountModel::isLocked($account)) {
            $wait = strtotime($account['locked_until']) - time();
            return $fail('Too many wrong passwords. Try again in ' . PatientAccountModel::humanWait($wait) . '.');
        }

        if (!$account || !password_verify($password, $account['password_hash'])) {
            if ($account) {
                $fails = (int) $account['failed_logins'] + 1;
                $this->accounts->update($account['id'], [
                    'failed_logins' => $fails >= PatientAccountModel::MAX_FAILED_LOGINS ? 0 : $fails,
                    'locked_until'  => $fails >= PatientAccountModel::MAX_FAILED_LOGINS
                        ? date('Y-m-d H:i:s', time() + PatientAccountModel::LOCK_MINUTES * 60) : null,
                ]);
            }
            // Same message whether or not the email exists.
            return $fail('Email or password is not correct.');
        }

        $this->accounts->update($account['id'], ['failed_logins' => 0, 'locked_until' => null]);

        if ((int) $account['is_verified'] !== 1) {
            return $this->sendCodeAndGo($this->accounts->find($account['id']));
        }

        return $this->signIn($account);
    }

    public function verifySubmit()
    {
        if ($blocked = $this->guard('verify', 10, 600)) {
            return $blocked;
        }

        $account = $this->pendingAccount();
        if (!$account) {
            return redirect()->to(base_url('appointment/account'))->with('error', 'Your session expired. Sign in again.');
        }

        $result = $this->accounts->checkCode($account, (string) $this->request->getPost('code'));
        if (!$result['ok']) {
            return redirect()->to(base_url('appointment/account/verify'))->with('error', $result['message']);
        }

        return $this->signIn($this->accounts->find($account['id']), 'Email verified. You can book your appointment now.');
    }

    public function resend()
    {
        if ($blocked = $this->guard('resend', 10, 3600)) {
            return $blocked;
        }

        $account = $this->pendingAccount();
        if (!$account) {
            return redirect()->to(base_url('appointment/account'))->with('error', 'Your session expired. Sign in again.');
        }

        $result = $this->accounts->issueCode($account);
        $redirect = redirect()->to(base_url('appointment/account/verify'))
                              ->with($result['ok'] ? 'success' : 'error', $result['message']);
        return $result['dev_code'] ? $redirect->with('dev_code', $result['dev_code']) : $redirect;
    }

    public function logout()
    {
        session()->remove([PatientAccountModel::SESSION_KEY, PatientAccountModel::PENDING_KEY, 'appointment_data']);
        return redirect()->to(base_url('appointment/account?tab=signin'))->with('success', 'You are signed out.');
    }

    /* =========================================================
       HELPERS
       ========================================================= */

    /**
     * Per-IP rate limit, plus (for the sign-up / sign-in forms) the bot
     * trap and minimum fill time. Returns a redirect when blocked.
     */
    private function guard(string $action, int $capacity, int $seconds, bool $formChecks = false)
    {
        $ip  = $this->request->getIPAddress();
        $key = 'patient_' . $action . '_' . md5($ip);

        if (!service('throttler')->check($key, $capacity, $seconds)) {
            log_message('warning', "Patient {$action} rate-limited for {$ip}");
            return redirect()->to(base_url('appointment/account'))
                             ->with('error', 'Too many attempts from your network. Please wait a few minutes and try again.');
        }

        if ($formChecks) {
            // Bots fill in every field, including this hidden one.
            if (trim((string) $this->request->getPost('website')) !== '') {
                log_message('warning', "Patient {$action}: bot trap filled from {$ip}");
                return redirect()->to(base_url('appointment/account'))->with('error', 'Something went wrong. Please try again.');
            }
            // Humans take more than a few seconds to fill the form.
            $shown = (int) session()->get(self::FORM_TS_KEY);
            if ($shown === 0 || time() - $shown < self::MIN_FILL_SECONDS) {
                session()->set(self::FORM_TS_KEY, time());
                return redirect()->to(base_url('appointment/account'))->withInput()
                                 ->with('error', 'Please take a moment to check your details, then try again.');
            }
        }

        return null;
    }

    private function pendingAccount(): ?array
    {
        $id = (int) session()->get(PatientAccountModel::PENDING_KEY);
        return $id > 0 ? $this->accounts->find($id) : null;
    }

    private function sendCodeAndGo(array $account)
    {
        session()->set(PatientAccountModel::PENDING_KEY, (int) $account['id']);

        $result   = $this->accounts->issueCode($account);
        $redirect = redirect()->to(base_url('appointment/account/verify'))
                              ->with($result['ok'] ? 'success' : 'error', $result['message']);
        return $result['dev_code'] ? $redirect->with('dev_code', $result['dev_code']) : $redirect;
    }

    private function signIn(array $account, string $message = 'Signed in.')
    {
        session()->regenerate(true);
        session()->remove(PatientAccountModel::PENDING_KEY);
        session()->set(PatientAccountModel::SESSION_KEY, (int) $account['id']);
        $this->accounts->update($account['id'], ['last_login_at' => date('Y-m-d H:i:s')]);

        return redirect()->to(base_url('appointment/book'))->with('success', $message);
    }
}
