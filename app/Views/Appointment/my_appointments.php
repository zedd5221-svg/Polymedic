<?= $this->extend('Layouts/AppointmentLayout') ?>
<?= $this->section('AppointmentContent') ?>
<link href="<?= base_url('assets/css/patient-booking.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/patient-booking.css') ?: '1' ?>" rel="stylesheet">
<?php
/*
 * My appointments — the patient's own summary.
 *
 * A temporary account with an active appointment only sees this page
 * (it can't book again until staff approve the account at the visit).
 *
 * Expects: $account, $appointments, $limitMessage (null = may book).
 */
use App\Models\PatientAccountModel;

$isTemp  = PatientAccountModel::isTemporary($account);
$canBook = $limitMessage === null;
$success = session()->getFlashdata('success');
$info    = session()->getFlashdata('info');
$phone   = config('Clinic')->phone;
$tel     = preg_replace('/[^0-9+]/', '', $phone);
$address = 'Governor Gutierrez Ave, Cotabato City 9600';
$mapUrl  = 'https://www.google.com/maps/place/Cotabato+Polymedic+and+Diagnostic+Center/@7.1978084,124.241251,17z';
$name    = trim((string) ($account['full_name'] ?? '')) ?: 'Patient';
$initials = implode('', array_map(static fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)), array_slice(preg_split('/\s+/', $name), 0, 2)));

$svg = static fn (string $d, string $cls = '') => '<svg' . ($cls ? ' class="' . $cls . '"' : '') . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$ico = [
    'home'  => $svg('<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/>'),
    'out'   => $svg('<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H4"/>'),
    'cal'   => $svg('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>'),
    'clock' => $svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
    'pin'   => $svg('<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'),
    'plus'  => $svg('<path d="M12 5v14M5 12h14"/>'),
    'copy'  => $svg('<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>'),
    'phone' => $svg('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>'),
    'check' => $svg('<path d="M20 6 9 17l-5-5"/>'),
    'info'  => $svg('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'),
    'down'  => $svg('<path d="M12 4v12M6 11l6 6 6-6M5 20h14"/>'),
];

/* Status label, tone, and what it means for the patient */
$statusUi = [
    'pending'   => ['Pending',   'warn', 'Waiting for the clinic to confirm.'],
    'approved'  => ['Confirmed', 'ok',   'Confirmed. Please come in at your booked time.'],
    'visited'   => ['Visited',   'info', 'You visited PolyMedic. Your results are being prepared.'],
    'completed' => ['Completed', 'ok',   'Your results are ready at the clinic.'],
    'late'      => ['Late',      'warn', 'You missed your booked time. Please talk to the front desk when you arrive. If you don\'t come in within 12 hours of your booked time, this appointment expires.'],
    'expired'   => ['Expired',   'off',  'Not attended within 12 hours of the booked time. You can book a new appointment.'],
    'cancelled' => ['Cancelled', 'off',  'This appointment was cancelled.'],
    'no_show'   => ['No-show',   'off',  'Marked as not attended.'],
];
$servicesOf = static function (array $a): array {
    $out = [];
    foreach (['lab_services', 'xray_services'] as $col) {
        $list = json_decode((string) ($a[$col] ?? ''), true);
        if (is_array($list)) {
            foreach ($list as $s) {
                $s = trim(stripslashes(str_replace('\/', '/', (string) $s)));
                if ($s !== '') { $out[] = $s; }
            }
        }
    }
    return $out;
};
$keyOf = static fn (array $a): string => in_array($a['stage'] ?? '', ['visited', 'completed'], true) ? $a['stage'] : (string) $a['status'];
$whenOf = static fn (array $a): int => strtotime($a['appointment_date'] . ' ' . $a['appointment_time']);

/* The appointment that matters now: an open one, or a late one from today */
$next = null;
foreach ($appointments as $a) {
    if (!empty($a['is_open']) || ($a['status'] === 'late' && $a['appointment_date'] >= date('Y-m-d'))) {
        $next = $a;
    }
}
$history = array_values(array_filter($appointments, static fn ($a) => $next === null || $a['id'] !== $next['id']));

