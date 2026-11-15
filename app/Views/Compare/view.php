<?= $this->extend($layout) ?>

<?php
$isLab     = $type === 'lab';
$typeLabel = $isLab ? 'Lab' : 'X-ray';

$fmt = static fn ($d, $f = 'M j, Y') => $d ? date($f, strtotime($d)) : '—';

$statusLabels = [
    'pending'     => 'Pending',
    'in_progress' => 'In progress',
    'draft'       => 'Draft',
    'completed'   => 'Completed',
    'released'    => 'Released',
];
$statusOf = static fn ($r) => $statusLabels[$r['status'] ?? ''] ?? ucfirst((string) ($r['status'] ?? ''));

$currentId = (int) $current['id'];
$code      = trim((string) ($current['patient_code'] ?? ''));
$code      = strtoupper($code) === 'N/A' ? '' : $code;

/* Numeric change between this visit and the newest earlier record shown. */
$numeric = static function ($v): ?float {
    $v = str_replace(',', '', trim((string) $v));
    return preg_match('/^-?\d+(\.\d+)?$/', $v) ? (float) $v : null;
};
$prevId = isset($columns[1]) ? (int) $columns[1]['id'] : null;

$flagLabels = ['high' => 'H', 'low' => 'L', 'critical' => 'Critical'];
?>

<?= $this->section('pageTitle') ?><?= $typeLabel ?> Comparison<?= $this->endSection() ?>

<?= $this->section($section) ?>

<?= view('Compare/_styles') ?>

