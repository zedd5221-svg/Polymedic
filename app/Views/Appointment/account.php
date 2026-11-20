<?= $this->extend('Layouts/AppointmentLayout') ?>
<?= $this->section('AppointmentContent') ?>
<link href="<?= base_url('assets/css/patient-booking.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/patient-booking.css') ?: '1' ?>" rel="stylesheet">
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
$phone   = config('Clinic')->phone;
$tel     = preg_replace('/[^0-9+]/', '', $phone);

$svg   = static fn (string $d) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$x     = $svg('<path d="M18 6 6 18M6 6l12 12"/>');
$eye   = $svg('<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>');
$check = $svg('<path d="M20 6 9 17l-5-5"/>');
$ico   = [
    'wallet' => $svg('<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M16 15h2"/>'),
    'cal'    => $svg('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>'),
    'user'   => $svg('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'),
    'phone'  => $svg('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>'),
];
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
            <?= view('partials/journey', ['current' => 1]) ?>
            <div class="bk-hero-text">
                <h1 id="paTitle"><?= $tab === 'signin' ? 'Welcome back' : 'Create your account to book' ?></h1>
                <p id="paLead"><?= $tab === 'signin'
                    ? 'Sign in to book a visit or check on an appointment you already made.'
                    : "It takes about a minute. You'll use it to book, and to see or change your appointments later." ?></p>
            </div>
        </div>
    </section>

    <main class="bk-main">
        <div class="bk-wrap pa-layout">
            <div class="bk-card pa-card">

                <div class="pa-tabs" role="tablist" aria-label="Account">
                    <button type="button" role="tab" id="paTabSignup" aria-controls="paSignup" aria-selected="<?= $tab === 'signup' ? 'true' : 'false' ?>" tabindex="<?= $tab === 'signup' ? '0' : '-1' ?>" data-tab="signup">Create account</button>
                    <button type="button" role="tab" id="paTabSignin" aria-controls="paSignin" aria-selected="<?= $tab === 'signin' ? 'true' : 'false' ?>" tabindex="<?= $tab === 'signin' ? '0' : '-1' ?>" data-tab="signin">Sign in</button>
                </div>

                <div class="pa-body">
                    <?php if (is_array($taken)): ?>
                        <div class="pa-msg pa-msg--taken" role="alert">
                            <strong>This <?= $taken['gmail'] ? 'Gmail account' : 'email' ?> is already connected to another PolyMedic account.</strong>
                            <span>
                                You can't create a second account with it. Sign in below instead<?= $taken['pending'] ? ' — that account is still waiting for approval, and you can see its appointment once you sign in' : '' ?>.
                            </span>
                            <span class="pa-msg-help">Not your account, or forgot the password? Call us at <a class="bk-tel" href="tel:<?= esc($tel, 'attr') ?>"><?= esc($phone) ?></a>.</span>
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

                        <fieldset class="pa-group">
                            <legend>About you</legend>
                            <div class="pa-field">
                                <?= view('partials/name_fields', [
                                    'id'         => 'su_name',
                                    'legacy'     => 'full_name',
                                    'value'      => old('full_name') ?? '',
                                    'inputClass' => 'bk-input',
                                    'labelClass' => 'bk-label',
                                    'hint'       => 'Enter your name exactly as it appears on a valid ID.',
                                ]) ?>
                                <p class="bk-error" id="su_name_err" role="alert"></p>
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
                                <div class="bk-phone pa-phone" id="su_contact_box">
                                    <span class="pa-dial" aria-hidden="true"><small>PH</small> +63</span>
                                    <input type="tel" id="su_contact" required
                                           value="<?= esc($oldMobile, 'attr') ?>" placeholder="912 345 6789"
                                           autocomplete="tel-national" inputmode="numeric"
                                           aria-label="Mobile number, Philippines +63" aria-describedby="su_contact_hint su_contact_err">
                                </div>
                                <input type="hidden" name="contact_number" id="su_contact_post">
                                <p class="bk-hint" id="su_contact_hint">We'll only call or text about your appointment.</p>
                                <p class="bk-error" id="su_contact_err" role="alert"></p>
                            </div>
                        </fieldset>

                        <fieldset class="pa-group">
                            <legend>Sign-in details</legend>
                            <div class="pa-field">
                                <label class="bk-label" for="su_email">Email <span class="nf-req" aria-hidden="true">*</span></label>
                                <input class="bk-input" type="email" id="su_email" name="email" required maxlength="100"
                                       value="<?= esc(old('email') ?? '', 'attr') ?>" placeholder="juan@gmail.com"
                                       autocomplete="email" autocapitalize="none" spellcheck="false" inputmode="email"
                                       aria-describedby="su_email_hint su_email_err">
                                <p class="bk-hint" id="su_email_hint">We'll send a 6-digit code here to confirm it's yours. One account per email.</p>
                                <p class="bk-error" id="su_email_err" role="alert"></p>
                            </div>

                            <div class="pa-field">
                                <label class="bk-label" for="su_password">Password <span class="nf-req" aria-hidden="true">*</span></label>
                                <div class="pa-pass">
                                    <input class="bk-input" type="password" id="su_password" name="password" required minlength="8" maxlength="72"
                                           autocomplete="new-password" aria-describedby="su_pw_rules su_password_err">
                                    <button type="button" class="pa-eye" data-eye="su_password" aria-label="Show password"><?= $eye ?></button>
                                </div>
                                <ul class="pa-rules" id="su_pw_rules" aria-label="Password must have">
                                    <li data-rule="len"><?= $check ?>8 or more characters</li>
                                    <li data-rule="alpha"><?= $check ?>A letter</li>
                                    <li data-rule="num"><?= $check ?>A number</li>
                                </ul>
                                <p class="bk-error" id="su_password_err" role="alert"></p>
                            </div>

                            <div class="pa-field">
                                <label class="bk-label" for="su_confirm">Confirm password <span class="nf-req" aria-hidden="true">*</span></label>
                                <div class="pa-pass">
                                    <input class="bk-input" type="password" id="su_confirm" name="password_confirm" required maxlength="72"
                                           autocomplete="new-password" aria-describedby="su_confirm_err">
                                    <span class="pa-match" id="su_match" hidden><?= $check ?></span>
                                </div>
                                <p class="bk-error" id="su_confirm_err" role="alert"></p>
                            </div>
                        </fieldset>

                        <button type="submit" class="bk-btn bk-btn-primary pa-submit" data-busy="Creating your account…">Create account and send code</button>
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
                                   value="<?= esc(old('email') ?? '', 'attr') ?>" placeholder="juan@gmail.com"
                                   autocomplete="email" autocapitalize="none" spellcheck="false" inputmode="email"
                                   aria-describedby="si_email_err">
                            <p class="bk-error" id="si_email_err" role="alert"></p>
                        </div>

                        <div class="pa-field">
                            <label class="bk-label" for="si_password">Password</label>
                            <div class="pa-pass">
                                <input class="bk-input" type="password" id="si_password" name="password" required maxlength="72"
                                       autocomplete="current-password" aria-describedby="si_password_err">
                                <button type="button" class="pa-eye" data-eye="si_password" aria-label="Show password"><?= $eye ?></button>
                            </div>
                            <p class="bk-error" id="si_password_err" role="alert"></p>
                            <p class="bk-hint">Forgot your password? Call us at <a class="bk-tel" href="tel:<?= esc($tel, 'attr') ?>"><?= esc($phone) ?></a> and we'll help.</p>
                        </div>

                        <button type="submit" class="bk-btn bk-btn-primary pa-submit" data-busy="Signing you in…">Sign in</button>
                        <p class="pa-switch">New here? <button type="button" data-tab="signup">Create an account</button></p>
                    </form>
                </div>

                <p class="pa-foot">Prefer not to make an account? Call us at <a class="bk-tel" href="tel:<?= esc($tel, 'attr') ?>"><?= esc($phone) ?></a> to book.</p>
            </div>

            <!-- What to expect -->
            <aside class="pa-aside" aria-label="What to expect">
                <section class="pa-panel">
                    <h2>What happens next</h2>
                    <ol class="pa-next">
                        <li><strong>Create your account</strong><span>Your name, mobile number, email and a password.</span></li>
                        <li><strong>Confirm your email</strong><span>We email you a 6-digit code. Type it in to continue.</span></li>
                        <li><strong>Book your visit</strong><span>Pick your tests, then a date and time that suit you.</span></li>
                    </ol>
                </section>
                <section class="pa-panel">
                    <h2>Good to know</h2>
                    <ul class="pa-know">
                        <li><?= $ico['wallet'] ?><span><strong>Pay at the clinic.</strong> There is nothing to pay online.</span></li>
                        <li><?= $ico['cal'] ?><span><strong>One appointment at a time.</strong> You can book again after your visit.</span></li>
                        <li><?= $ico['user'] ?><span><strong>New accounts start as temporary.</strong> Yours becomes a regular account when you visit PolyMedic.</span></li>
                        <li><?= $ico['phone'] ?><span><strong>Need help?</strong> Call <a class="bk-tel" href="tel:<?= esc($tel, 'attr') ?>"><?= esc($phone) ?></a>.</span></li>
                    </ul>
                </section>
            </aside>
        </div>
    </main>
