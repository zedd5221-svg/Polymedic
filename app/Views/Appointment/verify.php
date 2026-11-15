<?= $this->extend('Layouts/AppointmentLayout') ?>
<?= $this->section('AppointmentContent') ?>
<link href="<?= base_url('assets/css/patient-booking.css') ?>" rel="stylesheet">
<?php
/*
 * Email verification: the patient types the 6-digit code we emailed.
 * Expects: $email, $wait (seconds until a new code may be sent), $dev_code (development only).
 */
$error   = session()->getFlashdata('error');
$success = session()->getFlashdata('success');
$x       = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
$mail    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>';
?>
<div class="bk" id="bk">
    <header class="bk-top is-dark">
        <div class="bk-wrap bk-top-inner">
            <a class="bk-brand" href="<?= base_url() ?>">
                <img src="<?= base_url('assets/images/logo4.png') ?>" alt="">
                <span><b>PolyMedic</b><small>Book an appointment</small></span>
            </a>
            <a class="bk-exit" href="<?= base_url() ?>"><?= $x ?><span>Back to home</span></a>
        </div>
    </header>

    <section class="bk-hero">
        <div class="bk-wrap">
            <div class="bk-hero-text">
                <p class="bk-kicker">Confirm your email</p>
                <h1>Check your inbox</h1>
                <p>Enter the 6-digit code we sent. It expires in <?= (int) \App\Models\PatientAccountModel::CODE_TTL ?> minutes.</p>
            </div>
        </div>
    </section>

    <main class="bk-main">
        <div class="bk-wrap">
            <div class="bk-card pv-card">
                <div class="pv-head">
                    <span class="pv-icon" aria-hidden="true"><?= $mail ?></span>
                    <div>
                        <p class="pv-to">Code sent to</p>
                        <p class="pv-email"><?= esc($email) ?></p>
                    </div>
                </div>

                <?php if ($error): ?>
                    <p class="pa-msg pa-msg--error" role="alert"><?= esc($error) ?></p>
                <?php elseif ($success): ?>
                    <p class="pa-msg pa-msg--ok" role="status"><?= esc($success) ?></p>
                <?php endif; ?>

                <?php if (! empty($dev_code)): ?>
                    <p class="pv-dev" role="note">Development mode — your code is <strong><?= esc($dev_code) ?></strong>. In production it is emailed.</p>
                <?php endif; ?>

                <form method="post" action="<?= site_url('appointment/account/verify') ?>" class="pv-form" novalidate>
                    <?= csrf_field() ?>
                    <label class="bk-label" for="pv_code">Verification code</label>
                    <input class="bk-input pv-code" type="text" id="pv_code" name="code" required
                           inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                           autocomplete="one-time-code" placeholder="••••••" autofocus>
                    <button type="submit" class="bk-btn bk-btn-primary pa-submit">Verify and continue</button>
                </form>

                <div class="pv-actions">
                    <form method="post" action="<?= site_url('appointment/account/resend') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="pv-link" id="pvResend" data-wait="<?= (int) $wait ?>" <?= $wait > 0 ? 'disabled' : '' ?>>
                            <?= $wait > 0 ? 'Send a new code in ' . esc(\App\Models\PatientAccountModel::humanWait((int) $wait)) : 'Send a new code' ?>
                        </button>
                    </form>
                    <form method="post" action="<?= site_url('appointment/account/logout') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="pv-link pv-link--muted">Use a different email</button>
                    </form>
                </div>

                <p class="pa-foot">No email? Check your spam folder. Codes can take a minute to arrive.</p>
            </div>
        </div>
    </main>
</div>

<style>
.pv-card { max-width: 440px; margin: 0 auto; padding: 0; overflow: hidden; }
.pv-head { display: flex; gap: .85rem; align-items: center; padding: 1.5rem 1.75rem 0; }
.pv-icon { display: grid; place-items: center; width: 44px; height: 44px; flex-shrink: 0; border-radius: 12px; background: var(--bk-blue-soft); color: var(--bk-blue); }
.pv-icon svg { width: 22px; height: 22px; }
.pv-to { margin: 0; font-size: .8125rem; color: var(--bk-muted); }
.pv-email { margin: 0; font-weight: 700; color: var(--bk-ink); word-break: break-all; }
.pv-card > .pa-msg, .pv-dev { margin: 1.1rem 1.75rem 0; }
.pv-form { padding: 1.25rem 1.75rem 0; }
.pv-code { text-align: center; font-size: 1.6rem; font-weight: 700; letter-spacing: .5em; font-variant-numeric: tabular-nums; padding-left: 1.4rem; }
.pv-dev { padding: .7rem .9rem; border-radius: var(--bk-radius); background: var(--bk-amber-soft); color: var(--bk-amber); font-size: .875rem; }
.pv-actions { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: 1rem 1.75rem 1.4rem; }
.pv-actions form { margin: 0; }
.pv-link { padding: 0; border: 0; background: none; font: inherit; font-size: .875rem; font-weight: 600; color: var(--bk-blue); cursor: pointer; }
.pv-link:disabled { color: var(--bk-faint); cursor: default; }
.pv-link--muted { color: var(--bk-muted); }
.pa-submit { width: 100%; margin-top: 1rem; }
.pa-msg { padding: .75rem .9rem; border-radius: var(--bk-radius); font-size: .9rem; background: var(--bk-blue-soft); color: var(--bk-ink); }
.pa-msg--error { background: var(--bk-red-soft); color: #7f1d1d; }
.pa-msg--ok { background: var(--bk-teal-soft); color: var(--bk-teal-ink); }
.pa-foot { margin: 0; padding: .9rem 1.75rem; border-top: 1px solid var(--bk-line); background: var(--bk-page); font-size: .8125rem; color: var(--bk-muted); text-align: center; }
@media (max-width: 520px) {
    .pv-head, .pv-form { padding-left: 1.1rem; padding-right: 1.1rem; }
    .pv-actions, .pa-foot { padding-left: 1.1rem; padding-right: 1.1rem; }
    .pv-card > .pa-msg, .pv-dev { margin-left: 1.1rem; margin-right: 1.1rem; }
}
</style>

<script>
(function () {
    // Digits only in the code box; submit as soon as 6 digits are in.
    var code = document.getElementById('pv_code');
    code.addEventListener('input', function () {
        code.value = code.value.replace(/\D/g, '').slice(0, 6);
        if (code.value.length === 6) { code.form.requestSubmit ? code.form.requestSubmit() : code.form.submit(); }
    });

    // Resend countdown (matches the server's cooldown)
    var btn = document.getElementById('pvResend');
    var left = parseInt(btn.dataset.wait, 10) || 0;
    if (left > 0) {
        var t = setInterval(function () {
            left--;
            if (left <= 0) { clearInterval(t); btn.disabled = false; btn.textContent = 'Send a new code'; }
            else { btn.textContent = 'Send a new code in ' + (left < 60 ? left + 's' : Math.ceil(left / 60) + ' min'); }
        }, 1000);
    }
})();
</script>
<?= $this->endSection() ?>
