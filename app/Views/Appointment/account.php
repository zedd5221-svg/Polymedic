<?= $this->extend('Layouts/AppointmentLayout') ?>
<?= $this->section('AppointmentContent') ?>
<link href="<?= base_url('assets/css/patient-booking.css') ?>" rel="stylesheet">
<?php
/*
 * Patient account gate in front of online booking.
 * Create account (email + password -> email code) or Sign in.
 */
$tab     = ($tab ?? 'signup') === 'signin' ? 'signin' : 'signup';
$error   = session()->getFlashdata('error');
$success = session()->getFlashdata('success');
$info    = session()->getFlashdata('info');
$taken   = session()->getFlashdata('email_taken');   // sign-up with an email that already has an account
$x       = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
$eye     = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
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
                <p class="bk-kicker">Before you book</p>
                <h1>Your PolyMedic account</h1>
                <p>We confirm your email with a short code before you book. Your account starts as temporary and becomes regular when you visit PolyMedic. You can hold one appointment at a time.</p>
            </div>
        </div>
    </section>

    <main class="bk-main">
        <div class="bk-wrap">
            <div class="bk-card pa-card">

                <div class="pa-tabs" role="tablist" aria-label="Account">
                    <button type="button" role="tab" id="paTabSignup" aria-controls="paSignup" aria-selected="<?= $tab === 'signup' ? 'true' : 'false' ?>" data-tab="signup">Create account</button>
                    <button type="button" role="tab" id="paTabSignin" aria-controls="paSignin" aria-selected="<?= $tab === 'signin' ? 'true' : 'false' ?>" data-tab="signin">Sign in</button>
                </div>

                <div class="pa-body">
                    <?php if (is_array($taken)): ?>
                        <div class="pa-msg pa-msg--taken" role="alert">
                            <strong>This <?= $taken['gmail'] ? 'Gmail account' : 'email' ?> is already connected to another PolyMedic account.</strong>
                            <span>
                                You can't create a second account with it. Sign in below instead<?= $taken['pending'] ? ' — that account is still waiting for approval, and you can see its appointment once you sign in' : '' ?>.
                            </span>
                            <span class="pa-msg-help">Not your account, or forgot the password? Call us at <a class="bk-tel" href="tel:<?= esc(preg_replace('/[^0-9+]/', '', config('Clinic')->phone), 'attr') ?>"><?= esc(config('Clinic')->phone) ?></a>.</span>
                        </div>
                    <?php elseif ($error): ?>
                        <p class="pa-msg pa-msg--error" role="alert"><?= esc($error) ?></p>
                    <?php elseif ($success): ?>
                        <p class="pa-msg pa-msg--ok" role="status"><?= esc($success) ?></p>
                    <?php elseif ($info): ?>
                        <p class="pa-msg" role="status"><?= esc($info) ?></p>
                    <?php endif; ?>

                    <!-- CREATE ACCOUNT -->
                    <form id="paSignup" role="tabpanel" aria-labelledby="paTabSignup" method="post"
                          action="<?= site_url('appointment/account/register') ?>" <?= $tab === 'signup' ? '' : 'hidden' ?> novalidate>
                        <?= csrf_field() ?>
                        <div class="pa-trap" aria-hidden="true">
                            <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                        </div>

                        <div class="pa-field">
                            <?= view('partials/name_fields', [
                                'id'         => 'su_name',
                                'legacy'     => 'full_name',
                                'value'      => old('full_name') ?? '',
                                'inputClass' => 'bk-input',
                                'labelClass' => 'bk-label',
                                'hint'       => 'Enter your name exactly as it appears on a valid ID.',
                            ]) ?>
                        </div>

                        <?php
                        // Shown as "912 345 6789" after the fixed +63; posted as 09123456789.
                        $oldMobile = preg_replace('/\D/', '', (string) (old('contact_number') ?? ''));
                        $oldMobile = preg_replace('/^(63|0)/', '', $oldMobile);
                        $oldMobile = strlen($oldMobile) === 10
                            ? substr($oldMobile, 0, 3) . ' ' . substr($oldMobile, 3, 3) . ' ' . substr($oldMobile, 6)
                            : $oldMobile;
                        ?>
                        <div class="pa-field">
                            <label class="bk-label" for="su_contact">Mobile number <span class="nf-req" aria-hidden="true">*</span></label>
                            <div class="bk-phone pa-phone">
                                <span class="pa-dial" aria-hidden="true"><small>PH</small> +63</span>
                                <input type="tel" id="su_contact" required
                                       value="<?= esc($oldMobile, 'attr') ?>" placeholder="912 345 6789"
                                       autocomplete="tel-national" inputmode="numeric"
                                       aria-label="Mobile number, Philippines +63">
                            </div>
                            <input type="hidden" name="contact_number" id="su_contact_post">
                        </div>

                        <div class="pa-field">
                            <label class="bk-label" for="su_email">Email</label>
                            <input class="bk-input" type="email" id="su_email" name="email" required maxlength="100"
                                   value="<?= esc(old('email') ?? '', 'attr') ?>" placeholder="juan@gmail.com"
                                   autocomplete="email" autocapitalize="none" spellcheck="false" inputmode="email">
                            <p class="bk-hint">We'll send a 6-digit code here to confirm it's yours. One account per email.</p>
                        </div>

                        <div class="pa-field">
                            <label class="bk-label" for="su_password">Password</label>
                            <div class="pa-pass">
                                <input class="bk-input" type="password" id="su_password" name="password" required minlength="8" maxlength="72"
                                       autocomplete="new-password" aria-describedby="su_pw_hint">
                                <button type="button" class="pa-eye" data-eye="su_password" aria-label="Show password"><?= $eye ?></button>
                            </div>
                            <p class="bk-hint" id="su_pw_hint">At least 8 characters, with letters and numbers.</p>
                        </div>

                        <div class="pa-field">
                            <label class="bk-label" for="su_confirm">Confirm password</label>
                            <input class="bk-input" type="password" id="su_confirm" name="password_confirm" required maxlength="72" autocomplete="new-password">
                        </div>

                        <button type="submit" class="bk-btn bk-btn-primary pa-submit">Create account and send code</button>
                        <p class="pa-switch">Already have an account? <button type="button" data-tab="signin">Sign in</button></p>
                    </form>

                    <!-- SIGN IN -->
                    <form id="paSignin" role="tabpanel" aria-labelledby="paTabSignin" method="post"
                          action="<?= site_url('appointment/account/login') ?>" <?= $tab === 'signin' ? '' : 'hidden' ?> novalidate>
                        <?= csrf_field() ?>
                        <div class="pa-trap" aria-hidden="true">
                            <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                        </div>

                        <div class="pa-field">
                            <label class="bk-label" for="si_email">Email</label>
                            <input class="bk-input" type="email" id="si_email" name="email" required maxlength="100"
                                   value="<?= esc(old('email') ?? '', 'attr') ?>"
                                   autocomplete="email" autocapitalize="none" spellcheck="false" inputmode="email">
                        </div>

                        <div class="pa-field">
                            <label class="bk-label" for="si_password">Password</label>
                            <div class="pa-pass">
                                <input class="bk-input" type="password" id="si_password" name="password" required maxlength="72" autocomplete="current-password">
                                <button type="button" class="pa-eye" data-eye="si_password" aria-label="Show password"><?= $eye ?></button>
                            </div>
                        </div>

                        <button type="submit" class="bk-btn bk-btn-primary pa-submit">Sign in</button>
                        <p class="pa-switch">New here? <button type="button" data-tab="signup">Create an account</button></p>
                    </form>
                </div>

                <p class="pa-foot">Prefer not to make an account? Call us at <a class="bk-tel" href="tel:<?= esc(preg_replace('/[^0-9+]/', '', config('Clinic')->phone), 'attr') ?>"><?= esc(config('Clinic')->phone) ?></a> to book.</p>
            </div>
        </div>
    </main>