</div>

<style>
/* Form card + "what to expect" side panel; the panel drops below on narrow screens */
.pa-layout { display: grid; grid-template-columns: minmax(0, 500px) minmax(0, 340px); justify-content: center; align-items: start; gap: 1.5rem; }
.pa-card { margin: 0; padding: 0; overflow: hidden; }
.pa-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; margin: 1rem 1rem 0; padding: 4px; border-radius: 12px; background: var(--bk-page); }
.pa-tabs button {
    min-height: 44px; padding: 0 1rem; border: 0; border-radius: 9px; background: transparent;
    font: inherit; font-size: .9375rem; font-weight: 600; color: var(--bk-muted); cursor: pointer;
    transition: background-color .15s ease, color .15s ease, box-shadow .15s ease;
}
.pa-tabs button:hover { color: var(--bk-ink); }
.pa-tabs button[aria-selected="true"] { background: var(--bk-white); color: var(--bk-ink); box-shadow: 0 1px 2px rgba(10,43,78,.1), 0 3px 8px -3px rgba(10,43,78,.16); }
.pa-tabs button:focus-visible { outline: 3px solid var(--bk-teal); outline-offset: 1px; }
.pa-body { padding: 1.5rem 1.75rem 1.5rem; }

.pa-group { margin: 0 0 .5rem; padding: 0; border: 0; min-width: 0; }
.pa-group > legend {
    float: left; width: 100%; margin: 0 0 .85rem; padding: 0;
    font-size: .75rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--bk-muted);
}
.pa-group > legend + * { clear: both; }
.pa-group + .pa-group { margin-top: 1.25rem; padding-top: 1.35rem; border-top: 1px solid var(--bk-line); }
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
.pa-match { position: absolute; top: 50%; right: .9rem; transform: translateY(-50%); display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: var(--bk-teal); color: var(--bk-ink); }
.pa-match[hidden] { display: none; }
.pa-match svg { width: 13px; height: 13px; stroke-width: 3; }