/* Booking is blocked: one short reason for the card, the full one for the tooltip */
$blockedShort = null;
if (!$canBook) {
    $blockedShort = $next
        ? ($keyOf($next) === 'visited'
            ? 'You can book again once your results are released.'
            : 'You can book again after your visit on ' . date('F j', $whenOf($next)) . '.')
        : $limitMessage;
}
?>
<div class="bk ma" id="bk">
    <header class="bk-top is-dark">
        <div class="bk-wrap bk-top-inner">
            <a class="bk-brand" href="<?= base_url() ?>">
                <img src="<?= base_url('assets/images/logo4.png') ?>" alt="">
                <span><b>PolyMedic</b><small>Patient portal</small></span>
            </a>
            <nav class="ma-nav" aria-label="Account">
                <a class="ma-nav-link" href="<?= base_url() ?>"><?= $ico['home'] ?><span>Home</span></a>
                <span class="ma-who" title="<?= esc($account['email'], 'attr') ?>">
                    <span class="ma-avatar" aria-hidden="true"><?= esc($initials) ?></span>
                    <span class="ma-who-name"><?= esc($name) ?></span>
                </span>
                <form method="post" action="<?= site_url('appointment/account/logout') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="ma-nav-link"><?= $ico['out'] ?><span>Sign out</span></button>
                </form>
            </nav>
        </div>
    </header>

    <main class="ma-main">
        <div class="bk-wrap">

            <div class="ma-head">
                <div>
                    <h1>Appointments</h1>
                    <p>Signed in as <?= esc($name) ?></p>
                </div>
                <?php if ($canBook): ?>
                    <a class="bk-btn bk-btn-primary ma-book" href="<?= base_url('appointment/book') ?>"><?= $ico['plus'] ?>Book an appointment</a>
                <?php endif; ?>
            </div>

            <?php if ($success): ?>
                <p class="ma-flash is-ok" role="status"><?= $ico['check'] ?><span><?= esc($success) ?></span></p>
            <?php elseif ($info): ?>
                <p class="ma-flash" role="status"><?= $ico['info'] ?><span><?= esc($info) ?></span></p>
            <?php endif; ?>

            <div class="ma-grid">
                <div class="ma-col">

                    <?php if ($next):
                        $k    = $keyOf($next);
                        $st   = $statusUi[$k] ?? [ucfirst($k), 'off', ''];
                        $when = $whenOf($next);
                        $svcs = $servicesOf($next);
                        $days = (int) floor((strtotime(date('Y-m-d', $when)) - strtotime(date('Y-m-d'))) / 86400);
                        $rel  = $days === 0 ? 'Today' : ($days === 1 ? 'Tomorrow' : ($days > 1 ? 'In ' . $days . ' days' : ''));
                    ?>
                        <section class="ma-next" aria-labelledby="maNextTitle">
                            <div class="ma-next-top">
                                <h2 id="maNextTitle" class="ma-label">Your next visit</h2>
                                <span class="ma-status is-<?= $st[1] ?>"><?= esc($st[0]) ?></span>
                            </div>

                            <div class="ma-next-when">
                                <div class="ma-cal" aria-hidden="true">
                                    <span><?= esc(date('M', $when)) ?></span>
                                    <b><?= esc(date('j', $when)) ?></b>
                                </div>
                                <div>
                                    <p class="ma-date"><?= esc(date('l, F j', $when)) ?></p>
                                    <p class="ma-time"><?= $ico['clock'] ?><?= esc(date('g:i A', $when)) ?><?= $rel !== '' ? ' <span class="ma-rel">· ' . esc($rel) . '</span>' : '' ?></p>
                                </div>
                            </div>

                            <?php if ($k === 'late'): ?>
                                <p class="ma-note is-warn"><?= $ico['info'] ?><span><?= esc($st[2]) ?></span></p>
                            <?php elseif ($st[2] !== ''): ?>
                                <p class="ma-note"><?= $ico['info'] ?><span><?= esc($st[2]) ?></span></p>
                            <?php endif; ?>

                            <dl class="ma-facts">
                                <div>
                                    <dt>Tests</dt>
                                    <dd>
                                        <?php if ($svcs): ?>
                                            <ul class="ma-tests"><?php foreach ($svcs as $s): ?><li><?= esc($s) ?></li><?php endforeach; ?></ul>
                                        <?php else: ?>
                                            <span class="ma-muted"><?= ($next['service_type'] ?? '') === 'consultation' ? 'Our staff will choose the tests with you at the clinic.' : 'Tests to be chosen at the clinic.' ?></span>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                                <div>
                                    <dt>Reference</dt>
                                    <dd class="ma-ref">
                                        <code id="maRef"><?= esc($next['reference_number']) ?></code>
                                        <button type="button" class="ma-icon-btn" data-copy="maRef" aria-label="Copy reference number"><?= $ico['copy'] ?></button>
                                    </dd>
                                </div>
                                <?php $resetaCount = count(\App\Libraries\ResetaUpload::namesOf($next)); ?>
                                <?php if ($resetaCount > 0): ?>
                                    <div>
                                        <dt>Prescription</dt>
                                        <dd>
                                            <?php for ($i = 1; $i <= $resetaCount; $i++): ?>
                                                <a class="ma-link" href="<?= base_url('appointment/my/reseta/' . (int) $next['id'] . '/' . $i) ?>" target="_blank" rel="noopener">Photo <?= $i ?></a><?= $i < $resetaCount ? ' · ' : '' ?>
                                            <?php endfor; ?>
                                            <span class="ma-muted"> — received by the clinic. Please still bring the original.</span>
                                        </dd>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <dt>Where</dt>
                                    <dd><?= esc($address) ?></dd>
                                </div>
                            </dl>

                            <div class="ma-next-actions">
                                <button type="button" class="bk-btn bk-btn-outline ma-btn" id="maIcs"
                                        data-start="<?= esc(date('Ymd\THis', $when), 'attr') ?>"
                                        data-end="<?= esc(date('Ymd\THis', $when + 1800), 'attr') ?>"
                                        data-ref="<?= esc($next['reference_number'], 'attr') ?>"
                                        data-tests="<?= esc(implode(', ', $svcs), 'attr') ?>"
                                        data-where="<?= esc($address, 'attr') ?>"><?= $ico['down'] ?>Add to calendar</button>
                                <a class="bk-btn bk-btn-outline ma-btn" href="<?= esc($mapUrl, 'attr') ?>" target="_blank" rel="noopener"><?= $ico['pin'] ?>Directions</a>
                            </div>
                        </section>
                    <?php elseif (!$appointments): ?>
                        <section class="ma-empty">
                            <span class="ma-empty-ic"><?= $ico['cal'] ?></span>
                            <h2>No appointments yet</h2>
                            <p>Book a lab test or X-ray and it will show up here, with the date, time and everything you need for your visit.</p>
                            <?php if ($canBook): ?>
                                <a class="bk-btn bk-btn-primary" href="<?= base_url('appointment/book') ?>"><?= $ico['plus'] ?>Book an appointment</a>
                            <?php endif; ?>
                        </section>
                    <?php else: ?>
                        <section class="ma-empty ma-empty--slim">
                            <h2>No upcoming visits</h2>
                            <p><?= $canBook ? 'Book your next lab test or X-ray whenever you are ready.' : esc($blockedShort) ?></p>
                        </section>
                    <?php endif; ?>

                    <?php if ($history): ?>
                        <section class="ma-history" aria-labelledby="maHistTitle">
                            <h2 id="maHistTitle" class="ma-label">History <span class="ma-count"><?= count($history) ?></span></h2>
                            <ul class="ma-rows">
                                <?php foreach ($history as $a):
                                    $k    = $keyOf($a);
                                    $st   = $statusUi[$k] ?? [ucfirst($k), 'off', ''];
                                    $when = $whenOf($a);
                                    $svcs = $servicesOf($a);
                                ?>
                                    <li class="ma-row<?= $st[1] === 'off' ? ' is-off' : '' ?>">
                                        <div class="ma-row-date">
                                            <b><?= esc(date('M j', $when)) ?></b>
                                            <span><?= esc(date('Y · g:i A', $when)) ?></span>
                                        </div>
                                        <div class="ma-row-body">
                                            <p class="ma-row-tests"><?= $svcs ? esc(implode(', ', $svcs)) : 'Tests chosen at the clinic' ?></p>
                                            <p class="ma-row-ref"><?= esc($a['reference_number']) ?></p>
                                        </div>
                                        <span class="ma-status is-<?= $st[1] ?>"><?= esc($st[0]) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endif; ?>
                </div>

                <aside class="ma-side" aria-label="Your account">
                    <section class="ma-card">
                        <div class="ma-acct">
                            <span class="ma-avatar ma-avatar--lg" aria-hidden="true"><?= esc($initials) ?></span>
                            <div class="ma-acct-text">
                                <h2><?= esc($name) ?></h2>
                                <p><?= esc($account['email']) ?></p>
                                <?php if (!empty($account['contact_number'])): ?><p><?= esc($account['contact_number']) ?></p><?php endif; ?>
                            </div>
                        </div>

                        <div class="ma-path" aria-label="Account status">
                            <div class="ma-path-step <?= $isTemp ? 'is-current' : 'is-done' ?>">
                                <span class="ma-path-dot"><?= $isTemp ? '' : $ico['check'] ?></span>
                                <div><b>Temporary account</b><span>Created online</span></div>
                            </div>
                            <div class="ma-path-step <?= $isTemp ? '' : 'is-current' ?>">
                                <span class="ma-path-dot"></span>
                                <div><b>Regular account</b><span><?= $isTemp ? 'After your first visit to PolyMedic' : 'Confirmed at your visit' ?></span></div>
                            </div>
                        </div>

                        <?php if (!$canBook): ?>
                            <div class="ma-limit">
                                <p><b>One appointment at a time.</b> <?= esc($blockedShort) ?></p>
                                <button type="button" class="bk-btn ma-btn ma-book-off" disabled title="<?= esc($limitMessage, 'attr') ?>"><?= $ico['plus'] ?>Book an appointment</button>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="ma-card ma-help">
                        <h2>Need to change something?</h2>
                        <p>To cancel or move an appointment, call the front desk. Have your reference number ready.</p>
                        <a class="ma-call" href="tel:<?= esc($tel, 'attr') ?>"><?= $ico['phone'] ?><?= esc($phone) ?></a>
                    </section>
                </aside>
            </div>
        </div>
    </main>
