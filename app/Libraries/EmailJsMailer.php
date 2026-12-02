<?php

namespace App\Libraries;

use Config\EmailJS;

/**
 * Sends email through the EmailJS REST API, server to server.
 *
 * The private key (accessToken) is sent from PHP only; nothing secret
 * reaches the browser. Keys live in .env (see Config\EmailJS).
 */
class EmailJsMailer
{
    private EmailJS $config;

    public function __construct(?EmailJS $config = null)
    {
        $this->config = $config ?? config('EmailJS');
    }

    public function isConfigured(): bool
    {
        return $this->config->isConfigured();
    }

    /** Keys are set and this template id is filled in. */
    public function canSend(string $templateId): bool
    {
        return $this->isConfigured() && trim($templateId) !== '';
    }

    /**
     * @param array<string, scalar> $params Template variables, e.g. to_email, code
     */
    public function send(string $templateId, array $params): bool
    {
        if (!$this->isConfigured() || $templateId === '') {
            return false;
        }

        try {
            $response = service('curlrequest', [
                'timeout'     => $this->config->timeout,
                'http_errors' => false,
            ])->post($this->config->endpoint, [
                'json' => [
                    'service_id'      => trim($this->config->serviceId),
                    'template_id'     => trim($templateId),
                    'user_id'         => $this->config->publicKey,
                    'accessToken'     => $this->config->privateKey,
                    // Caller params win, so a template can still set its own from_name.
                    'template_params' => $params + ['from_name' => $this->config->fromName],
                ],
            ]);

            $status = $response->getStatusCode();
            if ($status === 200) {
                return true;
            }

            // EmailJS explains failures in the body (e.g. wrong template id,
            // non-browser API not allowed). Never log the keys themselves.
            log_message('error', 'EmailJS send failed (HTTP ' . $status . '): ' . substr(trim((string) $response->getBody()), 0, 300));
            return false;
        } catch (\Throwable $e) {
            log_message('error', 'EmailJS request error: ' . $e->getMessage());
            return false;
        }
    }

    /** Patient verification code email. */
    public function sendVerificationCode(string $to, string $code, int $minutes): bool
    {
        $clinic = config('Clinic');

        return $this->send($this->config->verifyTemplateId, [
            'to_email'     => $to,
            'code'         => $code,
            'minutes'      => $minutes,
            'clinic_name'  => $clinic->name,
            'clinic_phone' => $clinic->phone,
        ]);
    }
}