<div class="cmp">

    <a class="cmp-back" href="<?= base_url($prefix . '/compare/' . $type) ?>">
        <i class="bi bi-chevron-left" aria-hidden="true"></i> <?= $typeLabel ?> comparison
    </a>

    <header class="cmp-head">
        <div>
            <h1 class="cmp-title"><?= esc($current['patient_name']) ?></h1>
            <p class="cmp-sub">
                <?php if ($code !== ''): ?><span class="cmp-mono"><?= esc($code) ?></span> · <?php endif; ?>
                <?= !empty($current['age']) ? (int) $current['age'] . ' y' : '' ?>
                <?= !empty($current['gender']) ? ' · ' . esc($current['gender']) : '' ?>
                · <?= count($history) ?> earlier <?= $isLab
                    ? (count($history) === 1 ? 'result' : 'results')
                    : (count($history) === 1 ? 'study' : 'studies') ?>
            </p>
        </div>
    </header>

    <!-- ===================== PICK EARLIER RECORDS ===================== -->
    <section class="cmp-card">
        <div class="cmp-card-head">
            <h2>Compare with earlier records</h2>
            <?php if ($history !== []): ?>
                <span class="cmp-hint">Pick up to <?= (int) $maxPast ?></span>
            <?php endif; ?>
        </div>

        <?php if ($history === []): ?>
            <p class="cmp-note">This patient has no earlier <?= $isLab ? 'lab results' : 'X-ray studies' ?> on file, so there is nothing to compare with yet.</p>
        <?php else: ?>
            <form method="get" action="<?= base_url($prefix . '/compare/' . $type . '/' . $currentId) ?>" id="cmpPicker">
                <input type="hidden" name="picked" value="1">
                <ul class="cmp-picks">
                    <?php foreach ($history as $h): $hid = (int) $h['id']; $on = in_array($hid, $chosen, true); ?>
                        <li>
                            <label class="cmp-pick<?= $on ? ' is-on' : '' ?>">
                                <input type="checkbox" name="with[]" value="<?= $hid ?>" <?= $on ? 'checked' : '' ?>>
                                <span class="cmp-pick-body">
                                    <strong><?= esc($fmt($h['request_date'])) ?></strong>
                                    <span class="cmp-pick-meta"><?= esc($h['services'] ?: 'No services listed') ?></span>
                                    <span class="cmp-pick-meta">
                                        <span class="cmp-mono"><?= esc($h['reference_number']) ?></span>
                                        · <?= esc($statusOf($h)) ?>
                                    </span>
                                </span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="cmp-picker-foot">
                    <span class="cmp-hint" id="cmpPickCount"></span>
                    <button type="submit" class="cmp-btn cmp-btn--primary" id="cmpUpdateBtn">Update comparison</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <?php if ($isLab): ?>

        <!-- ===================== LAB: SIDE-BY-SIDE TABLE ===================== -->
        <section class="cmp-card">
            <div class="cmp-card-head">
                <h2>Results</h2>
                <span class="cmp-hint">
                    <?= count($tests) ?> test<?= count($tests) === 1 ? '' : 's' ?> ·
                    <?= count($columns) ?> record<?= count($columns) === 1 ? '' : 's' ?>
                </span>
            </div>

            <?php if ($tests === []): ?>
                <p class="cmp-note">No results have been entered for the chosen records yet.</p>
            <?php else: ?>
                <div class="cmp-table-wrap">
                    <table class="cmp-table cmp-matrix">
                        <thead>
                            <tr>
                                <th class="cmp-c-test">Test</th>
                                <th>Reference</th>
                                <?php foreach ($columns as $i => $col): ?>
                                    <th class="<?= $i === 0 ? 'cmp-c-now' : '' ?>">
                                        <span class="cmp-col-label"><?= $i === 0 ? 'This visit' : 'Earlier' ?></span>
                                        <span class="cmp-col-date"><?= esc($fmt($col['request_date'])) ?></span>
                                        <?php if (($col['status'] ?? '') !== 'released'): ?>
                                            <span class="cmp-col-status"><?= esc($statusOf($col)) ?></span>
                                        <?php endif; ?>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tests as $t): ?>
                                <tr>
                                    <th scope="row" class="cmp-c-test"><?= esc($t['name']) ?></th>
                                    <td class="cmp-range">
                                        <?= $t['range'] !== '' ? esc($t['range']) : '—' ?>
                                        <?= $t['unit'] !== '' ? '<span class="cmp-unit">' . esc($t['unit']) . '</span>' : '' ?>
                                    </td>
                                    <?php foreach ($columns as $i => $col):
                                        $cell = $t['cells'][(int) $col['id']] ?? null;
                                        $flag = $cell ? (string) ($cell['flag'] ?? 'normal') : 'normal';
                                    ?>
                                        <td class="<?= $i === 0 ? 'cmp-c-now' : '' ?>">
                                            <?php if (!$cell): ?>
                                                <span class="cmp-muted">—</span>
                                            <?php else: ?>
                                                <span class="cmp-val cmp-val--<?= esc($flag, 'attr') ?>"><?= esc($cell['result']) ?></span>
                                                <?php if (isset($flagLabels[$flag])): ?>
                                                    <span class="cmp-flag cmp-flag--<?= esc($flag, 'attr') ?>"><?= $flagLabels[$flag] ?></span>
                                                <?php endif; ?>
                                                <?php
                                                if ($i === 0 && $prevId !== null) {
                                                    $prevCell = $t['cells'][$prevId] ?? null;
                                                    $a = $numeric($cell['result']);
                                                    $b = $prevCell ? $numeric($prevCell['result']) : null;
                                                    if ($a !== null && $b !== null) {
                                                        $d = round($a - $b, 2);
                                                        if ($d == 0) {
                                                            echo '<span class="cmp-delta">no change</span>';
                                                        } else {
                                                            echo '<span class="cmp-delta"><i class="bi bi-arrow-' . ($d > 0 ? 'up' : 'down') . '" aria-hidden="true"></i>'
                                                                . ($d > 0 ? '+' : '') . rtrim(rtrim(number_format($d, 2, '.', ''), '0'), '.')
                                                                . '<span class="visually-hidden"> since the earlier record</span></span>';
                                                        }
                                                    }
                                                }
                                                ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($prevId !== null): ?>
                    <p class="cmp-foot-note">Arrows show the change from the most recent earlier record you picked. H = above range, L = below range.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>

    <?php else: ?>

        <!-- ===================== X-RAY: STUDIES SIDE BY SIDE ===================== -->
        <section class="cmp-studies" style="--cols: <?= count($columns) ?>">
            <?php foreach ($columns as $i => $col):
                $impression = trim((string) ($col['interpretation'] ?? ''));
                $findings   = trim((string) ($col['findings'] ?? ''));
            ?>
                <article class="cmp-card cmp-study<?= $i === 0 ? ' is-now' : '' ?>">
                    <header class="cmp-study-head">
                        <span class="cmp-col-label"><?= $i === 0 ? 'This visit' : 'Earlier' ?></span>
                        <strong><?= esc($fmt($col['request_date'])) ?></strong>
                        <span class="cmp-pick-meta"><?= esc($col['services'] ?: 'Exam not listed') ?></span>
                        <span class="cmp-pick-meta">
                            <?= esc($statusOf($col)) ?>
                            <?php if (!empty($col['radiologist_name'])): ?> · <?= esc($col['radiologist_name']) ?><?php endif; ?>
                        </span>
                    </header>

                    <?php if ($col['images'] !== []): ?>
                        <div class="cmp-shots">
                            <?php foreach ($col['images'] as $n => $path): ?>
                                <a href="<?= base_url($path) ?>" target="_blank" rel="noopener" class="cmp-shot">
                                    <img src="<?= base_url($path) ?>" alt="X-ray image <?= $n + 1 ?>, <?= esc($fmt($col['request_date']), 'attr') ?>" loading="lazy">
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="cmp-shots cmp-shots--none"><span>No images</span></div>
                    <?php endif; ?>

                    <div class="cmp-report">
                        <?php if (trim((string) ($col['comparison'] ?? '')) !== ''): ?>
                            <h3>Comparison</h3>
                            <p class="cmp-report-meta"><?= esc($col['comparison']) ?></p>
                        <?php endif; ?>
                        <h3>Impression</h3>
                        <p><?= $impression !== '' ? nl2br(esc($impression)) : '<span class="cmp-muted">Not written yet.</span>' ?></p>
                        <?php if ($findings !== ''): ?>
                            <h3>Findings</h3>
                            <p><?= nl2br(esc($findings)) ?></p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>

        <?php if (!empty($canWrite)):
            $savedComparison = trim((string) ($current['comparison'] ?? ''));
        ?>
            <!-- ===================== RADIOLOGIST: WRITE THE REPORT ===================== -->
            <section class="cmp-card">
                <div class="cmp-card-head">
                    <h2>Write this visit's report</h2>
                    <span class="cmp-hint"><?= esc($fmt($current['request_date'])) ?> · <?= esc($current['services'] ?: 'X-ray') ?></span>
                </div>

                <form method="post" action="<?= base_url('radiologist/examination/save/' . $currentId) ?>" class="cmp-write" id="cmpWrite">
                    <?= csrf_field() ?>
                    <input type="hidden" name="back" value="compare">
                    <?php foreach ($chosen as $cid): ?>
                        <input type="hidden" name="with[]" value="<?= (int) $cid ?>">
                    <?php endforeach; ?>

                    <div class="cmp-field">
                        <?php if ($history === []): ?>
                            <label for="cmpComparison">Comparison</label>
                            <input type="text" id="cmpComparison" name="comparison" value="None available." readonly aria-readonly="true">
                            <p class="cmp-field-hint">This is the patient's first X-ray on file, so there is nothing to compare with.</p>
                        <?php else: ?>
                            <div class="cmp-field-head">
                                <label for="cmpComparison">Comparison</label>
                                <button type="button" class="cmp-link" id="cmpUsePicked"
                                        data-line="<?= esc($suggestedComparison, 'attr') ?>">
                                    Use picked studies
                                </button>
                            </div>
                            <input type="text" id="cmpComparison" name="comparison" maxlength="500"
                                   value="<?= esc($savedComparison !== '' ? $savedComparison : $suggestedComparison, 'attr') ?>"
                                   placeholder="e.g. Chest PA dated Feb 15, 2026">
                            <p class="cmp-field-hint">Which earlier study you compared with. Prints above the Impression.</p>
                        <?php endif; ?>
                    </div>

                    <div class="cmp-field">
                        <label for="cmpImpression">Impression</label>
                        <textarea id="cmpImpression" name="interpretation" rows="4"
                                  placeholder="e.g. Lumbar spondylosis, progressed since Feb 15, 2026, now with narrowing at L4-L5 and L5-S1."><?= esc((string) ($current['interpretation'] ?? '')) ?></textarea>
                        <p class="cmp-field-hint">Say how it changed: stable, improved, progressed, or new.</p>
                    </div>

                    <div class="cmp-picker-foot">
                        <a class="cmp-link" href="<?= base_url('radiologist/examination/view/' . $currentId) ?>">Open full exam page</a>
                        <button type="submit" class="cmp-btn"
                                formaction="<?= base_url('radiologist/examination/save-draft/' . $currentId) ?>">Save draft</button>
                        <button type="submit" class="cmp-btn cmp-btn--primary" id="cmpSaveReport">Save report</button>
                    </div>
                </form>
            </section>
        <?php elseif (session()->get('role') === 'radiologist' && ($current['status'] ?? '') !== 'released'): ?>
            <p class="cmp-note cmp-card">
                You can't write on this study here: it is not paid yet or it is assigned to another radiologist.
                See the <a href="<?= base_url('radiologist/examination/view/' . $currentId) ?>">exam page</a> for details.
            </p>
        <?php endif; ?>

    <?php endif; ?>