</div>

<style>
/* Patient portal: a page people come back to, so a slim bar and a working layout, not a hero */
.ma { min-height: 100vh; background: var(--bk-page); }
.ma .bk-top.is-dark { max-width: none; border-radius: 0; }
.ma-nav { display: flex; align-items: center; gap: .25rem; }
.ma-nav form { margin: 0; }
.ma-nav-link {
    display: inline-flex; align-items: center; gap: .45rem; min-height: 38px; padding: 0 .75rem;
    border: 0; border-radius: 8px; background: transparent;
    font-family: inherit; font-size: .875rem; font-weight: 600; color: rgba(255,255,255,.78); text-decoration: none; cursor: pointer;
}
.ma-nav-link:hover { background: rgba(255,255,255,.08); color: #fff; }
.ma-nav-link svg { width: 17px; height: 17px; }
.ma-who { display: inline-flex; align-items: center; gap: .5rem; margin: 0 .35rem; padding-left: .85rem; border-left: 1px solid rgba(255,255,255,.14); }
.ma-who-name { font-size: .875rem; font-weight: 600; color: #fff; max-width: 14rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ma-avatar {
    display: grid; place-items: center; flex: none; width: 30px; height: 30px; border-radius: 50%;
    background: var(--bk-teal); color: var(--bk-ink); font-size: .75rem; font-weight: 700; letter-spacing: .02em;
}
.ma-avatar--lg { width: 48px; height: 48px; font-size: 1rem; background: var(--bk-blue-soft); color: var(--bk-blue); }

.ma-main { padding: 2rem 0 4rem; }
.ma-main .bk-wrap { max-width: 1040px; }
.ma-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
.ma-head h1 { margin: 0; font-size: clamp(1.625rem, 3vw, 2rem); font-weight: 700; letter-spacing: -.02em; color: var(--bk-ink); }
.ma-head p { margin: .25rem 0 0; color: var(--bk-muted); font-size: .9375rem; }
.ma-book svg, .ma-btn svg { width: 17px; height: 17px; }

.ma-flash { display: flex; gap: .6rem; align-items: flex-start; margin: 0 0 1.25rem; padding: .8rem 1rem; border-radius: 12px; background: var(--bk-blue-soft); color: var(--bk-ink); font-size: .9375rem; }
.ma-flash svg { width: 18px; height: 18px; flex: none; margin-top: 2px; color: var(--bk-blue); }
.ma-flash.is-ok { background: var(--bk-teal-soft); color: var(--bk-teal-ink); }
.ma-flash.is-ok svg { color: var(--bk-teal-ink); }

.ma-grid { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 1.5rem; align-items: start; }
.ma-col { display: grid; gap: 1.5rem; min-width: 0; }

.ma-label { margin: 0; font-size: .8125rem; font-weight: 600; color: var(--bk-muted); display: flex; align-items: center; gap: .5rem; }
.ma-count { padding: .05rem .5rem; border-radius: 999px; background: var(--bk-white); box-shadow: inset 0 0 0 1px var(--bk-line); font-size: .75rem; color: var(--bk-muted); font-variant-numeric: tabular-nums; }

/* Status: dot + label, same language as the staff side */
.ma-status { display: inline-flex; align-items: center; gap: .4rem; font-size: .8125rem; font-weight: 600; white-space: nowrap; }
.ma-status::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.ma-status.is-ok   { color: var(--bk-teal-ink); }
.ma-status.is-warn { color: #b45309; }
.ma-status.is-info { color: var(--bk-blue); }
.ma-status.is-off  { color: var(--bk-faint); }

/* Next visit */
.ma-next { padding: 1.5rem; border-radius: 20px; background: var(--bk-white); box-shadow: 0 1px 2px rgba(10,43,78,.05), 0 12px 32px -16px rgba(10,43,78,.22); }
.ma-next-top { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.1rem; }
.ma-next-when { display: flex; align-items: center; gap: 1.1rem; }
.ma-cal { display: grid; flex: none; width: 64px; overflow: hidden; border-radius: 14px; text-align: center; box-shadow: inset 0 0 0 1px var(--bk-line); }
.ma-cal span { padding: .2rem 0; background: var(--bk-ink); color: #fff; font-size: .6875rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
.ma-cal b { padding: .3rem 0 .45rem; font-size: 1.6rem; line-height: 1.1; color: var(--bk-ink); font-variant-numeric: tabular-nums; }
.ma-date { margin: 0; font-size: clamp(1.25rem, 2.6vw, 1.5rem); font-weight: 700; letter-spacing: -.015em; color: var(--bk-ink); }
.ma-time { display: flex; align-items: center; gap: .4rem; margin: .2rem 0 0; font-size: 1rem; font-weight: 600; color: var(--bk-text); font-variant-numeric: tabular-nums; }
.ma-time svg { width: 16px; height: 16px; color: var(--bk-muted); }
.ma-rel { font-weight: 500; color: var(--bk-muted); }

.ma-note { display: flex; gap: .55rem; align-items: flex-start; margin: 1.1rem 0 0; padding: .7rem .85rem; border-radius: 12px; background: var(--bk-page); font-size: .875rem; line-height: 1.5; color: var(--bk-text); }
.ma-note svg { width: 17px; height: 17px; flex: none; margin-top: 1px; color: var(--bk-muted); }
.ma-note.is-warn { background: #fff7ed; color: #7c2d12; }
.ma-note.is-warn svg { color: #c2410c; }

.ma-facts { display: grid; gap: 0; margin: 1.25rem 0 0; border-top: 1px solid var(--bk-line); }
.ma-facts > div { display: grid; grid-template-columns: 7rem 1fr; gap: 1rem; padding: .8rem 0; border-bottom: 1px solid var(--bk-line); }
.ma-facts dt { font-size: .875rem; font-weight: 500; color: var(--bk-muted); }
.ma-facts dd { margin: 0; font-size: .9375rem; color: var(--bk-ink); min-width: 0; }
.ma-tests { display: flex; flex-wrap: wrap; gap: .35rem; margin: 0; padding: 0; list-style: none; }
.ma-tests li { padding: .2rem .65rem; border-radius: 999px; background: var(--bk-page); box-shadow: inset 0 0 0 1px var(--bk-line); font-size: .875rem; }
.ma-muted { color: var(--bk-muted); }
.ma-link { color: var(--bk-blue); font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
.ma-ref { display: flex; align-items: center; gap: .35rem; }
.ma-ref code { font-family: "IBM Plex Mono", ui-monospace, monospace; font-size: .875rem; color: var(--bk-ink); background: none; padding: 0; overflow-wrap: anywhere; }
.ma-icon-btn { display: grid; place-items: center; width: 30px; height: 30px; flex: none; border: 0; border-radius: 8px; background: transparent; color: var(--bk-muted); cursor: pointer; }
.ma-icon-btn:hover { background: var(--bk-page); color: var(--bk-ink); }
.ma-icon-btn svg { width: 15px; height: 15px; }
.ma-icon-btn.is-done { color: var(--bk-teal-ink); }

.ma-next-actions { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: 1.25rem; }
.ma-btn { min-height: 42px; padding: 0 1rem; font-size: .9375rem; }

/* History */
.ma-history { display: grid; gap: .65rem; }
.ma-rows { margin: 0; padding: 0; list-style: none; border-radius: 16px; background: var(--bk-white); box-shadow: 0 0 0 1px var(--bk-line); overflow: hidden; }
.ma-row { display: grid; grid-template-columns: 7.5rem minmax(0, 1fr) auto; gap: 1rem; align-items: center; padding: .9rem 1.15rem; }
.ma-row + .ma-row { border-top: 1px solid var(--bk-line); }
.ma-row-date b { display: block; font-size: .9375rem; color: var(--bk-ink); font-variant-numeric: tabular-nums; }
.ma-row-date span { font-size: .78rem; color: var(--bk-muted); font-variant-numeric: tabular-nums; }
.ma-row-body p { margin: 0; }
.ma-row-tests { font-size: .9375rem; color: var(--bk-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ma-row-ref { font-family: "IBM Plex Mono", ui-monospace, monospace; font-size: .75rem; color: var(--bk-faint); margin-top: .1rem !important; }
.ma-row.is-off .ma-row-date b, .ma-row.is-off .ma-row-tests { color: var(--bk-muted); }

/* Empty */
.ma-empty { padding: 2.5rem 1.5rem; border-radius: 20px; background: var(--bk-white); box-shadow: 0 0 0 1px var(--bk-line); text-align: center; }
.ma-empty-ic { display: inline-grid; place-items: center; width: 52px; height: 52px; margin-bottom: .9rem; border-radius: 16px; background: var(--bk-blue-soft); color: var(--bk-blue); }
.ma-empty-ic svg { width: 24px; height: 24px; }
.ma-empty h2 { margin: 0 0 .35rem; font-size: 1.125rem; font-weight: 700; color: var(--bk-ink); }
.ma-empty p { margin: 0 auto 1.25rem; max-width: 30rem; color: var(--bk-muted); line-height: 1.6; }
.ma-empty--slim { padding: 1.5rem; text-align: left; }
.ma-empty--slim p { margin: 0; max-width: none; }

/* Side */
.ma-side { display: grid; gap: 1rem; position: sticky; top: calc(var(--bk-top-h) + 1rem); }
.ma-card { padding: 1.35rem; border-radius: 20px; background: var(--bk-white); box-shadow: 0 0 0 1px var(--bk-line); }
.ma-acct { display: flex; gap: .85rem; align-items: center; }
.ma-acct-text { min-width: 0; }
.ma-acct h2 { margin: 0; font-size: 1.0625rem; font-weight: 700; color: var(--bk-ink); }
.ma-acct p { margin: .1rem 0 0; font-size: .8125rem; color: var(--bk-muted); overflow-wrap: anywhere; }

.ma-path { display: grid; gap: 0; margin-top: 1.25rem; padding-top: 1.1rem; border-top: 1px solid var(--bk-line); }
.ma-path-step { position: relative; display: flex; gap: .75rem; padding-bottom: .9rem; }
.ma-path-step:last-child { padding-bottom: 0; }
.ma-path-step:not(:last-child)::after { content: ""; position: absolute; left: 10px; top: 24px; bottom: 2px; width: 2px; background: var(--bk-line); }
.ma-path-dot { display: grid; place-items: center; flex: none; width: 22px; height: 22px; border-radius: 50%; border: 2px solid var(--bk-line-strong); background: var(--bk-white); }
.ma-path-dot svg { width: 12px; height: 12px; stroke-width: 3; }
.ma-path-step.is-done .ma-path-dot { border-color: var(--bk-teal); background: var(--bk-teal); color: var(--bk-ink); }
.ma-path-step.is-current .ma-path-dot { border-color: var(--bk-blue); box-shadow: inset 0 0 0 4px var(--bk-white), inset 0 0 0 10px var(--bk-blue); }
.ma-path-step b { display: block; font-size: .875rem; color: var(--bk-ink); }
.ma-path-step span { font-size: .8125rem; color: var(--bk-muted); }
.ma-path-step:not(.is-current):not(.is-done) b { color: var(--bk-muted); font-weight: 600; }

.ma-limit { margin-top: 1.1rem; padding-top: 1.1rem; border-top: 1px solid var(--bk-line); }
.ma-limit p { margin: 0 0 .85rem; font-size: .875rem; line-height: 1.55; color: var(--bk-text); }
.ma-limit b { color: var(--bk-ink); }
.ma-book-off { width: 100%; background: var(--bk-page); color: var(--bk-faint); border-color: var(--bk-line); cursor: not-allowed; box-shadow: none; }

.ma-help h2 { margin: 0 0 .35rem; font-size: 1rem; font-weight: 700; color: var(--bk-ink); }
.ma-help p { margin: 0 0 .9rem; font-size: .875rem; line-height: 1.55; color: var(--bk-muted); }
.ma-call { display: flex; align-items: center; gap: .55rem; min-height: 44px; padding: 0 .9rem; border-radius: 12px; background: var(--bk-page); color: var(--bk-ink); font-weight: 600; text-decoration: none; font-variant-numeric: tabular-nums; }
.ma-call:hover { background: var(--bk-blue-soft); color: var(--bk-ink); }
.ma-call svg { width: 17px; height: 17px; color: var(--bk-blue); }

@media (max-width: 899.98px) {
    .ma-grid { grid-template-columns: 1fr; }
    .ma-side { position: static; }
}
@media (max-width: 640px) {
    .ma-who { display: none; }
    .ma-nav-link span { display: none; }
    .ma-nav-link { padding: 0 .6rem; }
    .ma-main { padding-top: 1.5rem; }
    .ma-head .ma-book { width: 100%; }
    .ma-next { padding: 1.15rem; border-radius: 16px; }
    .ma-facts > div { grid-template-columns: 1fr; gap: .3rem; }
    .ma-next-actions .ma-btn { flex: 1; }
    .ma-row { grid-template-columns: 1fr auto; gap: .35rem 1rem; }
    .ma-row-body { grid-column: 1 / -1; grid-row: 2; }
    .ma-row-tests { white-space: normal; }
}
</style>

<script>
(function () {
    /* Copy the reference number */
    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            var text = document.getElementById(b.dataset.copy).textContent.trim();
            var done = function () {
                b.classList.add('is-done');
                b.setAttribute('aria-label', 'Copied');
                setTimeout(function () { b.classList.remove('is-done'); b.setAttribute('aria-label', 'Copy reference number'); }, 1600);
            };
            if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () {});
        });
    });

    /* Add to calendar: a small .ics file any phone or calendar app can open */
    var ics = document.getElementById('maIcs');
    if (ics) ics.addEventListener('click', function () {
        var d = ics.dataset;
        var esc = function (s) { return String(s || '').replace(/([,;\\])/g, '\\$1').replace(/\n/g, '\\n'); };
        var body = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//PolyMedic//Patient portal//EN',
            'BEGIN:VEVENT',
            'UID:' + d.ref + '@polymedic',
            'DTSTAMP:' + new Date().toISOString().replace(/[-:]/g, '').slice(0, 15) + 'Z',
            'DTSTART:' + d.start, 'DTEND:' + d.end,
            'SUMMARY:' + esc('PolyMedic appointment'),
            'LOCATION:' + esc(d.where),
            'DESCRIPTION:' + esc((d.tests ? 'Tests: ' + d.tests + '\n' : '') + 'Reference: ' + d.ref + '\nPay at the clinic.'),
            'BEGIN:VALARM', 'TRIGGER:-PT2H', 'ACTION:DISPLAY', 'DESCRIPTION:PolyMedic appointment', 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR'
        ].join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([body], { type: 'text/calendar' }));
        a.download = 'polymedic-' + d.ref + '.ics';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    });
})();
</script>
<?= $this->endSection() ?>
