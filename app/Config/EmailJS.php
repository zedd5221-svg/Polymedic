<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/*
 * EmailJS (https://www.emailjs.com) — used to email patient verification codes.
 *
 * Every value comes from .env (never commit real keys):
 *
 *   emailjs.serviceId          = service_xxxxxxx
 *   emailjs.verifyTemplateId   = template_xxxxxxx   (verification code)
 *   emailjs.approvedTemplateId = template_xxxxxxx   (appointment approved)
 *   emailjs.publicKey          = your public key   (Account > General)
 *   emailjs.privateKey         = your private key  (Account > General)
 *
 * The app calls EmailJS from the SERVER, never from the browser, so the
 * code is never exposed to the page. In the EmailJS dashboard turn on
 * Account > Security > "Allow EmailJS API for non-browser applications".
 */
class EmailJS extends BaseConfig
{
    public string $endpoint         = 'https://api.emailjs.com/api/v1.0/email/send';
    public string $serviceId        = '';
    public string $verifyTemplateId = '';
    public string $approvedTemplateId = '';
    public string $publicKey        = '';
    public string $privateKey       = '';
    public int    $timeout          = 10;   // seconds

    /**
     * Sender name sent to every template as {{from_name}}. In each EmailJS
     * template set Settings > "From Name" to {{from_name}} for it to show.
     * Override with emailjs.fromName in .env.
     */
    public string $fromName         = 'Polymedic Diagnostic Center (Do Not Reply)';

    /** Service and keys are set (each email also needs its own template id). */
    public function isConfigured(): bool
    {
        return trim($this->serviceId) !== '' && $this->publicKey !== '' && $this->privateKey !== '';
    }
}
