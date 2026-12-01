<?= $this->extend('Layouts/ReceptionistLayout') ?>

<?= $this->section('pageTitle') ?>Appointments<?= $this->endSection() ?>

<?= $this->section('receptionistContent') ?>

<?php
/* ------------------------------------------------------------------
   View-local helpers. No controller or database logic is changed.
   ------------------------------------------------------------------ */
$appointmentList = (isset($appointments) && is_array($appointments)) ? $appointments : [];

/* Reduce any value to a safe CSS class fragment. */
$slug = static function ($value, $fallback = '') {
    $value = strtolower(trim((string) $value));
    $value = preg_replace('/[^a-z0-9_-]/', '', $value);
    return $value !== '' ? $value : $fallback;
};

$initialsOf = static function ($name) {
    $name = trim((string) $name);
    if ($name === '') { return '?'; }
    $parts = preg_split('/\s+/', $name);
    $first = function_exists('mb_substr') ? mb_substr($parts[0], 0, 1) : substr($parts[0], 0, 1);
    $last  = '';
    if (count($parts) > 1) {
        $lastPart = end($parts);
        $last = function_exists('mb_substr') ? mb_substr($lastPart, 0, 1) : substr($lastPart, 0, 1);
    }
    $out = $first . $last;
    return function_exists('mb_strtoupper') ? mb_strtoupper($out) : strtoupper($out);
};

$statusMeta = [
    'pending'   => ['label' => 'Pending',   'tone' => 'pending'],
    'approved'  => ['label' => 'Approved',  'tone' => 'approved'],
    'cancelled' => ['label' => 'Cancelled', 'tone' => 'cancelled'],
    'late'      => ['label' => 'Late',      'tone' => 'late'],
    'expired'   => ['label' => 'Expired',   'tone' => 'cancelled'],
];

/* Tally each status so the tabs can show real counts. */
$statusCounts = ['all' => count($appointmentList)];
foreach ($appointmentList as $row) {
    $s = $slug($row['status'] ?? '', 'pending');
    $statusCounts[$s] = ($statusCounts[$s] ?? 0) + 1;
}

$filterTabs = [
    'all'       => ['label' => 'All',       'count' => $statusCounts['all']       ?? 0],
    'pending'   => ['label' => 'Pending',   'count' => $statusCounts['pending']   ?? 0],
    'approved'  => ['label' => 'Approved',  'count' => $statusCounts['approved']  ?? 0],
    'cancelled' => ['label' => 'Cancelled', 'count' => $statusCounts['cancelled'] ?? 0],
    'late'      => ['label' => 'Late',      'count' => $statusCounts['late']      ?? 0],
    'expired'   => ['label' => 'Expired',   'count' => $statusCounts['expired']   ?? 0],
];

/* Export rows. */
$exportRows = [];
foreach ($appointmentList as $appt) {
    $id = (string) ($appt['id'] ?? '');
    if ($id === '') { continue; }

    $labList  = json_decode($appt['lab_services']  ?? '[]', true);
    $xrayList = json_decode($appt['xray_services'] ?? '[]', true);

    $labList  = is_array($labList)  ? array_filter(array_map('trim', $labList))  : [];
    $xrayList = is_array($xrayList) ? array_filter(array_map('trim', $xrayList)) : [];
    $services = array_merge($labList, $xrayList);

    $exportRows[$id] = [
        'reference' => (string) ($appt['reference_number'] ?? ''),
        'patient'   => (string) ($appt['full_name'] ?? ''),
        'age'       => $appt['age'] ?? '',
        'sex'       => (string) ($appt['gender'] ?? ''),
        'type'      => (!empty($labList) && !empty($xrayList))
                        ? 'Both'
                        : (!empty($xrayList) ? 'X-Ray' : (!empty($labList) ? 'Laboratory'
                            : (['laboratory' => 'Laboratory', 'lab' => 'Laboratory', 'xray' => 'X-Ray', 'both' => 'Both', 'consultation' => 'Not sure yet'][strtolower((string) ($appt['service_type'] ?? ''))] ?? ''))),
        'status'    => ucfirst($slug($appt['status'] ?? '', 'pending')),
        'services'  => implode('; ', $services),
        'phone'     => (string) ($appt['phone'] ?? ''),
        'email'     => (string) ($appt['email'] ?? ''),
        'requested' => !empty($appt['appointment_date']) ? $appt['appointment_date'] . ' ' . ($appt['appointment_time'] ?? '') : '',
    ];
}
?>

