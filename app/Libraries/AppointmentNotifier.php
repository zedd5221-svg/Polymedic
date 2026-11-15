<?php

namespace App\Libraries;

/**
 * Emails the patient when staff approve their appointment.
 *
 * Uses the EmailJS "approved" template when it is set in .env
 * (emailjs.approvedTemplateId), otherwise the SMTP settings in
 * Config\Email. A failed email never blocks the approval itself.
 */
class AppointmentNotifier
{
    /**
     * @param array      $appointment Row as it was before approval
     * @param array|null $patient     Official patient record (for the patient code)
     * @return string Short note for the staff flash message ('' when nothing to say)
     */
    public static function approved(array $appointment, ?array $patient = null): string
    {
        // Approving twice must not email twice.
        if (($appointment['status'] ?? '') === 'approved') {
            return '';
        }

        $to = strtolower(trim((string) ($appointment['email'] ?? '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return '(No patient email on file — not notified.)';
        }

        $params = self::params($appointment, $patient, $to);

        $mailer = new EmailJsMailer();
        $sent   = $mailer->canSend(config('EmailJS')->approvedTemplateId)
            ? $mailer->send(config('EmailJS')->approvedTemplateId, $params)
            : self::sendSmtp($params);

        if (!$sent) {
            log_message('error', 'Approval email not sent for appointment ' . ($appointment['reference_number'] ?? '#' . ($appointment['id'] ?? '?')));
            return '(The approval email could not be sent — please inform the patient.)';
        }

        return 'The patient was notified by email.';
    }

    /** Template variables, shared by EmailJS and SMTP. */
    private static function params(array $appointment, ?array $patient, string $to): array
    {
        $clinic   = config('Clinic');
        $when     = strtotime(($appointment['appointment_date'] ?? '') . ' ' . ($appointment['appointment_time'] ?? ''));
        $services = [];
        foreach (['lab_services', 'xray_services'] as $col) {
            $list = json_decode((string) ($appointment[$col] ?? ''), true);
            foreach (is_array($list) ? $list : [] as $s) {
                $s = trim(stripslashes((string) $s));
                if ($s !== '') {
                    $services[] = $s;
                }
            }
        }

        return [
            'to_email'       => $to,
            'patient_name'   => trim((string) ($appointment['full_name'] ?? '')) ?: 'Patient',
            'reference'      => (string) ($appointment['reference_number'] ?? ''),
            'date'           => $when ? date('l, F j, Y', $when) : '',
            'time'           => $when ? date('g:i A', $when) : '',
            'services'       => $services ? implode(', ', $services) : 'As discussed at the clinic',
            'patient_code'   => (string) ($patient['patient_code'] ?? ''),
            'account_url'    => base_url('appointment/my'),
            'clinic_name'    => $clinic->name,
            'clinic_phone'   => $clinic->phone,
            'clinic_address' => $clinic->address,
        ];
    }

    private static function sendSmtp(array $p): bool
    {
        $config = config('Email');
        if (trim($config->fromEmail) === '' || ($config->protocol === 'smtp' && trim($config->SMTPHost) === '')) {
            return false;
        }

        $row = static fn (string $label, string $value) => $value === '' ? '' :
            '<tr><td style="padding:4px 16px 4px 0;color:#5D6E80">' . $label . '</td><td style="padding:4px 0;font-weight:600">' . esc($value) . '</td></tr>';

        try {
            $email = service('email');
            $email->setFrom($config->fromEmail, $config->fromName !== '' ? $config->fromName : $p['clinic_name']);
            $email->setTo($p['to_email']);
            $email->setSubject('Your appointment is approved — ' . $p['reference']);
            $email->setMailType('html');
            $email->setMessage(
                '<div style="font-family:Arial,sans-serif;font-size:15px;color:#141C24;max-width:520px">'
                . '<p>Hi ' . esc($p['patient_name']) . ',</p>'
                . '<p>Your appointment at <b>' . esc($p['clinic_name']) . '</b> has been approved and confirmed.</p>'
                . '<table style="border-collapse:collapse;margin:12px 0">'
                . $row('Reference', $p['reference']) . $row('Date', $p['date']) . $row('Time', $p['time'])
                . $row('Services', $p['services']) . $row('Patient code', $p['patient_code'])
                . '</table>'
                . '<p>Please come in on your appointment date and bring your doctor\'s request. Payment is cash at the clinic.</p>'
                . '<p>You can check your appointment any time: <a href="' . esc($p['account_url'], 'attr') . '">My appointments</a>.</p>'
                . '<p style="color:#5D6E80">' . esc($p['clinic_name']) . ' · ' . esc($p['clinic_address']) . ' · ' . esc($p['clinic_phone']) . '</p>'
                . '</div>'
            );
            return (bool) $email->send(false);
        } catch (\Throwable $e) {
            log_message('error', 'Approval email error: ' . $e->getMessage());
            return false;
        }
    }
}
