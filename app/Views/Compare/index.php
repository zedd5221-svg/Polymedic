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
                            <th>Records</th>
                            <th>First visit</th>
                            <th>Latest visit</th>
                            <th class="cmp-c-action"><span class="visually-hidden">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patients as $p): ?>
                            <tr data-search="<?= esc(mb_strtolower($p['name'] . ' ' . $p['code']), 'attr') ?>">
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
                                <td data-label="Records"><span class="cmp-pill"><?= (int) $p['records'] ?></span></td>
                                <td data-label="First visit"><?= esc($fmt($p['first'])) ?></td>
                                <td data-label="Latest visit"><?= esc($fmt($p['latest'])) ?></td>
                                <td class="cmp-c-action">
                                    <a class="cmp-btn" href="<?= base_url($prefix . '/compare/' . $type . '/' . (int) $p['latest_id']) ?>">
                                        Compare <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="cmp-empty cmp-empty--inline" id="cmpNoMatch" hidden>No patient matches that search.</p>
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

    input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase(), shown = 0;
        rows.forEach(function (tr) {
            var hit = q === '' || tr.dataset.search.indexOf(q) !== -1;
            tr.hidden = !hit;
            if (hit) shown++;
        });
        count.textContent = shown + ' patient' + (shown === 1 ? '' : 's');
        none.hidden = shown !== 0;
    });
})();
</script>

<?= $this->endSection() ?>
