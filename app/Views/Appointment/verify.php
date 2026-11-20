<?= $this->extend('Layouts/AppointmentLayout') ?>
<?= $this->section('AppointmentContent') ?>
<link href="<?= base_url('assets/css/patient-booking.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/patient-booking.css') ?: '1' ?>" rel="stylesheet">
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
            <?= view('partials/journey', ['current' => 2]) ?>
            <div class="bk-hero-text">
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
                    <label class="bk-label" for="pv_code">6-digit code</label>
                    <!-- One real input (so paste and the phone's "from Messages/Mail" autofill work)
                         drawn as six boxes -->
                    <div class="pv-otp" id="pvOtp">
                        <input class="pv-code" type="text" id="pv_code" name="code" required
                               inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                               autocomplete="one-time-code" aria-describedby="pv_code_err" autofocus>
                        <div class="pv-boxes" aria-hidden="true">
                            <span></span><span></span><span></span><span></span><span></span><span></span>
                        </div>
                    </div>
                    <p class="bk-error" id="pv_code_err" role="alert"></p>
                    <button type="submit" class="bk-btn bk-btn-primary pa-submit" id="pvSubmit">Verify and continue</button>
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
/* Six boxes drawn under one transparent input */
.pv-otp { position: relative; }
.pv-boxes { display: grid; grid-template-columns: repeat(6, 1fr); gap: .5rem; }
.pv-boxes span {
    display: grid; place-items: center; height: 58px;
    border: 1.5px solid var(--bk-line-strong); border-radius: 12px; background: var(--bk-white);
    font-size: 1.5rem; font-weight: 700; color: var(--bk-ink); font-variant-numeric: tabular-nums;
    transition: border-color .12s ease, box-shadow .12s ease, background-color .12s ease;
}
.pv-boxes span.is-filled { border-color: var(--bk-blue-line); background: var(--bk-page); }
.pv-otp.is-focus .pv-boxes span.is-active { border-color: var(--bk-blue); box-shadow: 0 0 0 3px var(--bk-blue-soft); }
.pv-otp.is-focus .pv-boxes span.is-active:empty::after { content: ""; width: 2px; height: 1.5rem; border-radius: 1px; background: var(--bk-blue); animation: pvCaret 1s steps(2) infinite; }
.pv-otp.is-invalid .pv-boxes span { border-color: var(--bk-red); }
.pv-code {
    position: absolute; inset: 0; z-index: 1; width: 100%; height: 100%;
    border: 0; padding: 0; background: transparent; color: transparent; caret-color: transparent;
    font-size: 1rem; letter-spacing: 2em; text-align: left; outline: none; cursor: text;
}
.pv-code::selection { background: transparent; }
@keyframes pvCaret { 50% { opacity: 0; } }
@media (max-width: 380px) { .pv-boxes { gap: .35rem; } .pv-boxes span { height: 52px; font-size: 1.3rem; } }
@media (prefers-reduced-motion: reduce) { .pv-boxes span { transition: none; } .pv-otp.is-focus .pv-boxes span.is-active:empty::after { animation: none; } }
.pv-dev { padding: .7rem .9rem; border-radius: var(--bk-radius); background: var(--bk-amber-soft); color: var(--bk-amber); font-size: .875rem; }
.pv-actions { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: 1rem 1.75rem 1.4rem; }
.pv-actions form { margin: 0; }
.pv-link { padding: 0; border: 0; background: none; font: inherit; font-size: .875rem; font-weight: 600; color: var(--bk-blue); cursor: pointer; }
.pv-link:disabled { color: var(--bk-faint); cursor: default; }
.pv-link--muted { color: var(--bk-muted); }
.pa-submit { width: 100%; margin-top: 1rem; }
.pa-submit[aria-busy="true"] { pointer-events: none; opacity: .85; }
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
    var code  = document.getElementById('pv_code');
    var otp   = document.getElementById('pvOtp');
    var boxes = otp.querySelectorAll('.pv-boxes span');
    var err   = document.getElementById('pv_code_err');
    var sent  = false;

    function draw() {
        var v = code.value;
        boxes.forEach(function (b, i) {
            b.textContent = v.charAt(i);
            b.classList.toggle('is-filled', i < v.length);
            b.classList.toggle('is-active', i === Math.min(v.length, 5));
        });
    }
    function send() {
        if (sent) return;
        sent = true;
        var btn = document.getElementById('pvSubmit');
        btn.setAttribute('aria-busy', 'true');
        btn.innerHTML = '<span class="bk-spin" aria-hidden="true"></span>Checking your code…';
        code.form.submit();
    }
    code.addEventListener('input', function () {
        code.value = code.value.replace(/\D/g, '').slice(0, 6);
        otp.classList.remove('is-invalid'); err.classList.remove('show');
        draw();
        if (code.value.length === 6) send();
    });
    code.addEventListener('focus', function () { otp.classList.add('is-focus'); });
    code.addEventListener('blur',  function () { otp.classList.remove('is-focus'); });
    /* Keep the caret at the end so typing and Backspace always act on the last box */
    ['click', 'keyup', 'focus'].forEach(function (ev) {
        code.addEventListener(ev, function () { try { code.setSelectionRange(code.value.length, code.value.length); } catch (e) {} });
    });
    code.form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (code.value.length !== 6) {
            otp.classList.add('is-invalid');
            err.textContent = code.value.length === 0 ? 'Enter the 6-digit code from your email.' : 'The code has 6 digits. You entered ' + code.value.length + '.';
            err.classList.add('show');
            code.focus();
            return;
        }
        send();
    });
    if (document.activeElement === code) otp.classList.add('is-focus');
    draw();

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
