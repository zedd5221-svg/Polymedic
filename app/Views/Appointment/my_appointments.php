<?= $this->extend('Layouts/AppointmentLayout') ?>
<?= $this->section('AppointmentContent') ?>
<link href="<?= base_url('assets/css/patient-booking.css') ?>" rel="stylesheet">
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

$isTemp   = PatientAccountModel::isTemporary($account);
$canBook  = $limitMessage === null;
$success  = session()->getFlashdata('success');
$info     = session()->getFlashdata('info');
$x        = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
$statusUi = [
    'pending'   => ['Pending',   'is-pending', 'Waiting for the clinic to confirm.'],
    'approved'  => ['Approved',  'is-ok',      'Confirmed — please come in on your appointment date.'],
    'visited'   => ['Visited',   'is-pending', 'You visited PolyMedic. Your results are being prepared.'],
    'completed' => ['Completed', 'is-ok',      'Visit done — your results are ready at the clinic.'],
    'late'      => ['Late',      'is-pending', 'You missed the time — please talk to the front desk.'],
    'cancelled' => ['Cancelled', 'is-off',     'This appointment was cancelled.'],
    'no_show'   => ['No-show',   'is-off',     'Marked as not attended.'],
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
?>
<div class="bk" id="bk">
    <header class="bk-top is-dark">
        <div class="bk-wrap bk-top-inner">
            <a class="bk-brand" href="<?= base_url() ?>">
                <img src="<?= base_url('assets/images/logo4.png') ?>" alt="">
                <span><b>PolyMedic</b><small>My appointments</small></span>
            </a>
            <div class="ma-top-actions">
                <form method="post" action="<?= site_url('appointment/account/logout') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="ma-out">Sign out</button>
                </form>
                <a class="bk-exit" href="<?= base_url() ?>"><?= $x ?><span>Home</span></a>
            </div>
        </div>
    </header>

    <section class="bk-hero">
        <div class="bk-wrap">
            <div class="bk-hero-text">
                <p class="bk-kicker">Your account</p>
                <h1>My appointments</h1>
                <p><?= $isTemp
                    ? 'Your account is temporary until you visit PolyMedic for your appointment.'
                    : 'Your account is approved. You can book one appointment at a time — the next one once your results are ready.' ?></p>
            </div>
        </div>
    </section>

    <main class="bk-main">
        <div class="bk-wrap ma-wrap">

            <!-- Account summary -->
            <section class="bk-card ma-account" aria-labelledby="maAccountTitle">
                <div class="ma-account-main">
                    <h2 id="maAccountTitle"><?= esc($account['full_name'] ?: 'Patient') ?></h2>
                    <p><?= esc($account['email']) ?><?= ! empty($account['contact_number']) ? ' · ' . esc($account['contact_number']) : '' ?></p>
                </div>
                <span class="ma-chip <?= $isTemp ? 'is-pending' : 'is-ok' ?>">
                    <?= $isTemp ? 'Temporary account' : 'Approved account' ?>
                </span>
            </section>

            <?php if ($success): ?>
                <p class="ma-msg is-ok" role="status"><?= esc($success) ?></p>
            <?php elseif ($info): ?>
                <p class="ma-msg" role="status"><?= esc($info) ?></p>
            <?php endif; ?>

            <?php if (! $canBook): ?>
                <div class="ma-msg is-warn" role="status">
                    <strong><?= $isTemp ? 'Account waiting for approval' : 'One appointment at a time' ?></strong>
                    <span><?= esc($limitMessage) ?></span>
                </div>
            <?php endif; ?>

            <!-- Appointments -->
            <section class="bk-card ma-list" aria-labelledby="maListTitle">
                <header class="ma-list-head">
                    <h2 id="maListTitle">Appointments <span class="ma-count"><?= count($appointments) ?></span></h2>
                    <?php if ($canBook): ?>
                        <a class="bk-btn bk-btn-primary ma-book" href="<?= base_url('appointment/book') ?>">Book an appointment</a>
                    <?php else: ?>
                        <button type="button" class="bk-btn ma-book" disabled title="<?= esc($limitMessage, 'attr') ?>">Book an appointment</button>
                    <?php endif; ?>
                </header>

                <?php if (! $appointments): ?>
                    <p class="ma-empty">You have no appointments yet.</p>
                <?php else: ?>
                    <ul class="ma-items">
                        <?php foreach ($appointments as $a):
                            $key  = in_array($a['stage'], ['visited', 'completed'], true) ? $a['stage'] : $a['status'];
                            $st   = $statusUi[$key] ?? [ucfirst((string) $a['status']), 'is-off', ''];
                            $svcs = $servicesOf($a);
                            $when = strtotime($a['appointment_date'] . ' ' . $a['appointment_time']);
                        ?>
                            <li class="ma-item">
                                <div class="ma-date" aria-hidden="true">
                                    <span><?= esc(date('M', $when)) ?></span>
                                    <b><?= esc(date('j', $when)) ?></b>
                                </div>
                                <div class="ma-body">
                                    <p class="ma-when"><?= esc(date('l, F j, Y', $when)) ?> · <?= esc(date('g:i A', $when)) ?></p>
                                    <p class="ma-svcs"><?= $svcs ? esc(implode(', ', $svcs)) : (in_array($a['service_type'] ?? '', ['laboratory', 'xray', 'both', 'consultation'], true) ? 'Tests to be chosen at the clinic' : 'Services not listed') ?></p>
                                    <p class="ma-ref">Ref. <?= esc($a['reference_number']) ?> · <?= esc($st[2]) ?></p>
                                </div>
                                <span class="ma-chip <?= esc($st[1], 'attr') ?>"><?= esc($st[0]) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <p class="ma-help">Need to cancel or change an appointment? Call <a class="bk-tel" href="tel:<?= esc(preg_replace('/[^0-9+]/', '', config('Clinic')->phone), 'attr') ?>"><?= esc(config('Clinic')->phone) ?></a>.</p>
        </div>
    </main>
</div>

<style>
.ma-wrap { max-width: 760px; }
.ma-top-actions { display: flex; align-items: center; gap: .5rem; }
.ma-top-actions form { margin: 0; }
.ma-out { padding: .35rem .7rem; border: 1px solid rgba(255,255,255,.25); border-radius: 8px; background: transparent; color: #fff; font-size: .8125rem; font-weight: 600; cursor: pointer; }
.ma-out:hover { background: rgba(255,255,255,.08); }

.ma-account { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: 1.25rem 1.5rem; margin-bottom: 1rem; }
.ma-account h2 { font-size: 1.125rem; font-weight: 700; }
.ma-account p { margin: .2rem 0 0; color: var(--bk-muted); font-size: .9rem; word-break: break-all; }

.ma-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .25rem .65rem; border-radius: 999px; font-size: .78rem; font-weight: 700; white-space: nowrap; }
.ma-chip::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.ma-chip.is-pending { background: var(--bk-amber-soft); color: var(--bk-amber); }
.ma-chip.is-ok      { background: var(--bk-teal-soft); color: var(--bk-teal-ink); }
.ma-chip.is-off     { background: var(--bk-page); color: var(--bk-muted); }

.ma-msg { display: flex; flex-direction: column; gap: .2rem; margin: 0 0 1rem; padding: .85rem 1rem; border-radius: var(--bk-radius); background: var(--bk-blue-soft); color: var(--bk-ink); font-size: .92rem; }
.ma-msg.is-ok { background: var(--bk-teal-soft); color: var(--bk-teal-ink); }
.ma-msg.is-warn { background: var(--bk-amber-soft); color: var(--bk-amber); border-left: 4px solid var(--bk-amber); }
.ma-msg strong { color: inherit; }

.ma-list { padding: 0; overflow: hidden; }
.ma-list-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: 1rem 1.5rem; border-bottom: 1px solid var(--bk-line); }
.ma-list-head h2 { font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: .5rem; }
.ma-count { padding: .05rem .5rem; border-radius: 999px; background: var(--bk-page); color: var(--bk-muted); font-size: .8rem; }
.ma-book:disabled { background: var(--bk-page); color: var(--bk-faint); border-color: var(--bk-line); cursor: not-allowed; }
.ma-empty { margin: 0; padding: 2rem 1.5rem; text-align: center; color: var(--bk-muted); }