/* Password rules tick off as they are met */
.pa-rules { display: flex; flex-wrap: wrap; gap: .35rem .5rem; margin: .55rem 0 0; padding: 0; list-style: none; }
.pa-rules li {
    display: inline-flex; align-items: center; gap: .35rem;
    padding: .2rem .6rem .2rem .45rem; border-radius: 999px;
    background: var(--bk-page); font-size: .8125rem; color: var(--bk-muted);
    transition: background-color .2s ease, color .2s ease;
}
.pa-rules svg { width: 13px; height: 13px; stroke-width: 3; color: var(--bk-line-strong); transition: color .2s ease; }
.pa-rules li.is-ok { background: var(--bk-teal-soft); color: var(--bk-teal-ink); }
.pa-rules li.is-ok svg { color: var(--bk-teal-ink); }

.pa-submit { width: 100%; margin-top: .6rem; }
.pa-submit[aria-busy="true"] { pointer-events: none; opacity: .85; }
.pa-dial {
    display: flex; align-items: center; gap: .4rem; padding: 0 .9rem;
    border-right: 1px solid var(--bk-line); background: var(--bk-page);
    font-weight: 500; color: var(--bk-ink); white-space: nowrap;
}
.pa-dial small { font-size: .75rem; font-weight: 600; letter-spacing: .04em; color: var(--bk-muted); }
.pa-phone input { font-variant-numeric: tabular-nums; }
.pa-switch { margin: 1rem 0 0; text-align: center; font-size: .875rem; color: var(--bk-muted); }
.pa-switch button { padding: 0; border: 0; background: none; color: var(--bk-blue); font-weight: 600; cursor: pointer; }
.pa-switch button:hover { text-decoration: underline; text-underline-offset: 3px; }
.pa-msg { margin: 0 0 1.1rem; padding: .75rem .9rem; border-radius: var(--bk-radius); font-size: .9rem; background: var(--bk-blue-soft); color: var(--bk-ink); }
.pa-msg--error { background: var(--bk-red-soft); color: #7f1d1d; }
.pa-msg--ok { background: var(--bk-teal-soft); color: var(--bk-teal-ink); }
.pa-msg--taken { display: flex; flex-direction: column; gap: .3rem; background: var(--bk-amber-soft); color: #7a4a06; line-height: 1.45; }
.pa-msg--taken strong { color: #5c3700; }
.pa-msg-help { font-size: .8125rem; opacity: .9; }
.pa-foot { margin: 0; padding: .9rem 1.75rem; border-top: 1px solid var(--bk-line); background: var(--bk-page); font-size: .8125rem; color: var(--bk-muted); text-align: center; }
/* Bot trap: off-screen for people, still in the form for bots */
.pa-trap { position: absolute !important; left: -10000px; width: 1px; height: 1px; overflow: hidden; }

/* Side panel */
.pa-aside { display: grid; gap: 1rem; position: sticky; top: calc(var(--bk-top-h) + 1rem); }
.pa-panel { padding: 1.35rem 1.4rem; border-radius: var(--bk-radius-lg); background: var(--bk-white); box-shadow: 0 1px 2px rgba(10,43,78,.05), 0 8px 24px -12px rgba(10,43,78,.18); }
.pa-panel h2 { margin: 0 0 1rem; font-size: 1rem; font-weight: 700; color: var(--bk-ink); }
.pa-next { margin: 0; padding: 0; list-style: none; counter-reset: n; }
.pa-next li { position: relative; padding: 0 0 1.1rem 2.6rem; counter-increment: n; }
.pa-next li:last-child { padding-bottom: 0; }
.pa-next li::before {
    content: counter(n); position: absolute; left: 0; top: 0;
    display: grid; place-items: center; width: 1.75rem; height: 1.75rem; border-radius: 50%;
    background: var(--bk-blue-soft); color: var(--bk-blue); font-size: .8125rem; font-weight: 700;
}
.pa-next li:first-child::before { background: var(--bk-blue); color: #fff; }
.pa-next li:not(:last-child)::after { content: ""; position: absolute; left: calc(.875rem - 1px); top: 2rem; bottom: .25rem; width: 2px; background: var(--bk-line); }
.pa-next strong { display: block; font-size: .9375rem; color: var(--bk-ink); line-height: 1.35; }
.pa-next span { font-size: .875rem; line-height: 1.5; color: var(--bk-muted); }
.pa-know { display: grid; gap: .85rem; margin: 0; padding: 0; list-style: none; }
.pa-know li { display: flex; gap: .7rem; font-size: .875rem; line-height: 1.5; color: var(--bk-muted); }
.pa-know svg { width: 18px; height: 18px; flex: none; margin-top: 2px; color: var(--bk-blue); }
.pa-know strong { color: var(--bk-ink); font-weight: 600; }

@media (max-width: 899.98px) {
    .pa-layout { grid-template-columns: minmax(0, 520px); }
    .pa-aside { position: static; }
}
@media (max-width: 520px) {
    .pa-tabs { margin: .75rem .75rem 0; }
    .pa-body { padding: 1.25rem 1.1rem; }
    .pa-foot { padding: .9rem 1.1rem; }
    .pa-panel { padding: 1.15rem 1.1rem; }
}
@media (prefers-reduced-motion: reduce) { .pa-tabs button, .pa-rules li, .pa-rules svg { transition: none; } }
</style>

<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var signup = $('paSignup'), signin = $('paSignin');
    var copy = {
        signup: ['Create your account to book', "It takes about a minute. You'll use it to book, and to see or change your appointments later."],
        signin: ['Welcome back', 'Sign in to book a visit or check on an appointment you already made.']
    };

    /* ---------- Tabs ---------- */
    function show(name, focus) {
        signup.hidden = name !== 'signup';
        signin.hidden = name !== 'signin';
        document.querySelectorAll('.pa-tabs [role="tab"]').forEach(function (t) {
            var on = t.dataset.tab === name;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
        });
        $('paTitle').textContent = copy[name][0];
        $('paLead').textContent  = copy[name][1];
        /* Keep the choice on refresh and in a shared link */
        try { history.replaceState(null, '', location.pathname + (name === 'signin' ? '?tab=signin' : '')); } catch (e) {}
        if (focus !== false) {
            var first = (name === 'signup' ? signup : signin).querySelector('input:not([type="hidden"]):not([tabindex="-1"])');
            if (first) first.focus();
        }
    }
    document.querySelectorAll('[data-tab]').forEach(function (b) {
        b.addEventListener('click', function () { show(b.dataset.tab); });
    });
    document.querySelectorAll('.pa-tabs [role="tab"]').forEach(function (t) {
        t.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            e.preventDefault();
            var next = t.dataset.tab === 'signup' ? 'signin' : 'signup';
            show(next, false);
            $(next === 'signup' ? 'paTabSignup' : 'paTabSignin').focus();
        });
    });

    /* ---------- Show / hide password ---------- */
    document.querySelectorAll('[data-eye]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = $(b.dataset.eye);
            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            b.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
        });
    });

    /* ---------- Mobile number after the fixed +63: digits only, shown as "912 345 6789".
       A pasted 0912… or +63912… keeps just the 10 digits after it. ---------- */
    var mobile = $('su_contact'), mobilePost = $('su_contact_post');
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

    /* ---------- Field-by-field checks. The server re-checks everything. ---------- */
    function setError(input, errId, msg, box) {
        var err = $(errId), target = box || input;
        target.classList.toggle('is-invalid', !!msg);
        input.setAttribute('aria-invalid', msg ? 'true' : 'false');
        err.textContent = msg || '';
        err.classList.toggle('show', !!msg);
        return !msg;
    }
    var pw = $('su_password'), cf = $('su_confirm'), email = $('su_email');
    var last = $('su_name'), first = $('su_nameFirst');
    var emailOk = function (v) { return /^\S+@\S+\.\S+$/.test(v.trim()); };

    var checks = {
        name: function () {
            var msg = last.value.trim() === '' ? 'Enter your last name.' : (first.value.trim() === '' ? 'Enter your first name.' : '');
            last.classList.toggle('is-invalid', last.value.trim() === '' && !!msg);
            first.classList.toggle('is-invalid', last.value.trim() !== '' && !!msg);
            var err = $('su_name_err'); err.textContent = msg; err.classList.toggle('show', !!msg);
            return !msg ? true : (last.value.trim() === '' ? last : first);
        },
        mobile: function () {
            formatMobile();
            var d = mobileDigits();
            var msg = d === '' ? 'Enter your mobile number.' : (!/^9\d{9}$/.test(d) ? 'Enter the 10 digits after +63, starting with 9. Example: 912 345 6789.' : '');
            return setError(mobile, 'su_contact_err', msg, $('su_contact_box')) || mobile;
        },
        email: function () {
            var v = email.value;
            var msg = v.trim() === '' ? 'Enter your email address.' : (!emailOk(v) ? 'That email doesn\'t look right. Example: juan@gmail.com.' : '');
            return setError(email, 'su_email_err', msg) || email;
        },
        password: function () {
            var v = pw.value;
            var msg = v === '' ? 'Create a password.' : ((v.length < 8 || !/[A-Za-z]/.test(v) || !/\d/.test(v)) ? 'Your password still needs the items below.' : '');
            return setError(pw, 'su_password_err', msg) || pw;
        },
        confirm: function () {
            var msg = cf.value === '' ? 'Type your password again.' : (cf.value !== pw.value ? 'The two passwords don\'t match.' : '');
            return setError(cf, 'su_confirm_err', msg) || cf;
        }
    };

    /* Password rules tick off as you type */
    function rules() {
        var v = pw.value, ok = { len: v.length >= 8, alpha: /[A-Za-z]/.test(v), num: /\d/.test(v) };
        document.querySelectorAll('#su_pw_rules li').forEach(function (li) { li.classList.toggle('is-ok', ok[li.dataset.rule]); });
        $('su_match').hidden = !(cf.value !== '' && cf.value === pw.value && ok.len && ok.alpha && ok.num);
    }
    pw.addEventListener('input', function () { rules(); if (pw.classList.contains('is-invalid')) checks.password(); if (cf.value) checks.confirm(); });
    cf.addEventListener('input', function () { rules(); if (cf.classList.contains('is-invalid')) checks.confirm(); });
    rules();

    /* Check a field when you leave it, and clear its error as soon as it's fixed */
    [[last, 'name'], [first, 'name'], [mobile, 'mobile'], [email, 'email'], [pw, 'password'], [cf, 'confirm']].forEach(function (pair) {
        var el = pair[0], key = pair[1];
        el.addEventListener('blur', function () { if (el.value.trim() !== '' || el.classList.contains('is-invalid')) checks[key](); });
        el.addEventListener('input', function () { if (el.classList.contains('is-invalid') || (key === 'name' && $('su_name_err').classList.contains('show'))) checks[key](); });
    });

    function busy(form) {
        var btn = form.querySelector('.pa-submit');
        btn.setAttribute('aria-busy', 'true');
        btn.innerHTML = '<span class="bk-spin" aria-hidden="true"></span>' + btn.getAttribute('data-busy');
    }

    signup.addEventListener('submit', function (e) {
        var firstBad = null;
        ['name', 'mobile', 'email', 'password', 'confirm'].forEach(function (k) {
            var r = checks[k]();
            if (r !== true && !firstBad) firstBad = r;
        });
        if (firstBad) {
            e.preventDefault();
            firstBad.focus();
            firstBad.scrollIntoView({ block: 'center', behavior: 'smooth' });
            return;
        }
        busy(signup);
    });

    /* ---------- Sign in ---------- */
    var siEmail = $('si_email'), siPw = $('si_password');
    signin.addEventListener('submit', function (e) {
        var a = setError(siEmail, 'si_email_err', siEmail.value.trim() === '' ? 'Enter your email address.' : (!emailOk(siEmail.value) ? 'That email doesn\'t look right.' : ''));
        var b = setError(siPw, 'si_password_err', siPw.value === '' ? 'Enter your password.' : '');
        if (!a || !b) { e.preventDefault(); (a ? siPw : siEmail).focus(); return; }
        busy(signin);
    });
    [siEmail, siPw].forEach(function (el) {
        el.addEventListener('input', function () { if (el.classList.contains('is-invalid')) { el.classList.remove('is-invalid'); $(el.id + '_err').classList.remove('show'); } });
    });

    /* Coming back with the Back button: buttons must not stay in the busy state */
    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted) return;
        document.querySelectorAll('.pa-submit[aria-busy="true"]').forEach(function (btn) {
            btn.removeAttribute('aria-busy');
            btn.textContent = btn.closest('form') === signup ? 'Create account and send code' : 'Sign in';
        });
    });
})();
</script>
<?= $this->endSection() ?>
