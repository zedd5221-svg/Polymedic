<?= $this->extend($layout) ?>

<?php $typeLabel = $type === 'lab' ? 'Lab' : 'X-ray'; ?>

<?= $this->section('pageTitle') ?><?= $typeLabel ?> Comparison<?= $this->endSection() ?>

<?= $this->section($section) ?>

<?= view('Compare/_styles') ?>

<?php
$fmt = static fn ($d) => $d ? date('M j, Y', strtotime($d)) : '—';
?>

<div class="cmp">

    <header class="cmp-head">
        <div>
            <h1 class="cmp-title"><?= $typeLabel ?> result comparison</h1>
            <p class="cmp-sub">
                Patients with more than one <?= $type === 'lab' ? 'laboratory result' : 'X-ray study' ?> on file.
                Open one to compare their latest result with earlier visits.
            </p>
        </div>
        <?= view('Compare/_type_tabs', ['type' => $type, 'types' => $types, 'prefix' => $prefix]) ?>
    </header>

    <section class="cmp-card">
        <?php
        $isXray  = $type === 'xray';
        $filters = ['all' => 'All'];
        if (!$isXray) {
            $filters['pending'] = 'Pending';
        }
        $filters['ready'] = 'Ready to compare';
        if ($isXray) {
            $filters['saved'] = 'Comparison saved';
        }
        $filters['released'] = 'Released';
        ?>
        <div class="cmp-filters" role="group" aria-label="Filter by status">
            <?php foreach ($filters as $k => $label): ?>
                <button type="button" class="cmp-filter cmp-filter--<?= $k ?><?= $k === 'all' ? ' is-active' : '' ?>"
                        data-status="<?= $k ?>" aria-pressed="<?= $k === 'all' ? 'true' : 'false' ?>">
                    <?php if ($k !== 'all'): ?><span class="cmp-dot cmp-dot--<?= $k ?>" aria-hidden="true"></span><?php endif; ?>
                    <?= $label ?>
                    <span class="cmp-filter-count"><?= (int) ($counts[$k] ?? 0) ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="cmp-toolbar">
            <label class="cmp-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="cmpSearch" placeholder="Search name or patient code" autocomplete="off"
                       aria-label="Search patients">
            </label>
            <span class="cmp-count" id="cmpCount"><?= count($patients) ?> patient<?= count($patients) === 1 ? '' : 's' ?></span>
        </div>

        <?php if ($patients === []): ?>
            <div class="cmp-empty">
                <i class="bi bi-layout-split" aria-hidden="true"></i>
                <p><strong>No patients to compare yet.</strong></p>
                <p>A patient appears here once they have two or more <?= $type === 'lab' ? 'lab results' : 'X-ray studies' ?> recorded.</p>
            </div>
        <?php else: ?>
            <div class="cmp-table-wrap">
                <table class="cmp-table" id="cmpPatients">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Status</th>
                            <th>Records</th>
                            <th>First visit</th>
                            <th>Latest visit</th>
                            <th class="cmp-c-action"><span class="visually-hidden">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patients as $p): ?>
                            <tr data-search="<?= esc(mb_strtolower($p['name'] . ' ' . $p['code']), 'attr') ?>"
                                data-status="<?= esc($p['status']['key'], 'attr') ?>">
                                <td data-label="Patient">
                                    <div class="cmp-patient">
                                        <strong><?= esc($p['name']) ?></strong>
                                        <span>
                                            <?php if ($p['code'] !== ''): ?><span class="cmp-mono"><?= esc($p['code']) ?></span> · <?php endif; ?>
                                            <?= $p['age'] !== null && $p['age'] !== '' ? (int) $p['age'] . ' y' : '' ?>
                                            <?= $p['gender'] ? ' · ' . esc($p['gender']) : '' ?>
                                        </span>
                                    </div>
                                </td>
                                <td data-label="Status">
                                    <span class="cmp-status cmp-status--<?= esc($p['status']['key'], 'attr') ?>">
                                        <span class="cmp-dot cmp-dot--<?= esc($p['status']['key'], 'attr') ?>" aria-hidden="true"></span>
                                        <?= esc($p['status']['label']) ?>
                                    </span>
                                    <?php if ($p['status']['note'] !== ''): ?>
                                        <span class="cmp-status-note"><?= esc($p['status']['note']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Records"><span class="cmp-pill"><?= (int) $p['records'] ?></span> <span class="cmp-muted cmp-small">visits</span></td>
                                <td data-label="First visit"><?= esc($fmt($p['first'])) ?></td>
                                <td data-label="Latest visit"><?= esc($fmt($p['latest'])) ?></td>
                                <td class="cmp-c-action">
                                    <a class="cmp-btn cmp-btn--primary" href="<?= base_url($prefix . '/compare/' . $type . '/' . (int) $p['latest_id']) ?>">
                                        Compare <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="cmp-empty cmp-empty--inline" id="cmpNoMatch" hidden>No patient matches that search and status.</p>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    var input = document.getElementById('cmpSearch');
    var table = document.getElementById('cmpPatients');
    if (!input || !table) return;
    var rows  = table.querySelectorAll('tbody tr');
    var count = document.getElementById('cmpCount');
    var none  = document.getElementById('cmpNoMatch');

    // The whole row opens the comparison, not just the button.
    rows.forEach(function (tr) {
        tr.addEventListener('click', function (e) {
            var link = tr.querySelector('.cmp-c-action a');
            if (link && !e.target.closest('a') && !window.getSelection().toString()) {
                window.location = link.href;
            }
        });
    });

    var filters = document.querySelectorAll('.cmp-filter');
    var status  = 'all';

    // Search and the status filter work together.
    function apply() {
        var q = input.value.trim().toLowerCase(), shown = 0;
        rows.forEach(function (tr) {
            var hit = (q === '' || tr.dataset.search.indexOf(q) !== -1)
                   && (status === 'all' || tr.dataset.status === status);
            tr.hidden = !hit;
            if (hit) shown++;
        });
        count.textContent = shown + ' patient' + (shown === 1 ? '' : 's');
        none.hidden = shown !== 0;
    }
    input.addEventListener('input', apply);
    filters.forEach(function (f) {
        f.addEventListener('click', function () {
            status = f.dataset.status;
            filters.forEach(function (o) {
                o.classList.toggle('is-active', o === f);
                o.setAttribute('aria-pressed', o === f ? 'true' : 'false');
            });
            apply();
        });
    });
})();
</script>

<?= $this->endSection() ?>