.ma-items { list-style: none; margin: 0; padding: 0; }
.ma-item { display: grid; grid-template-columns: auto 1fr auto; gap: 1rem; align-items: center; padding: 1rem 1.5rem; }
.ma-item + .ma-item { border-top: 1px solid var(--bk-line); }
.ma-date { display: grid; place-items: center; width: 52px; height: 56px; border-radius: 10px; background: var(--bk-blue-soft); color: var(--bk-blue); line-height: 1.1; }
.ma-date span { font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; }
.ma-date b { font-size: 1.3rem; }
.ma-body { min-width: 0; }
.ma-body p { margin: 0; }
.ma-when { font-weight: 700; color: var(--bk-ink); }
.ma-svcs { margin-top: .15rem !important; color: var(--bk-text); font-size: .9rem; }
.ma-ref { margin-top: .2rem !important; color: var(--bk-muted); font-size: .8rem; }
.ma-help { margin: 1rem 0 0; text-align: center; color: var(--bk-muted); font-size: .85rem; }
@media (max-width: 560px) {
    .ma-item { grid-template-columns: auto 1fr; }
    .ma-item .ma-chip { grid-column: 2; justify-self: start; }
    .ma-account, .ma-list-head, .ma-item { padding-left: 1rem; padding-right: 1rem; }
}
</style>
<?= $this->endSection() ?>