<div class="dx">


    <!-- PAGE HEADER -->
    <header class="dx-head">
        <div>
          
        </div>

        <div class="dx-head-actions">
            <button type="button" class="dx-btn" id="dxCheckAvail">
                <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                Check availability
            </button>
            <button type="button" class="dx-btn" id="dxOverrideOpen">
                <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                Override booking
            </button>
            <button type="button" class="dx-btn" id="dxExport">
                <i class="bi bi-download" aria-hidden="true"></i>
                Export CSV
            </button>
            <a class="dx-btn dx-btn--primary" href="<?= base_url('appointment/book') ?>" target="_blank" rel="noopener">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                New booking
            </a>
        </div>
    </header>


    <!-- WORKLIST -->
    <section class="dx-panel" aria-label="Appointment worklist">

        <div class="dx-tabs" role="group" aria-label="Filter by status">
            <?php foreach ($filterTabs as $key => $tab): ?>
                <button type="button"
                        class="dx-tab<?= $key === 'all' ? ' is-active' : '' ?>"
                        data-status="<?= esc($key, 'attr') ?>"
                        aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>">
                    <?= esc($tab['label']) ?>
                    <span class="dx-tab-count"><?= (int) $tab['count'] ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="dx-filters">
            <div class="dx-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <label class="visually-hidden" for="searchAppointments">Search appointments</label>
                <input type="search"
                       class="dx-input"
                       id="searchAppointments"
                       placeholder="Search patient, reference, email or phone"
                       autocomplete="off">
                <kbd class="dx-kbd" aria-hidden="true">/</kbd>
            </div>
            <?= view('partials/month_filter', [
                'id'    => 'monthAppointments',
                'dates' => array_map(static fn ($a) => $a['appointment_date'] ?? null, $appointmentList),
            ]) ?>
            <?= view('partials/slot_filter', [
                'id'    => 'slotAppointments',
                'slots' => $slotTimes ?? [],
                'times' => array_map(static fn ($a) => $a['appointment_time'] ?? null, $appointmentList),
            ]) ?>
        </div>

        <div class="dx-grid-wrap" id="dxTableWrap"<?= empty($appointmentList) ? ' hidden' : '' ?>>
            <div class="dx-list-head" aria-hidden="true">
                <span>Patient</span>
                <span>Reference</span>
                <span>Scheduled</span>
                <span>Services</span>
                <span>Contact</span>
                <span>Status</span>
                <span>Actions</span>
            </div>

            <div class="dx-cards" id="dxRows">
                <?php foreach ($appointmentList as $appt):

                    $id        = (string) ($appt['id'] ?? '');
                    $reference = (string) ($appt['reference_number'] ?? '');
                    $patient   = trim((string) ($appt['full_name'] ?? '')) ?: 'Unknown patient';
                    $status    = $slug($appt['status'] ?? '', 'pending');
                    $meta      = $statusMeta[$status] ?? $statusMeta['pending'];
                    $isLate    = $status === 'late';
                    $canApprove  = in_array($status, ['pending', 'late'], true);
                    $canCancel   = $status !== 'cancelled';
                    $isCancelled = $status === 'cancelled';

                    $isOverride = !empty($appt['is_override']);

                    $ageRaw = $appt['age'] ?? '';
                    $ageText = is_numeric($ageRaw) ? ((int) $ageRaw) . ' y' : '';

                    $gender   = trim((string) ($appt['gender'] ?? ''));
                    $gender   = strtoupper($gender) === 'N/A' ? '' : $gender;
                    $demo     = implode(' · ', array_filter([$ageText, $gender]));

                    $email = trim((string) ($appt['email'] ?? ''));
                    $phone = trim((string) ($appt['phone'] ?? ''));

                    $dateTs  = !empty($appt['appointment_date']) ? strtotime($appt['appointment_date']) : false;
                    $timeTs  = !empty($appt['appointment_time']) ? strtotime($appt['appointment_time']) : false;

                    $labList  = json_decode($appt['lab_services']  ?? '[]', true);
                    $xrayList = json_decode($appt['xray_services'] ?? '[]', true);

                    $labList  = is_array($labList)  ? array_values(array_filter(array_map('trim', array_map('strval', $labList))))  : [];
                    $xrayList = is_array($xrayList) ? array_values(array_filter(array_map('trim', array_map('strval', $xrayList)))) : [];

                    $allServices = array_merge($labList, $xrayList);
                    $testsTbd    = false;

                    if (!empty($labList) && !empty($xrayList)) {
                        $kindLabel = 'Both';
                        $kindSlug  = 'both';
                    } elseif (!empty($xrayList)) {
                        $kindLabel = 'X-Ray';
                        $kindSlug  = 'xray';
                    } elseif (!empty($labList)) {
                        $kindLabel = 'Laboratory';
                        $kindSlug  = 'lab';
                    } elseif (isset(['laboratory' => 'Laboratory', 'lab' => 'Laboratory', 'xray' => 'X-Ray', 'both' => 'Both', 'consultation' => 'Not sure yet'][$bookedType = strtolower((string) ($appt['service_type'] ?? ''))])) {
                        // Booked a department without choosing tests; it chooses them.
                        $kindLabel = ['laboratory' => 'Laboratory', 'lab' => 'Laboratory', 'xray' => 'X-Ray', 'both' => 'Both', 'consultation' => 'Not sure yet'][$bookedType];
                        $kindSlug  = ['xray' => 'xray', 'both' => 'both'][$bookedType] ?? 'lab';
                        $testsTbd  = true;
                    } else {
                        $kindLabel = 'Unspecified';
                        $kindSlug  = 'lab';
                    }

                    $shown = array_slice($allServices, 0, 3);
                    $extra = count($allServices) - count($shown);

                    $search = strtolower(implode(' ', array_filter([
                        $patient, $reference, $email, $phone, $kindLabel,
                        implode(' ', $allServices),
                    ])));

                    $showLateTag = $isLate && $status !== 'late';
                ?>
                    <article class="dx-card<?= $isLate ? ' is-stat' : '' ?>"
                             data-key="<?= esc($id, 'attr') ?>"
                             data-id="<?= esc($id, 'attr') ?>"
                             data-status="<?= esc($status, 'attr') ?>"
                             data-reference="<?= esc($reference, 'attr') ?>"
                             data-patient="<?= esc($patient, 'attr') ?>"
                             data-month="<?= $dateTs ? date('Y-m', $dateTs) : '' ?>"
                             data-slot="<?= $timeTs ? date('H:i', $timeTs) : '' ?>"
                             data-search="<?= esc($search, 'attr') ?>">

                        <div class="dx-c dx-c--patient">
                            <span class="dx-avatar" aria-hidden="true"><?= esc($initialsOf($patient)) ?></span>
                            <div class="dx-patient">
                                <h3 class="dx-card-name"><?= esc($patient) ?></h3>
                                <p class="dx-card-demo">
                                    <?php if ($demo !== ''): ?>
                                        <?= esc($demo) ?>
                                    <?php else: ?>
                                        <span class="dx-muted">No age or sex on file</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>

                        <div class="dx-c dx-c--ref">
                            <span class="dx-ref"><?= esc($reference) ?></span>
                            <?php if (!empty($isOverride)): ?>
                                <span class="dx-tag-ovr" title="Override booking">OVR</span>
                            <?php endif; ?>
                        </div>

                        <div class="dx-c dx-c--when">
                            <?php if ($dateTs): ?>
                                <time datetime="<?= esc(date('c', $dateTs), 'attr') ?>">
                                    <span class="dx-date"><?= esc(date('M j, Y', $dateTs)) ?></span>
                                    <?php if ($timeTs): ?>
                                        <span class="dx-time"><?= esc(date('g:i A', $timeTs)) ?></span>
                                    <?php endif; ?>
                                </time>
                            <?php else: ?>
                                <span class="dx-muted">Not scheduled</span>
                            <?php endif; ?>
                        </div>

                        <div class="dx-c dx-c--svc">
                            <span class="dx-kind dx-kind--<?= esc($kindSlug, 'attr') ?>"><?= esc($kindLabel) ?></span>
                            <?php if ($allServices): ?>
                                <span class="dx-svc" title="<?= esc(implode(', ', $allServices), 'attr') ?>">
                                    <?= esc(implode(', ', $shown)) ?><?php if ($extra > 0): ?> <span class="dx-svc-more">+<?= $extra ?></span><?php endif; ?>
                                </span>
                            <?php else: ?>
                                <span class="dx-svc dx-muted"><?= !empty($testsTbd) ? 'Tests to be chosen by the department' : 'No services listed' ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="dx-c dx-c--contact">
                            <?php if ($phone !== '' || $email !== ''): ?>
                                <span class="dx-contact"><?= esc($phone !== '' ? $phone : $email) ?></span>
                            <?php else: ?>
                                <span class="dx-muted">&mdash;</span>
                            <?php endif; ?>
                        </div>

                        <div class="dx-c dx-c--status">
                            <span class="dx-status dx-status--<?= esc($meta['tone'], 'attr') ?>"><?= esc($meta['label']) ?></span>
                        </div>

                        <div class="dx-c dx-c--actions">
                            <a class="dx-icon-btn"
                               href="<?= base_url('receptionist/appointment/view/' . (int) $id) ?>"
                               title="View details"
                               aria-label="View appointment <?= esc($reference, 'attr') ?>">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </a>

                            <?php if ($canApprove): ?>
                                <a class="dx-btn dx-btn--sm dx-btn--primary"
                                   data-post href="<?= base_url('receptionist/appointment/approve/' . (int) $id) ?>"
                                   aria-label="Approve appointment <?= esc($reference, 'attr') ?>"
                                   onclick="return confirm('Approve this appointment?')">
                                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                    Approve
                                </a>
                            <?php endif; ?>

                            <div class="dropdown dx-card-menu">
                                <button type="button"
                                        class="dx-icon-btn"
                                        data-bs-toggle="dropdown"
                                        data-bs-popper-config='{"strategy":"fixed"}'
                                        aria-expanded="false"
                                        aria-label="More actions for <?= esc($reference, 'attr') ?>">
                                    <i class="bi bi-three-dots" aria-hidden="true"></i>
                                </button>

                                <ul class="dropdown-menu dropdown-menu-end dx-menu">
                                    <li>
                                        <a class="dropdown-item"
                                           href="<?= base_url('receptionist/appointment/view/' . (int) $id) ?>">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                            View details
                                        </a>
                                    </li>

                                    <?php if ($canApprove): ?>
                                        <li>
                                            <a class="dropdown-item"
                                               data-post href="<?= base_url('receptionist/appointment/approve/' . (int) $id) ?>"
                                               onclick="return confirm('Approve this appointment?')">
                                                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                                Approve appointment
                                            </a>
                                        </li>
                                    <?php endif; ?>


                                    <?php if ($canCancel): ?>
                                        <li>
                                            <a class="dropdown-item dx-menu-danger"
                                               data-post href="<?= base_url('receptionist/appointment/cancel/' . (int) $id) ?>"
                                               onclick="return confirm('Cancel this appointment?')">
                                                <i class="bi bi-x-circle" aria-hidden="true"></i>
                                                Cancel appointment
                                            </a>
                                        </li>
                                    <?php endif; ?>

                                    <?php if ($isCancelled): ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <span class="dropdown-item-text dx-menu-note">
                                                <i class="bi bi-lock" aria-hidden="true"></i>
                                                Cancelled — no further actions
                                            </span>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- No appointments at all -->
        <div class="dx-empty" id="dxEmpty"<?= empty($appointmentList) ? '' : ' hidden' ?>>
            <div class="dx-empty-icon"><i class="bi bi-inbox" aria-hidden="true"></i></div>
            <h3>No appointments yet</h3>
            <p>Bookings made online and walk-in registrations will appear here.</p>
            <a class="dx-btn dx-btn--primary" href="<?= base_url('appointment/book') ?>" target="_blank" rel="noopener">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                New booking
            </a>
        </div>

        <!-- Filters match nothing -->
        <div class="dx-empty" id="dxNoMatch" hidden>
            <div class="dx-empty-icon"><i class="bi bi-search" aria-hidden="true"></i></div>
            <h3>No matching appointments</h3>
            <p>Try a different search term or clear the filters.</p>
            <button type="button" class="dx-btn" id="dxClearFilters">Clear filters</button>
        </div>

        <footer class="dx-foot" id="dxFoot"<?= empty($appointmentList) ? ' hidden' : '' ?>>
            <span id="dxRange" aria-live="polite"></span>
            <nav class="dx-pager" id="dxPager" aria-label="Pagination"></nav>
        </footer>

    </section>

    <!-- ============================ OVR MODALS ============================ -->
    <div class="ovr-modal" id="ovrCheckModal" hidden>
        <div class="ovr-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ovrCheckTitle">
            <header class="ovr-modal__head">
                <h3 id="ovrCheckTitle">Check availability</h3>
                <button type="button" class="ovr-modal__close" data-close="ovrCheckModal" aria-label="Close">
                    <i class="bi bi-x-lg"></i>
                </button>
            </header>
            <div class="ovr-modal__body">
                <div class="ovr-row">
                    <label for="ovrCheckDate">Date</label>
                    <input type="date" id="ovrCheckDate" class="dx-input">
                </div>
                <div class="ovr-row">
                    <label for="ovrCheckType">Service</label>
                    <select id="ovrCheckType" class="dx-select">
                        <option value="laboratory">Laboratory</option>
                        <option value="xray">X-Ray</option>
                        <option value="both">Both</option>
                    </select>
                </div>
                <div class="ovr-slots" id="ovrCheckSlots">
                    <p class="dx-muted">Pick a date to see the slots.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="ovr-modal" id="ovrBookModal" hidden>
        <div class="ovr-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ovrBookTitle">
            <header class="ovr-modal__head">
                <h3 id="ovrBookTitle">Override booking</h3>
                <button type="button" class="ovr-modal__close" data-close="ovrBookModal" aria-label="Close">
                    <i class="bi bi-x-lg"></i>
                </button>
            </header>
            <form method="post" action="<?= base_url('receptionist/appointment/override-book') ?>" class="ovr-modal__body">
                <?= csrf_field() ?>
                <?php
                    $oldLab  = (array) (old('lab_services')  ?? []);
                    $oldXray = (array) (old('xray_services') ?? []);
                    $oldType = old('service_type') ?: 'laboratory';
                ?>
                <p class="ovr-note">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <span>Books the patient even when the slot is <strong>full or blocked</strong>.
                    The booking is approved straight away and the lab / X-ray requests are created,
                    so the department sees the patient right away. Closed days and past dates still can't be booked.</span>
                </p>

                <fieldset class="ovr-section">
                    <legend>When</legend>
                    <div class="ovr-grid">
                        <div class="ovr-row">
                            <label for="ovrType">Department</label>
                            <select id="ovrType" name="service_type" class="dx-select" required>
                                <option value="laboratory" <?= $oldType === 'laboratory' ? 'selected' : '' ?>>Laboratory</option>
                                <option value="xray" <?= $oldType === 'xray' ? 'selected' : '' ?>>X-Ray</option>
                                <option value="both" <?= $oldType === 'both' ? 'selected' : '' ?>>Both</option>
                            </select>
                        </div>
                        <div class="ovr-row">
                            <label for="ovrDate">Date</label>
                            <input type="date" id="ovrDate" name="appointment_date" class="dx-input" value="<?= esc(old('appointment_date') ?? '', 'attr') ?>" min="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="ovr-row ovr-row--wide">
                            <label for="ovrTime">Time</label>
                            <select id="ovrTime" name="appointment_time" class="dx-select" data-old="<?= esc(old('appointment_time') ?? '', 'attr') ?>" required>
                                <option value="">Pick a date first</option>
                            </select>
                            <small class="ovr-hint" id="ovrTimeHint">Full and blocked times are listed too. That's what the override is for.</small>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="ovr-section">
                    <legend>Patient</legend>
                    <div class="ovr-grid">
                        <div class="ovr-row ovr-row--wide">
                            <?= view('partials/name_fields', [
                                'id'          => 'ovrName',
                                'legacy'      => 'full_name',
                                'value'       => old('full_name') ?? '',
                                'inputClass'  => 'dx-input',
                                'selectClass' => 'dx-select',
                            ]) ?>
                        </div>
                        <div class="ovr-row">
                            <label for="ovrAge">Age</label>
                            <input type="number" id="ovrAge" name="age" class="dx-input" min="0" max="130" value="<?= esc(old('age') ?? '', 'attr') ?>" required>
                        </div>
                        <div class="ovr-row">
                            <label for="ovrGender">Sex</label>
                            <select id="ovrGender" name="gender" class="dx-select" required>
                                <option value="">Select</option>
                                <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                    <option value="<?= $g ?>" <?= old('gender') === $g ? 'selected' : '' ?>><?= $g ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ovr-row">
                            <label for="ovrPhone">Phone <span class="ovr-opt">optional</span></label>
                            <input type="tel" id="ovrPhone" name="phone" class="dx-input" value="<?= esc(old('phone') ?? '', 'attr') ?>" inputmode="tel">
                        </div>
                        <div class="ovr-row">
                            <label for="ovrEmail">Email <span class="ovr-opt">optional</span></label>
                            <input type="email" id="ovrEmail" name="email" class="dx-input" value="<?= esc(old('email') ?? '', 'attr') ?>">
                        </div>
                    </div>
                </fieldset>

                <fieldset class="ovr-section">
                    <legend>Tests</legend>
                    <div class="ovr-svc" data-dept="laboratory">
                        <p class="ovr-svc-title"><i class="bi bi-droplet" aria-hidden="true"></i> Laboratory</p>
                        <div class="ovr-svc-grid">
                            <?php foreach ($labServices ?? [] as $svc): $n = (string) $svc['service_name']; ?>
                                <label class="ovr-check">
                                    <input type="checkbox" name="lab_services[]" value="<?= esc($n, 'attr') ?>" <?= in_array($n, $oldLab, true) ? 'checked' : '' ?>>
                                    <span><?= esc($n) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="ovr-svc" data-dept="xray">
                        <p class="ovr-svc-title"><i class="bi bi-radioactive" aria-hidden="true"></i> X-Ray</p>
                        <div class="ovr-svc-grid">
                            <?php foreach ($xrayServices ?? [] as $svc): $n = (string) $svc['service_name']; ?>
                                <label class="ovr-check">
                                    <input type="checkbox" name="xray_services[]" value="<?= esc($n, 'attr') ?>" <?= in_array($n, $oldXray, true) ? 'checked' : '' ?>>
                                    <span><?= esc($n) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <p class="ovr-hint" id="ovrSvcCount" aria-live="polite">No tests picked yet</p>
                </fieldset>

                <fieldset class="ovr-section">
                    <legend>Why override?</legend>
                    <div class="ovr-row ovr-row--wide">
                        <label for="ovrReason" class="visually-hidden">Reason for override</label>
                        <textarea id="ovrReason" name="override_reason" class="dx-input ovr-reason" rows="2" minlength="5" maxlength="255"
                                  placeholder="e.g. Urgent referral from Dr. Santos, patient already at the counter" required><?= esc(old('override_reason') ?? '') ?></textarea>
                        <small class="ovr-hint">Saved on the booking with your name, so the slot overbooking can be traced.</small>
                    </div>
                </fieldset>

                <div class="ovr-actions">
                    <button type="button" class="dx-btn" data-close="ovrBookModal">Cancel</button>
                    <button type="submit" class="dx-btn dx-btn--primary">
                        <i class="bi bi-shield-check" aria-hidden="true"></i>
                        Book and approve
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<div class="dx-toast" id="dxToast" role="status" aria-live="polite" hidden></div>