</div>

<script>
(function () {
    /* Report panel: fill the Comparison line, and Save report needs an Impression. */
    var use = document.getElementById('cmpUsePicked');
    var cmp = document.getElementById('cmpComparison');
    if (use && cmp) {
        use.addEventListener('click', function () { cmp.value = use.dataset.line; cmp.focus(); });
    }
    var imp  = document.getElementById('cmpImpression');
    var save = document.getElementById('cmpSaveReport');
    if (imp && save) {
        var sync = function () { save.disabled = imp.value.trim() === ''; };
        imp.addEventListener('input', sync);
        sync();
    }
})();

(function () {
    var form = document.getElementById('cmpPicker');
    if (!form) return;
    var max    = <?= (int) $maxPast ?>;
    var boxes  = form.querySelectorAll('input[name="with[]"]');
    var note   = document.getElementById('cmpPickCount');
    var update = document.getElementById('cmpUpdateBtn');

    /* Ticking a study reloads the comparison at once, unless the report
       panel holds unsaved text: then the Update button stays, so typing
       is never lost by accident. */
    var write = document.getElementById('cmpWrite');
    var dirty = false;
    if (write) {
        write.addEventListener('input', function () { dirty = true; update.hidden = false; });
    }
    update.hidden = true;
    boxes.forEach(function (b) {
        b.addEventListener('change', function () {
            if (!dirty) {
                note.textContent = 'Updating…';
                form.submit();
            }
        });
    });

    function sync() {
        var n = 0;
        boxes.forEach(function (b) { if (b.checked) n++; });
        boxes.forEach(function (b) {
            b.disabled = !b.checked && n >= max;
            b.closest('.cmp-pick').classList.toggle('is-on', b.checked);
        });
        note.textContent = n === 0 ? 'Only this visit will be shown' : n + ' of ' + max + ' picked';
    }
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    sync();
})();
</script>

<?= $this->endSection() ?>