</div>

<style>
.pa-card { max-width: 480px; margin: 0 auto; padding: 0; overflow: hidden; }
.pa-tabs { display: grid; grid-template-columns: 1fr 1fr; border-bottom: 1px solid var(--bk-line); }
.pa-tabs button {
    padding: 1rem; border: 0; border-bottom: 2px solid transparent; background: var(--bk-white);
    font: inherit; font-size: .9375rem; font-weight: 600; color: var(--bk-muted); cursor: pointer;
}
.pa-tabs button[aria-selected="true"] { color: var(--bk-ink); border-bottom-color: var(--bk-blue); }
.pa-tabs button:focus-visible { outline: 3px solid var(--bk-teal); outline-offset: -3px; }
.pa-body { padding: 1.75rem 1.75rem 1.5rem; }
.pa-field { margin-bottom: 1.1rem; }
.pa-pass { position: relative; }
.pa-pass .bk-input { padding-right: 3rem; }
.pa-eye {
    position: absolute; top: 50%; right: .4rem; transform: translateY(-50%);
    width: 38px; height: 38px; display: grid; place-items: center;
    border: 0; border-radius: 8px; background: transparent; color: var(--bk-faint); cursor: pointer;
}
.pa-eye:hover { color: var(--bk-ink); background: var(--bk-page); }
.pa-eye svg { width: 18px; height: 18px; }
.pa-submit { width: 100%; margin-top: .4rem; }
.pa-dial {
    display: flex; align-items: center; gap: .4rem; padding: 0 .9rem;
    border-right: 1px solid var(--bk-line); background: var(--bk-page);
    font-weight: 500; color: var(--bk-ink); white-space: nowrap;
}
.pa-dial small { font-size: .75rem; font-weight: 600; letter-spacing: .04em; color: var(--bk-muted); }
.pa-phone input { font-variant-numeric: tabular-nums; }
.pa-switch { margin: 1rem 0 0; text-align: center; font-size: .875rem; color: var(--bk-muted); }
.pa-switch button { padding: 0; border: 0; background: none; color: var(--bk-blue); font-weight: 600; cursor: pointer; }
.pa-msg { margin: 0 0 1.1rem; padding: .75rem .9rem; border-radius: var(--bk-radius); font-size: .9rem; background: var(--bk-blue-soft); color: var(--bk-ink); }
.pa-msg--error { background: var(--bk-red-soft); color: #7f1d1d; }
.pa-msg--ok { background: var(--bk-teal-soft); color: var(--bk-teal-ink); }
.pa-msg--taken { display: flex; flex-direction: column; gap: .3rem; border-left: 4px solid var(--bk-amber); background: var(--bk-amber-soft); color: #7a4a06; line-height: 1.45; }
.pa-msg--taken strong { color: #5c3700; }
.pa-msg-help { font-size: .8125rem; opacity: .9; }
.pa-foot { margin: 0; padding: .9rem 1.75rem; border-top: 1px solid var(--bk-line); background: var(--bk-page); font-size: .8125rem; color: var(--bk-muted); text-align: center; }
/* Bot trap: off-screen for people, still in the form for bots */
.pa-trap { position: absolute !important; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
@media (max-width: 520px) { .pa-body { padding: 1.25rem 1.1rem; } .pa-foot { padding: .9rem 1.1rem; } }
</style>

<script>
(function () {
    var tabs = document.querySelectorAll('[data-tab]');
    function show(name) {
        document.getElementById('paSignup').hidden = name !== 'signup';
        document.getElementById('paSignin').hidden = name !== 'signin';
        document.querySelectorAll('.pa-tabs [role="tab"]').forEach(function (t) {
            t.setAttribute('aria-selected', t.dataset.tab === name ? 'true' : 'false');
        });
        var first = document.querySelector('#' + (name === 'signup' ? 'paSignup' : 'paSignin') + ' input[type="email"]');
        if (first) { first.focus(); }
    }
    tabs.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.tab); }); });

    document.querySelectorAll('[data-eye]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = document.getElementById(b.dataset.eye);
            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            b.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
        });
    });

    /* Mobile number after the fixed +63: digits only, shown as "912 345 6789".
       A pasted 0912… or +63912… keeps just the 10 digits after it. */
    var mobile     = document.getElementById('su_contact');
    var mobilePost = document.getElementById('su_contact_post');
    function mobileDigits() {
        var d = mobile.value.replace(/\D/g, '');
        if (d.length > 10 && d.indexOf('63') === 0) d = d.slice(2);
        if (d.charAt(0) === '0') d = d.slice(1);
        return d.slice(0, 10);
    }
    function formatMobile() {
        var d = mobileDigits();
        mobile.value = [d.slice(0, 3), d.slice(3, 6), d.slice(6)].filter(Boolean).join(' ');
        mobilePost.value = d ? '0' + d : '';
    }
    mobile.addEventListener('input', formatMobile);
    formatMobile();

    // Light client checks; the server re-checks everything.
    var signup = document.getElementById('paSignup');
    signup.addEventListener('submit', function (e) {
        var pw = document.getElementById('su_password').value, cf = document.getElementById('su_confirm').value;
        var msg = '';
        var last  = document.getElementById('su_name').value.trim();
        var first = document.getElementById('su_nameFirst').value.trim();
        formatMobile();
        if (last === '') msg = 'Enter your last name.';
        else if (first === '') msg = 'Enter your first name.';
        else if (!/^9\d{9}$/.test(mobileDigits())) msg = 'Enter your mobile number after +63, e.g. 912 345 6789.';
        else if (!/\S+@\S+\.\S+/.test(document.getElementById('su_email').value)) msg = 'Enter a valid email address.';
        else if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw)) msg = 'Use at least 8 characters with both letters and numbers.';
        else if (pw !== cf) msg = 'The two passwords do not match.';
        if (msg) {
            e.preventDefault();
            var box = signup.querySelector('.pa-msg--client');
            if (!box) { box = document.createElement('p'); box.className = 'pa-msg pa-msg--error pa-msg--client'; box.setAttribute('role', 'alert'); signup.insertBefore(box, signup.querySelector('.pa-field')); }
            box.textContent = msg;
        }
    });
})();
</script>
<?= $this->endSection() ?>