<style>
/* =========================================================
   APPOINTMENTS
   Namespaced under .dx so the receptionist layout's generic
   card and table rules cannot leak in.
   Accent aligned with the AdminLayout sidebar blue palette.
   ========================================================= */

.dx {
    --dx-ink:         var(--pm-text, #10202E);
    --dx-text:        var(--pm-text-soft, #3B4C5E);
    --dx-muted:       var(--pm-text-muted, #5D6E80);
    --dx-faint:       var(--pm-text-muted);
    --dx-line:        var(--pm-line, #DDE4EC);
    --dx-line-strong: var(--pm-line-strong, #C3CFDB);
    --dx-line-soft:   var(--pm-line);
    --dx-surface:     var(--pm-surface);
    --dx-subtle:      var(--pm-subtle);
    --dx-row-hover:   var(--pm-subtle);
    --dx-accent:      var(--pm-accent, #175563);
    --dx-accent-dark: var(--pm-accent-hover, #10404B);
    --dx-accent-soft: var(--pm-accent-soft, #EBF2F4);
    --dx-success:     #067647;
    --dx-success-dark:#055C38;
    --dx-danger:      #B42318;
    --dx-danger-dark: #912018;
    --dx-radius:      8px;
    --dx-radius-sm:   6px;
    --dx-ring:        0 0 0 3px rgba(23, 85, 99, 0.2);
    --dx-mono:        var(--pm-mono, ui-monospace, monospace);

    color: var(--dx-text);
}

.dx *:focus-visible {
    outline: 2px solid var(--dx-accent);
    outline-offset: 2px;
}

.dx-muted { color: var(--dx-faint); }

/* ---------- Alerts ---------- */

.dx-alert {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.75rem 1rem;
    margin-bottom: 1rem;
    border: 1px solid transparent;
    border-radius: var(--dx-radius);
    font-size: 0.8125rem;
}

.dx-alert > span { flex: 1; min-width: 0; }
.dx-alert.alert-dismissible { padding-right: 0.75rem; }
.dx-alert .btn-close { position: static; padding: 0.5rem; margin-left: auto; font-size: 0.7rem; }
.dx-alert--success { background: var(--pm-dk-bg-green, #f0fdf4); border-color: var(--pm-dk-edge-green, #bbf7d0); color: var(--pm-dk-fg-green, #166534); }
.dx-alert--error   { background: var(--pm-dk-bg-red, #fef2f2); border-color: var(--pm-dk-edge-red, #fecaca); color: var(--pm-dk-fg-red, #991b1b); }

/* ---------- Page header ---------- */

.dx-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    margin-bottom: 1.25rem;
}

.dx-title {
    margin: 0 0 0.2rem;
    font-size: 1.25rem;
    font-weight: 650;
    letter-spacing: -0.015em;
    color: var(--dx-ink);
}

.dx-lede {
    margin: 0;
    font-size: 0.8125rem;
    color: var(--dx-muted);
}

.dx-head-actions { display: flex; gap: 0.5rem; flex-wrap: wrap; }

/* ---------- Buttons ---------- */

.dx-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    height: 36px;
    padding: 0 0.9rem;
    font-size: 0.8125rem;
    font-weight: 600;
    line-height: 1;
    color: var(--dx-text);
    background: var(--dx-surface);
    border: 1px solid var(--dx-line);
    border-radius: var(--dx-radius-sm);
    white-space: nowrap;
    text-decoration: none;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.dx-btn:hover { background: var(--dx-subtle); border-color: var(--pm-line); color: var(--dx-ink); }
.dx-btn:disabled { opacity: 0.6; cursor: not-allowed; }
.dx-btn i { font-size: 0.9em; }

.dx-btn--primary,
.dx-btn--primary:hover { color: #ffffff; }
.dx-btn--primary { background: var(--dx-accent); border-color: var(--dx-accent); }
.dx-btn--primary:hover { background: var(--dx-accent-dark); border-color: var(--dx-accent-dark); }

.dx-btn--success,
.dx-btn--success:hover { color: #ffffff; }
.dx-btn--success { background: var(--dx-success); border-color: var(--dx-success); }
.dx-btn--success:hover { background: var(--dx-success-dark); border-color: var(--dx-success-dark); }

.dx-btn--danger,
.dx-btn--danger:hover { color: #ffffff; }
.dx-btn--danger { background: var(--dx-danger); border-color: var(--dx-danger); }
.dx-btn--danger:hover { background: var(--dx-danger-dark); border-color: var(--dx-danger-dark); }

.dx-btn--sm { height: 30px; padding: 0 0.7rem; font-size: 0.78rem; }

.dx-icon-btn {
    width: 32px;
    height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    color: var(--dx-muted);
    background: transparent;
    border: 1px solid transparent;
    border-radius: var(--dx-radius-sm);
    cursor: pointer;
    transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.dx-icon-btn:hover,
.dx-icon-btn[aria-expanded="true"] {
    background: var(--dx-line-soft);
    color: var(--dx-ink);
    border-color: var(--dx-line);
}

/* ---------- Inputs ---------- */

.dx-input,
.dx-select {
    width: 100%;
    height: 36px;
    padding: 0 0.75rem;
    font-size: 0.8125rem;
    color: var(--dx-ink);
    background-color: var(--dx-surface);
    border: 1px solid var(--dx-line);
    border-radius: var(--dx-radius-sm);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.dx-input::placeholder { color: var(--dx-faint); }

.dx-input:focus,
.dx-select:focus {
    outline: none;
    border-color: var(--dx-accent);
    box-shadow: var(--dx-ring);
}

.dx-search { position: relative; flex: 1 1 280px; max-width: 380px; }
.dx-search > i {
    position: absolute;
    left: 0.75rem;
    top: 50%;
    transform: translateY(-50%);
    font-size: 0.8rem;
    color: var(--dx-faint);
    pointer-events: none;
}

.dx-search .dx-input { padding-left: 2.1rem; }

.dx-kbd {
    position: absolute;
    right: 0.6rem;
    top: 50%;
    transform: translateY(-50%);
    padding: 0.05rem 0.35rem;
    font-family: var(--dx-mono);
    font-size: 0.7rem;
    line-height: 1.3;
    color: var(--dx-muted);
    background: var(--dx-subtle);
    border: 1px solid var(--dx-line);
    border-radius: 4px;
    box-shadow: none;
    pointer-events: none;
}

.dx-search .dx-input:focus ~ .dx-kbd,
.dx-search .dx-input:not(:placeholder-shown) ~ .dx-kbd { display: none; }

/* ---------- Worklist panel ---------- */

.dx-panel {
    background: var(--dx-surface);
    border: 1px solid var(--dx-line);
    border-radius: var(--dx-radius);
    overflow: hidden;
}

.dx-tabs {
    display: flex;
    gap: 0.25rem;
    padding: 0 0.75rem;
    border-bottom: 1px solid var(--dx-line);
    overflow-x: auto;
    scrollbar-width: none;
}

.dx-tabs::-webkit-scrollbar { display: none; }

.dx-tab {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.85rem 0.6rem;
    font-size: 0.8125rem;
    font-weight: 600;
    color: var(--dx-muted);
    background: none;
    border: 0;
    white-space: nowrap;
    cursor: pointer;
    transition: color 0.15s ease;
}

.dx-tab::after {
    content: "";
    position: absolute;
    left: 0.4rem;
    right: 0.4rem;
    bottom: -1px;
    height: 2px;
    border-radius: 2px 2px 0 0;
    background: transparent;
}

.dx-tab:hover { color: var(--dx-ink); }
.dx-tab.is-active { color: var(--dx-ink); }
.dx-tab.is-active::after { background: var(--dx-accent); }

.dx-tab-count {
    min-width: 1.4rem;
    padding: 0.05rem 0.4rem;
    font-size: 0.7rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    text-align: center;
    color: var(--dx-muted);
    background: var(--dx-line-soft);
    border-radius: 4px;
}

.dx-tab.is-active .dx-tab-count { color: var(--dx-accent); background: var(--dx-accent-soft); }

.dx-filters {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    padding: 0.75rem 1rem;
}

/* ---------- Worklist (one row per appointment) ---------- */

.dx-grid-wrap { border-top: 1px solid var(--dx-line); }

.dx-list-head,
.dx-card {
    display: grid;
    grid-template-columns:
        minmax(180px, 1.7fr)   /* patient   */
        minmax(104px, 0.9fr)   /* reference */
        minmax(96px, 0.85fr)   /* scheduled */
        minmax(150px, 1.6fr)   /* services  */
        minmax(108px, 0.9fr)   /* contact   */
        96px                   /* status    */
        168px;                 /* actions   */
    column-gap: 1rem;
    align-items: center;
    padding: 0 1rem;
}

.dx-list-head {
    height: 36px;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--dx-muted);
    background: var(--dx-subtle);
    border-bottom: 1px solid var(--dx-line);
}

.dx-list-head > :last-child { text-align: right; }

.dx-cards { display: block; }

.dx-card {
    position: relative;
    min-height: 60px;
    padding-top: 0.6rem;
    padding-bottom: 0.6rem;
    background: var(--dx-surface);
    border-bottom: 1px solid var(--dx-line-soft);
    transition: background-color 0.12s ease;
}

.dx-card:hover { background: var(--dx-row-hover); }

/* Late appointments: a quiet edge marker, not a tinted card */
.dx-card.is-stat::before {
    content: "";
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 3px;
    background: var(--dx-danger);
}

.dx-card.is-hidden { display: none; }

.dx-c { min-width: 0; }

/* ---- patient ---- */

.dx-c--patient {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.dx-avatar {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 32px;
    height: 32px;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.02em;
    color: var(--dx-text);
    background: var(--dx-line-soft);
    border-radius: 50%;
}

.dx-patient { min-width: 0; }

.dx-card-name {
    margin: 0;
    font-size: 0.85rem;
    font-weight: 600;
    line-height: 1.3;
    color: var(--dx-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dx-card-demo {
    margin: 0.05rem 0 0;
    font-size: 0.74rem;
    color: var(--dx-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* ---- reference ---- */

.dx-c--ref {
    display: flex;
    align-items: center;
    gap: 0.35rem;
}

.dx-ref {
    font-family: var(--dx-mono);
    font-size: 0.76rem;
    font-weight: 500;
    color: var(--dx-text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dx-tag-ovr {
    flex-shrink: 0;
    padding: 0 0.3rem;
    font-size: 0.62rem;
    font-weight: 600;
    letter-spacing: 0.04em;
    line-height: 1.6;
    color: var(--dx-text);
    background: var(--dx-surface);
    border: 1px solid var(--dx-line-strong);
    border-radius: 4px;
}

/* ---- scheduled ---- */

.dx-c--when time {
    display: flex;
    flex-direction: column;
    line-height: 1.3;
    font-variant-numeric: tabular-nums;
}

.dx-date { font-size: 0.8rem; color: var(--dx-ink); white-space: nowrap; }
.dx-time { font-size: 0.74rem; color: var(--dx-muted); white-space: nowrap; }

/* ---- services ---- */

.dx-c--svc {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    line-height: 1.3;
}

.dx-kind {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--dx-text);
    white-space: nowrap;
}

.dx-kind::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 2px;
    background: var(--kind, var(--dx-faint));
}

.dx-kind--lab  { --kind: #175563; }
.dx-kind--xray { --kind: #0E8A7E; }
.dx-kind--both { --kind: #D29A1E; }

.dx-svc {
    font-size: 0.78rem;
    color: var(--dx-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.dx-svc-more { color: var(--dx-text); font-weight: 600; }

/* ---- contact ---- */

.dx-contact {
    display: block;
    font-size: 0.8rem;
    color: var(--dx-text);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* ---- actions ---- */

.dx-c--actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.35rem;
}

.dx-card-menu { flex-shrink: 0; }

/* ---- dropdown menu ---- */

.dx-menu {
    min-width: 13rem;
    padding: 0.3rem;
    font-size: 0.8125rem;
    border: 1px solid var(--dx-line);
    border-radius: 9px;
    box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.22), 0 2px 6px rgba(15, 23, 42, 0.06);
    background: var(--dx-surface);
}

.dx-menu .dropdown-item {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.5rem 0.65rem;
    color: var(--dx-text);
    border-radius: 6px;
    text-decoration: none;
    font-weight: 500;
}

.dx-menu .dropdown-item i {
    font-size: 0.9rem;
    color: var(--dx-faint);
    width: 1.05rem;
    text-align: center;
    flex-shrink: 0;
}

.dx-menu .dropdown-item:hover,
.dx-menu .dropdown-item:focus {
    background: var(--dx-line-soft);
    color: var(--dx-ink);
}

.dx-menu .dropdown-item:hover i,
.dx-menu .dropdown-item:focus i {
    color: var(--dx-text);
}

.dx-menu .dropdown-divider {
    margin: 0.3rem 0.2rem;
    border-color: var(--dx-line-soft);
}

.dx-menu .dx-menu-danger,
.dx-menu .dx-menu-danger i { color: var(--dx-danger); }

.dx-menu .dx-menu-danger:hover,
.dx-menu .dx-menu-danger:focus {
    background: var(--pm-dk-bg-red, #fef2f2);
    color: var(--dx-danger-dark);
}

.dx-menu .dx-menu-danger:hover i,
.dx-menu .dx-menu-danger:focus i {
    color: var(--dx-danger-dark);
}

.dx-menu .dx-menu-note {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.4rem 0.65rem;
    font-size: 0.75rem;
    color: var(--dx-faint);
    cursor: default;
}

.dx-menu .dx-menu-note i { color: var(--dx-faint); font-size: 0.8rem; }
.dx-menu .dx-menu-note:hover { background: transparent; }

/* ---- status pill ---- */

.dx-status {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.2rem 0.55rem;
    font-size: 0.72rem;
    font-weight: 600;
    white-space: nowrap;
    color: var(--tone-fg);
    background: var(--tone-bg);
    border-radius: 4px;
}

.dx-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--tone-dot);
}

.dx-status--pending   { --tone-bg: #FEF6E7; --tone-fg: #93370D; --tone-dot: #DC6803; }
.dx-status--approved  { --tone-bg: #EBF2F4; --tone-fg: #10404B; --tone-dot: #175563; }
.dx-status--cancelled { --tone-bg: var(--pm-subtle); --tone-fg: #475467; --tone-dot: #98A2B3; }
.dx-status--late      { --tone-bg: #FEF3F2; --tone-fg: #B42318; --tone-dot: #F04438; }

/* ---------- Empty states and footer ---------- */

.dx-empty { padding: 3.5rem 1rem; text-align: center; border-top: 1px solid var(--dx-line); }

.dx-empty-icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    margin: 0 auto 0.85rem;
    font-size: 1.2rem;
    color: var(--dx-faint);
    background: var(--dx-line-soft);
    border-radius: 8px;
}

.dx-empty h3 { margin: 0 0 0.25rem; font-size: 0.95rem; font-weight: 600; color: var(--dx-ink); }
.dx-empty p { max-width: 26rem; margin: 0 auto 1rem; font-size: 0.8125rem; color: var(--dx-muted); }

.dx-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.7rem 1rem;
    font-size: 0.78rem;
    color: var(--dx-muted);
    border-top: 1px solid var(--dx-line);
}

.dx-foot strong { font-weight: 600; color: var(--dx-ink); font-variant-numeric: tabular-nums; }

.dx-pager { display: flex; align-items: center; gap: 0.25rem; }

.dx-page {
    min-width: 30px;
    height: 30px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 0.45rem;
    font-size: 0.78rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: var(--dx-text);
    background: var(--dx-surface);
    border: 1px solid var(--dx-line);
    border-radius: var(--dx-radius-sm);
    cursor: pointer;
}

.dx-page:hover:not(:disabled) { background: var(--dx-subtle); border-color: var(--pm-line); }
.dx-page:disabled { opacity: 0.45; cursor: not-allowed; }
.dx-page[aria-current="page"] { color: var(--dx-accent); background: var(--dx-accent-soft); border-color: var(--pm-dk-edge-teal, #C5DCE0); }
.dx-page-gap { min-width: 20px; text-align: center; color: var(--dx-faint); }

/* ---------- Toast ---------- */

.dx-toast {
    position: fixed;
    right: 1.25rem;
    bottom: 1.25rem;
    z-index: 1090;
    display: flex;
    align-items: center;
    gap: 0.55rem;
    max-width: min(26rem, calc(100vw - 2.5rem));
    padding: 0.7rem 1rem;
    font-size: 0.8125rem;
    color: #f8fafc;
    background: var(--pm-ink, #142D36);
    border-radius: 9px;
    box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.45);
}

.dx-toast i { color: #34d399; }
.dx-toast.is-error i { color: #f87171; }

/* ---------- Responsive ---------- */

/* Widths assume the expanded sidebar; contact goes first, then rows stack. */
@media (max-width: 1360px) {
    .dx-list-head,
    .dx-card {
        grid-template-columns:
            minmax(170px, 1.6fr) minmax(100px, 0.9fr) minmax(96px, 0.85fr)
            minmax(140px, 1.5fr) 96px 168px;
    }

    .dx-list-head > :nth-child(5),
    .dx-c--contact { display: none; }
}

@media (max-width: 1200px) {
    .dx-list-head { display: none; }

    .dx-card {
        grid-template-columns: minmax(0, 1fr) auto;
        grid-template-areas:
            "patient status"
            "when    ref"
            "svc     svc"
            "actions actions";
        row-gap: 0.55rem;
        padding: 0.85rem 1rem;
    }

    .dx-c--patient { grid-area: patient; }
    .dx-c--status  { grid-area: status; }
    .dx-c--when    { grid-area: when; }
    .dx-c--ref     { grid-area: ref; justify-content: flex-end; }
    .dx-c--svc     { grid-area: svc; }
    .dx-c--actions { grid-area: actions; justify-content: flex-start; }
    .dx-c--when time { flex-direction: row; gap: 0.4rem; }
}

@media (max-width: 768px) {
    .dx-head { flex-direction: column; align-items: stretch; }
    .dx-head-actions .dx-btn { flex: 1; }

    .dx-filters .dx-search { flex-basis: 100%; max-width: none; }
    .dx-kbd { display: none; }

    .dx-foot { justify-content: center; }
}

@media (prefers-reduced-motion: reduce) {
    .dx * { transition: none !important; }
}

@media print {
    .dx-head-actions,
    .dx-tabs,
    .dx-filters,
    .dx-foot,
    .dx-c--actions { display: none !important; }

    .dx-panel { border: 0; }
    .dx-card.is-hidden { display: grid; }
}

/* ===================== OVERRIDE / AVAILABILITY MODALS ===================== */
.ovr-modal {
    position: fixed; inset: 0; z-index: 1080;
    display: grid; place-items: center;
    padding: 1rem;
    background: rgba(10, 18, 24, 0.5);
    -webkit-backdrop-filter: blur(2px); backdrop-filter: blur(2px);
    animation: ovrFade 0.18s ease-out;
}
.ovr-modal[hidden] { display: none; }
.ovr-modal__dialog {
    display: flex; flex-direction: column;
    width: 100%; max-width: 640px; max-height: calc(100vh - 2rem);
    background: var(--pm-surface); color: var(--pm-text);
    border-radius: 16px;
    box-shadow: 0 24px 60px -12px rgba(10, 18, 24, 0.35), 0 2px 6px rgba(10, 18, 24, 0.08);
    animation: ovrRise 0.22s cubic-bezier(0.23, 1, 0.32, 1);
    overflow: hidden;
}
#ovrCheckModal .ovr-modal__dialog { max-width: 520px; }
.ovr-modal__head {
    display: flex; align-items: center; justify-content: space-between; gap: 1rem;
    padding: 1rem 1.25rem; border-bottom: 1px solid var(--pm-line);
}
.ovr-modal__head h3 { margin: 0; font-size: 1.0625rem; font-weight: 700; color: var(--pm-text); }
.ovr-modal__close {
    display: grid; place-items: center; width: 34px; height: 34px;
    border: 0; border-radius: 8px; background: transparent; color: var(--pm-text-muted);
    transition: background-color 0.15s ease, color 0.15s ease;
}
.ovr-modal__close:hover { background: var(--pm-subtle); color: var(--pm-text); }
.ovr-modal__body { padding: 1.1rem 1.25rem 1.25rem; overflow-y: auto; overscroll-behavior: contain; }

.ovr-note {
    display: flex; gap: 0.6rem; margin: 0 0 1rem; padding: 0.7rem 0.85rem;
    font-size: 0.8125rem; line-height: 1.5; color: var(--pm-text-soft);
    background: var(--pm-accent-soft); border-radius: 10px;
}
.ovr-note i { color: var(--pm-accent); margin-top: 0.1rem; }

.ovr-section { margin: 0 0 1.1rem; padding: 0; border: 0; min-width: 0; }
.ovr-section > legend {
    float: left; width: 100%; margin: 0 0 0.55rem; padding: 0;
    font-size: 0.6875rem; font-weight: 700; letter-spacing: 0.07em; text-transform: uppercase;
    color: var(--pm-text-muted);
}
.ovr-section > legend + * { clear: both; }

.ovr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem 0.85rem; }
.ovr-row { display: flex; flex-direction: column; gap: 0.3rem; min-width: 0; }
.ovr-row--wide { grid-column: 1 / -1; }
.ovr-row label { font-size: 0.78rem; font-weight: 600; color: var(--pm-text-soft); }
.ovr-opt { font-weight: 400; color: var(--pm-text-muted); }
.ovr-hint { font-size: 0.74rem; color: var(--pm-text-muted); }
.ovr-hint.is-error { color: var(--pm-danger); font-weight: 600; }
.ovr-reason { resize: vertical; min-height: 64px; }
#ovrCheckModal .ovr-row { margin-bottom: 0.75rem; }

.ovr-svc + .ovr-svc { margin-top: 0.85rem; }
.ovr-svc[hidden] { display: none; }
.ovr-svc-title { display: flex; align-items: center; gap: 0.4rem; margin: 0 0 0.45rem; font-size: 0.8rem; font-weight: 700; color: var(--pm-text); }
.ovr-svc-title i { color: var(--pm-accent); }
.ovr-svc-grid {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 0.35rem;
    max-height: 190px; overflow-y: auto; overscroll-behavior: contain;
    padding: 0.2rem; scrollbar-width: thin; scrollbar-color: var(--pm-line-strong) transparent;
}
.ovr-check {
    display: flex; align-items: flex-start; gap: 0.5rem;
    padding: 0.45rem 0.6rem; border: 1px solid var(--pm-line); border-radius: 8px;
    font-size: 0.8rem; line-height: 1.3; color: var(--pm-text-soft); cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease;
}
.ovr-check input { margin-top: 0.12rem; accent-color: var(--pm-accent); flex: none; }
.ovr-check:has(input:checked) { border-color: var(--pm-accent); background: var(--pm-accent-soft); color: var(--pm-text); }
.ovr-check:has(input:focus-visible) { outline: 2px solid var(--pm-accent); outline-offset: 1px; }

.ovr-actions {
    position: sticky; bottom: -1.25rem;
    display: flex; justify-content: flex-end; gap: 0.5rem;
    margin: 0 -1.25rem -1.25rem; padding: 0.85rem 1.25rem;
    background: var(--pm-surface); border-top: 1px solid var(--pm-line);
}

.ovr-slots { display: flex; flex-wrap: wrap; gap: 0.4rem; }
.ovr-slot {
    padding: 0.3rem 0.6rem; border-radius: 999px;
    font-size: 0.75rem; font-weight: 600; border: 1px solid var(--pm-line);
}
.ovr-slot--free  { color: var(--pm-dk-fg-green, #067647); background: var(--pm-tint-green); border-color: transparent; }
.ovr-slot--full  { color: var(--pm-dk-fg-amber, #93370D); background: var(--pm-tint-amber); border-color: transparent; }
.ovr-slot--block { color: var(--pm-text-muted); background: var(--pm-subtle); text-decoration: line-through; }

@keyframes ovrFade { from { opacity: 0; } to { opacity: 1; } }
@keyframes ovrRise { from { opacity: 0; transform: translateY(8px) scale(0.98); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
    .ovr-modal, .ovr-modal__dialog { animation: none; }
}
@media (max-width: 575.98px) {
    .ovr-modal { padding: 0; place-items: end stretch; }
    .ovr-modal__dialog { max-width: none; max-height: 92vh; border-radius: 16px 16px 0 0; }
    .ovr-grid { grid-template-columns: 1fr; }
}
</style>

<script>
(function () {
    'use strict';

    var PER_PAGE = 15;

    var EXPORT_ROWS = <?= json_encode($exportRows ?: new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function byId(id) { return document.getElementById(id); }

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    var container = byId('dxRows');
    var cards = container ? Array.prototype.slice.call(container.querySelectorAll('.dx-card')) : [];
    var matches = cards.slice();
    var state = { status: 'all', term: '', month: '', slot: '', page: 1 };

    var searchInput = byId('searchAppointments');

    function applyFilters(keepPage) {
        matches = cards.filter(function (card) {
            return (state.status === 'all' || card.dataset.status === state.status) &&
                   (state.term === '' || (card.dataset.search || '').indexOf(state.term) !== -1) &&
                   inPeriod(card);
        });
        updateTabCounts();
        if (!keepPage) { state.page = 1; }
        render();
    }

    function inPeriod(card) {
        return (state.month === '' || card.dataset.month === state.month) &&
               (state.slot === ''  || card.dataset.slot === state.slot);
    }

    /* Tab counts follow the chosen month / slot; with neither, the server's counts. */
    var tabCounts = Array.prototype.slice.call(document.querySelectorAll('.dx-tab .dx-tab-count'));
    tabCounts.forEach(function (c) { c.dataset.all = c.textContent; });
    function updateTabCounts() {
        var narrowed = state.month !== '' || state.slot !== '';
        tabCounts.forEach(function (c) {
            if (!narrowed) { c.textContent = c.dataset.all; return; }
            var key = c.closest('.dx-tab').dataset.status || 'all';
            c.textContent = cards.filter(function (card) {
                return inPeriod(card) && (key === 'all' || card.dataset.status === key);
            }).length;
        });
    }

    function render() {
        var pages = Math.max(1, Math.ceil(matches.length / PER_PAGE));
        state.page = Math.min(Math.max(1, state.page), pages);

        var start = (state.page - 1) * PER_PAGE;
        var end   = Math.min(start + PER_PAGE, matches.length);

        cards.forEach(function (card) { card.classList.add('is-hidden'); });
        matches.slice(start, end).forEach(function (card) { card.classList.remove('is-hidden'); });

        var none = cards.length === 0;
        byId('dxEmpty').hidden     = !none;
        byId('dxNoMatch').hidden   = none || matches.length > 0;
        byId('dxTableWrap').hidden = none || matches.length === 0;
        byId('dxFoot').hidden      = none || matches.length === 0;

        byId('dxRange').innerHTML = matches.length
            ? 'Showing <strong>' + (start + 1) + '–' + end + '</strong> of <strong>' + matches.length + '</strong>'
            : '';

        renderPager(pages);
    }

    function renderPager(pages) {
        var pager = byId('dxPager');
        if (!pager) { return; }

        if (pages <= 1) { pager.innerHTML = ''; return; }

        var list = [];
        var i;

        if (pages <= 7) {
            for (i = 1; i <= pages; i++) { list.push(i); }
        } else {
            var from = Math.max(2, state.page - 1);
            var to   = Math.min(pages - 1, state.page + 1);
            if (state.page <= 3)         { from = 2; to = 4; }
            if (state.page >= pages - 2) { from = pages - 3; to = pages - 1; }

            list.push(1);
            if (from > 2) { list.push('gap'); }
            for (i = from; i <= to; i++) { list.push(i); }
            if (to < pages - 1) { list.push('gap'); }
            list.push(pages);
        }

        var html = '<button type="button" class="dx-page" data-page="' + (state.page - 1) + '"' +
                   (state.page === 1 ? ' disabled' : '') + ' aria-label="Previous page">' +
                   '<i class="bi bi-chevron-left" aria-hidden="true"></i></button>';

        list.forEach(function (item) {
            if (item === 'gap') {
                html += '<span class="dx-page-gap" aria-hidden="true">…</span>';
                return;
            }
            html += '<button type="button" class="dx-page" data-page="' + item + '"' +
                    (item === state.page ? ' aria-current="page"' : '') +
                    ' aria-label="Page ' + item + '">' + item + '</button>';
        });

        html += '<button type="button" class="dx-page" data-page="' + (state.page + 1) + '"' +
                (state.page === pages ? ' disabled' : '') + ' aria-label="Next page">' +
                '<i class="bi bi-chevron-right" aria-hidden="true"></i></button>';

        pager.innerHTML = html;
    }

    function setStatusTab(status) {
        document.querySelectorAll('.dx-tab').forEach(function (tab) {
            var on = tab.dataset.status === status;
            tab.classList.toggle('is-active', on);
            tab.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        state.status = status;
    }

    document.querySelectorAll('.dx-tab').forEach(function (tab) {
        tab.addEventListener('click', function () {
            setStatusTab(tab.dataset.status || 'all');
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            state.term = searchInput.value.toLowerCase().trim();
            applyFilters();
        });
    }

    byId('dxPager').addEventListener('click', function (e) {
        var btn = e.target.closest('.dx-page');
        if (!btn || btn.disabled) { return; }
        state.page = parseInt(btn.dataset.page, 10) || 1;
        render();
        byId('dxTableWrap').scrollIntoView({ block: 'nearest' });
    });

    [['monthAppointments', 'month'], ['slotAppointments', 'slot']].forEach(function (pair) {
        var sel = byId(pair[0]);
        if (!sel) { return; }
        sel.addEventListener('change', function () {
            state[pair[1]] = sel.value;
            applyFilters();
        });
    });

    byId('dxClearFilters').addEventListener('click', function () {
        if (searchInput) { searchInput.value = ''; }
        state.term = '';
        state.month = '';
        state.slot = '';
        if (byId('monthAppointments')) { byId('monthAppointments').value = ''; }
        if (byId('slotAppointments'))  { byId('slotAppointments').value = ''; }
        setStatusTab('all');
        applyFilters();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) { return; }
        var t = e.target;
        if (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) { return; }
        if (document.querySelector('.modal.show')) { return; }
        e.preventDefault();
        if (searchInput) { searchInput.focus(); }
    });


    /* =====================================================
       EXPORT CSV
       ===================================================== */

    var EXPORT_COLUMNS = [
        ['reference', 'Reference'], ['patient', 'Patient'], ['age', 'Age'], ['sex', 'Sex'],
        ['type', 'Type'], ['status', 'Status'], ['services', 'Services'],
        ['phone', 'Phone'], ['email', 'Email'], ['requested', 'Scheduled']
    ];

    function csvCell(value) {
        var v = value == null ? '' : String(value);
        if (/^[=@\t\r]/.test(v) || /^[+\-](?![\d\s()]+$)/.test(v)) { v = "'" + v; }
        return '"' + v.replace(/"/g, '""') + '"';
    }

    byId('dxExport').addEventListener('click', function () {
        var list = matches
            .map(function (card) { return EXPORT_ROWS[card.dataset.key]; })
            .filter(Boolean);

        if (!list.length) {
            showToast('There are no appointments in the current view to export.', true);
            return;
        }

        var lines = [EXPORT_COLUMNS.map(function (c) { return csvCell(c[1]); }).join(',')];
        list.forEach(function (item) {
            lines.push(EXPORT_COLUMNS.map(function (c) { return csvCell(item[c[0]]); }).join(','));
        });

        var blob = new Blob([String.fromCharCode(0xFEFF) + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'appointments-' + todayLocal() + '.csv';
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);

        showToast('Exported ' + list.length + ' appointment' + (list.length === 1 ? '' : 's'));
    });


    /* =====================================================
       TOAST
       ===================================================== */

    var toastTimer = null;

    function showToast(message, isError) {
        var el = byId('dxToast');
        if (!el) { return; }
        el.className = 'dx-toast' + (isError ? ' is-error' : '');
        el.innerHTML =
            '<i class="bi ' + (isError ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill') + '" aria-hidden="true"></i>' +
            '<span>' + esc(message) + '</span>';
        el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { el.hidden = true; }, 4000);
    }


    /* =====================================================
       OVERRIDE / CHECK-AVAILABILITY MODALS
       ===================================================== */

    function openModal(id) {
        var el = byId(id);
        if (el) el.hidden = false;
    }
    function closeModal(id) {
        var el = byId(id);
        if (el) el.hidden = true;
    }

    document.querySelectorAll('[data-close]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeModal(btn.getAttribute('data-close'));
        });
    });

    document.querySelectorAll('.ovr-modal').forEach(function (m) {
        m.addEventListener('click', function (e) {
            if (e.target === m) m.hidden = true;
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('.ovr-modal:not([hidden])').forEach(function (m) {
            m.hidden = true;
        });
    });

    /* ---------- slots loader shared by both modals ---------- */

    var SLOTS_URL = '<?= base_url('receptionist/appointment/slots') ?>';

    function fetchSlots(date, type) {
        var full = SLOTS_URL + '?date=' + encodeURIComponent(date) + '&type=' + encodeURIComponent(type);
        return fetch(full, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); });
    }

    /* ---------- Check availability modal ---------- */

    var cDate = byId('ovrCheckDate');
    var cType = byId('ovrCheckType');
    var cBox  = byId('ovrCheckSlots');

    function loadCheck() {
        if (!cDate.value) return;
        cBox.innerHTML = '<p class="dx-muted">Loading…</p>';

        fetchSlots(cDate.value, cType.value).then(function (data) {
            if (!data || !data.ok) {
                cBox.innerHTML = '<p class="dx-muted">Could not load slots.</p>';
                return;
            }
            if (!data.working) {
                cBox.innerHTML = '<p class="dx-muted">The clinic is closed on that date.</p>';
                return;
            }
            if (!data.slots || !data.slots.length) {
                cBox.innerHTML = '<p class="dx-muted">No slots configured.</p>';
                return;
            }
            cBox.innerHTML = data.slots.map(function (s) {
                var cls = s.blocked ? 'ovr-slot--block'
                        : (s.available ? 'ovr-slot--free' : 'ovr-slot--full');
                var suffix = s.blocked ? ' · blocked'
                           : (s.available ? '' : ' · full');
                return '<span class="ovr-slot ' + cls + '">' + s.label + suffix + '</span>';
            }).join('');
        }).catch(function () {
            cBox.innerHTML = '<p class="dx-muted">Could not load slots.</p>';
        });
    }

    if (byId('dxCheckAvail')) {
        byId('dxCheckAvail').addEventListener('click', function () {
            openModal('ovrCheckModal');
            var today = todayLocal();
            if (!cDate.value) cDate.value = today;
            loadCheck();
        });
    }
    if (cDate) cDate.addEventListener('change', loadCheck);
    if (cType) cType.addEventListener('change', loadCheck);

    /* ---------- Override booking modal ---------- */

    var oDate = byId('ovrDate');
    var oType = byId('ovrType');
    var oTime = byId('ovrTime');
    var oHint = byId('ovrTimeHint');
    var oForm = oDate ? oDate.form : null;

    /* Local date, not UTC: before 8 AM in Manila, toISOString() is still yesterday */
    function todayLocal() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function loadOverrideTimes() {
        if (!oDate.value) return;
        var keep = oTime.value || oTime.getAttribute('data-old') || '';
        oTime.innerHTML = '<option value="">Loading…</option>';
        oTime.disabled = true;

        fetchSlots(oDate.value, oType.value).then(function (data) {
            oTime.innerHTML = '';
            oTime.disabled = false;
            var head = document.createElement('option');
            head.value = '';
            head.textContent = 'Select time';
            oTime.appendChild(head);

            if (!data || !data.ok) {
                oHint.textContent = 'Could not load times. Try again.';
                return;
            }
            if (!data.working) {
                head.textContent = 'Clinic closed';
                oTime.disabled = true;
                oHint.textContent = 'The clinic is closed on that date. Pick another day.';
                return;
            }
            var now = new Date(), isToday = oDate.value === todayLocal();
            (data.slots || []).forEach(function (s) {
                var opt = document.createElement('option');
                opt.value = s.time;
                var tag = s.blocked ? ' · blocked' + (s.reason ? ' (' + s.reason + ')' : '') : (s.available ? ' · free' : ' · full');
                opt.textContent = s.label + tag;
                if (isToday) {
                    var p = s.time.split(':');
                    var at = new Date(); at.setHours(+p[0], +p[1], 0, 0);
                    if (at < now) opt.textContent += ' · passed';
                }
                oTime.appendChild(opt);
            });
            if (keep) oTime.value = keep;
            oTime.setAttribute('data-old', '');
            oHint.textContent = "Full and blocked times are listed too. That's what the override is for.";
        }).catch(function () {
            oTime.disabled = false;
            oHint.textContent = 'Could not load times. Try again.';
        });
    }

    /* Show only the test list(s) for the chosen department; hidden ones are unchecked so they aren't sent */
    function syncDepartments() {
        var t = oType.value;
        document.querySelectorAll('#ovrBookModal .ovr-svc').forEach(function (box) {
            var on = t === 'both' || box.getAttribute('data-dept') === t;
            box.hidden = !on;
            box.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
        });
        countServices();
    }
    function countServices() {
        var n = document.querySelectorAll('#ovrBookModal .ovr-svc:not([hidden]) input:checked').length;
        byId('ovrSvcCount').textContent = n === 0 ? 'No tests picked yet' : n + (n === 1 ? ' test' : ' tests') + ' picked';
    }

    function openOverride() {
        openModal('ovrBookModal');
        if (!oDate.value) oDate.value = todayLocal();
        oDate.min = todayLocal();
        syncDepartments();
        loadOverrideTimes();
        setTimeout(function () { (oDate.value ? byId('ovrName') : oDate).focus(); }, 30);
    }

    if (byId('dxOverrideOpen')) byId('dxOverrideOpen').addEventListener('click', openOverride);
    if (oDate) oDate.addEventListener('change', loadOverrideTimes);
    if (oType) oType.addEventListener('change', function () { syncDepartments(); loadOverrideTimes(); });
    document.querySelectorAll('#ovrBookModal .ovr-svc input').forEach(function (i) { i.addEventListener('change', countServices); });

    /* Catch "no tests" before the round-trip */
    if (oForm) oForm.addEventListener('submit', function (e) {
        var t = oType.value;
        var lab  = document.querySelectorAll('#ovrBookModal [data-dept="laboratory"] input:checked').length;
        var xray = document.querySelectorAll('#ovrBookModal [data-dept="xray"] input:checked').length;
        var msg = '';
        if (t === 'both' && (!lab || !xray)) msg = 'For "Both", pick at least one laboratory test and one X-ray exam.';
        else if (t === 'laboratory' && !lab) msg = 'Pick at least one laboratory test.';
        else if (t === 'xray' && !xray) msg = 'Pick at least one X-ray exam.';
        if (msg) {
            e.preventDefault();
            var c = byId('ovrSvcCount');
            c.textContent = msg; c.classList.add('is-error');
            c.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
    });

    /* The server sent the form back with an error: reopen it with what was typed */
    <?php if (session()->getFlashdata('reopen_override')): ?>
    openOverride();
    <?php endif; ?>


    /* =====================================================
       START
       ===================================================== */

    applyFilters();

})();
</script>

<?= $this->endSection() ?>