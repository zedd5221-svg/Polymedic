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

$flagLabels = ['high' => 'H', 'low' => 'L', 'critical' => 'Critical'];
$flagNames  = ['normal' => 'Normal', 'high' => 'High', 'low' => 'Low', 'critical' => 'Critical'];

/* "5 mo earlier", measured from this visit. */
$earlier = static function ($date) use ($current): string {
    $a = new DateTime(substr((string) $current['request_date'], 0, 10));
    $b = new DateTime(substr((string) $date, 0, 10));
    $d = $b->diff($a);
    if ($d->days === 0) {
        return 'Same day';
    }
    if ($d->days < 14) {
        return $d->days . ' day' . ($d->days === 1 ? '' : 's') . ' earlier';
    }
    if ($d->y === 0 && $d->m < 2) {
        return (int) floor($d->days / 7) . ' wk earlier';
    }
    if ($d->y === 0) {
        return $d->m . ' mo earlier';
    }
    return $d->y . ' yr' . ($d->m ? ' ' . $d->m . ' mo' : '') . ' earlier';
};

$pageUrl = base_url($prefix . '/compare/' . $type . '/' . (int) $current['id']);
$pickUrl = static function (array $ids) use ($pageUrl): string {
    $q = 'picked=1';
    foreach ($ids as $i) {
        $q .= '&with[]=' . (int) $i;
    }
    return $pageUrl . '?' . $q;
};

/* Where a record opens for this role: the radiologist's exam page, the
   med tech's request page, or the printable result for admin and the
   front desk, who have no exam page of their own (that one opens in a
   new tab, so the comparison stays put). */
$openUrl = static fn (array $row): string => match ($prefix) {
    'medtech'     => base_url('medtech/request/view/' . (int) $row['id']),
    'radiologist' => base_url('radiologist/examination/view/' . (int) $row['id']),
    default       => base_url($prefix . '/print-request/' . (int) $row['id'] . '/' . $type),
};
$openNewTab = !in_array($prefix, ['medtech', 'radiologist'], true);
$openAttrs  = $openNewTab ? ' target="_blank" rel="noopener"' : '';
$openLabel  = $openNewTab ? 'View result' : ($isLab ? 'Open request' : 'Open exam');

/* Lab: per-test status for the summary and the filter buttons. */
$summary = ['all' => 0, 'out' => 0, 'worse' => 0, 'better' => 0];
$rowInfo = [];
if ($isLab) {
    foreach ($tests as $k => $t) {
        $now   = $t['cells'][(int) $current['id']] ?? null;
        $out   = $now !== null && $now['flag'] !== 'normal';
        $trend = ($t['delta']['kind'] ?? '') === 'number' ? (string) $t['delta']['trend'] : '';
        $rowInfo[$k] = ['out' => $out, 'trend' => $trend];
        $summary['all']++;
        $summary['out']    += $out ? 1 : 0;
        $summary['worse']  += $trend === 'worse' ? 1 : 0;
        $summary['better'] += $trend === 'better' ? 1 : 0;
    }
}
$hasEarlier = count($columns) > 1;
?>

<?= $this->section('pageTitle') ?><?= $typeLabel ?> Comparison<?= $this->endSection() ?>

<?= $this->section($section) ?>

<?= view('Compare/_styles') ?>

<div class="cmp">

    <a class="cmp-back" href="<?= base_url($prefix . '/compare/' . $type) ?>">
        <i class="bi bi-chevron-left" aria-hidden="true"></i> <?= $typeLabel ?> comparison
    </a>

    <header class="cmp-head">
        <div class="cmp-who">
            <span class="cmp-avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr(trim((string) $current['patient_name']), 0, 1))) ?></span>
            <div>
                <h1 class="cmp-title"><?= esc($current['patient_name']) ?></h1>
                <p class="cmp-chips">
                    <?php if ($code !== ''): ?><span class="cmp-chip cmp-mono"><?= esc($code) ?></span><?php endif; ?>
                    <?php if (!empty($current['age'])): ?><span class="cmp-chip"><?= (int) $current['age'] ?> yrs</span><?php endif; ?>
                    <?php if (!empty($current['gender'])): ?><span class="cmp-chip"><?= esc($current['gender']) ?></span><?php endif; ?>
                    <span class="cmp-chip cmp-chip--accent">
                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                        This visit: <?= esc($fmt($current['request_date'])) ?>
                    </span>
                    <?php if ($history !== [] || $compareStatus['key'] !== 'ready'): ?>
                        <span class="cmp-status cmp-status--<?= esc($compareStatus['key'], 'attr') ?>"
                              title="<?= esc(trim($compareStatus['label'] . ' · ' . $statusOf($current) . ($compareStatus['note'] !== '' ? ' · ' . $compareStatus['note'] : ''), ' ·'), 'attr') ?>">
                            <span class="cmp-dot cmp-dot--<?= esc($compareStatus['key'], 'attr') ?>" aria-hidden="true"></span>
                            <?= esc($compareStatus['label']) ?>
                        </span>
                    <?php endif; ?>
                    <?php if (($current['status'] ?? '') !== 'released'): ?>
                        <span class="cmp-chip cmp-chip--warn"><?= esc($statusOf($current)) ?></span>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <a class="cmp-btn" href="<?= $openUrl($current) ?>"<?= $openAttrs ?>>
            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> <?= $openLabel ?>
        </a>
    </header>

    <!-- ===================== PICK EARLIER RECORDS ===================== -->
    <section class="cmp-card">
        <div class="cmp-card-head">
            <div>
                <h2>Compare with</h2>
                <p class="cmp-card-sub">
                    <?php if ($history === []): ?>
                        No earlier <?= $isLab ? 'lab results' : 'X-ray studies' ?> on file.
                    <?php else: ?>
                        <?= count($history) ?> earlier <?= $isLab ? (count($history) === 1 ? 'result' : 'results') : (count($history) === 1 ? 'study' : 'studies') ?>
                        on file. Tap a date to add or remove it (up to <?= (int) $maxPast ?>).
                    <?php endif; ?>
                </p>
            </div>
            <?php if (count($history) > 1): ?>
                <div class="cmp-quick">
                    <a class="cmp-link" href="<?= esc($pickUrl(array_slice(array_column($history, 'id'), 0, 1)), 'attr') ?>">Last one</a>
                    <a class="cmp-link" href="<?= esc($pickUrl(array_slice(array_column($history, 'id'), 0, (int) $maxPast)), 'attr') ?>">
                        <?= count($history) > $maxPast ? 'Latest ' . (int) $maxPast : 'All' ?>
                    </a>
                    <a class="cmp-link" href="<?= esc($pickUrl([]), 'attr') ?>">None</a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($history === []): ?>
            <div class="cmp-empty cmp-empty--inline">
                <i class="bi bi-hourglass" aria-hidden="true"></i>
                <p><strong>Nothing to compare yet.</strong></p>
                <p>This is the patient's first <?= $isLab ? 'lab result' : 'X-ray study' ?> on file. Earlier ones will appear here on their next visit.</p>
            </div>
        <?php else: ?>
            <form method="get" action="<?= $pageUrl ?>" id="cmpPicker">
                <input type="hidden" name="picked" value="1">
                <ul class="cmp-picks">
                    <?php foreach ($history as $h): $hid = (int) $h['id']; $on = in_array($hid, $chosen, true); ?>
                        <li>
                            <label class="cmp-pick<?= $on ? ' is-on' : '' ?>" title="<?= esc(($h['services'] ?: 'No services listed') . ' · ' . $h['reference_number'], 'attr') ?>">
                                <input type="checkbox" name="with[]" value="<?= $hid ?>" <?= $on ? 'checked' : '' ?>>
                                <i class="bi <?= $on ? 'bi-check-circle-fill' : 'bi-plus-circle' ?> cmp-pick-icon" aria-hidden="true"></i>
                                <span class="cmp-pick-body">
                                    <strong><?= esc($fmt($h['request_date'])) ?></strong>
                                    <span class="cmp-pick-meta">
                                        <?= esc($earlier($h['request_date'])) ?>
                                        <?php if (($h['status'] ?? '') !== 'released'): ?> · <span class="cmp-warn-text"><?= esc($statusOf($h)) ?></span><?php endif; ?>
                                    </span>
                                    <span class="cmp-pick-meta cmp-pick-services"><?= esc($h['services'] ?: 'No services listed') ?></span>
                                </span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="cmp-picker-foot">
                    <span class="cmp-hint" id="cmpPickCount" aria-live="polite"></span>
                    <button type="submit" class="cmp-btn cmp-btn--primary" id="cmpUpdateBtn">Update comparison</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <?php if ($isLab): ?>

        <!-- ===================== LAB: SIDE-BY-SIDE TABLE ===================== -->
        <section class="cmp-card">
            <div class="cmp-card-head">
                <div>
                    <h2>Results</h2>
                    <p class="cmp-card-sub">
                        <?= $summary['all'] ?> test<?= $summary['all'] === 1 ? '' : 's' ?>
                        <?= $hasEarlier ? '· this visit beside ' . (count($columns) - 1) . ' earlier record' . (count($columns) === 2 ? '' : 's') : '· pick an earlier date above to see changes' ?>
                    </p>
                </div>
            </div>

            <?php if ($tests === []): ?>
                <div class="cmp-empty cmp-empty--inline">
                    <i class="bi bi-clipboard2-pulse" aria-hidden="true"></i>
                    <p><strong>No results entered yet.</strong></p>
                    <p>Values will show here once the med tech saves them.</p>
                </div>
            <?php else: ?>
                <!-- At-a-glance summary; each tile also filters the table. -->
                <div class="cmp-summary" role="group" aria-label="Show tests">
                    <button type="button" class="cmp-tile is-active" data-filter="all" aria-pressed="true">
                        <span class="cmp-tile-num"><?= $summary['all'] ?></span>
                        <span class="cmp-tile-label">All tests</span>
                    </button>
                    <button type="button" class="cmp-tile cmp-tile--out" data-filter="out" aria-pressed="false" <?= $summary['out'] ? '' : 'disabled' ?>>
                        <span class="cmp-tile-num"><?= $summary['out'] ?></span>
                        <span class="cmp-tile-label">Out of range now</span>
                    </button>
                    <?php if ($hasEarlier): ?>
                        <button type="button" class="cmp-tile cmp-tile--worse" data-filter="worse" aria-pressed="false" <?= $summary['worse'] ? '' : 'disabled' ?>>
                            <span class="cmp-tile-num"><?= $summary['worse'] ?></span>
                            <span class="cmp-tile-label">Getting worse</span>
                        </button>
                        <button type="button" class="cmp-tile cmp-tile--better" data-filter="better" aria-pressed="false" <?= $summary['better'] ? '' : 'disabled' ?>>
                            <span class="cmp-tile-num"><?= $summary['better'] ?></span>
                            <span class="cmp-tile-label">Improving</span>
                        </button>
                    <?php endif; ?>
                </div>

                <div class="cmp-table-wrap">
                    <table class="cmp-table cmp-matrix" id="cmpMatrix">
                        <thead>
                            <tr>
                                <th class="cmp-c-test">Test <span class="cmp-th-sub">normal range</span></th>
                                <th class="cmp-c-now">
                                    <span class="cmp-col-label">This visit</span>
                                    <a class="cmp-col-date" href="<?= $openUrl($current) ?>"<?= $openAttrs ?> title="<?= esc($openLabel, 'attr') ?>"><?= esc($fmt($current['request_date'])) ?></a>
                                </th>
                                <?php if ($hasEarlier): ?>
                                    <th class="cmp-c-change">Change</th>
                                <?php endif; ?>
                                <?php foreach (array_slice($columns, 1) as $col): ?>
                                    <th>
                                        <span class="cmp-col-label"><?= esc($earlier($col['request_date'])) ?></span>
                                        <a class="cmp-col-date" href="<?= $openUrl($col) ?>"<?= $openAttrs ?> title="<?= esc($openLabel, 'attr') ?>"><?= esc($fmt($col['request_date'])) ?></a>
                                        <?php if (($col['status'] ?? '') !== 'released'): ?>
                                            <span class="cmp-col-status"><?= esc($statusOf($col)) ?></span>
                                        <?php endif; ?>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tests as $k => $t): $info = $rowInfo[$k]; $dl = $t['delta']; ?>
                                <tr data-out="<?= $info['out'] ? '1' : '0' ?>" data-trend="<?= esc($info['trend'], 'attr') ?>">
                                    <th scope="row" class="cmp-c-test">
                                        <?= esc($t['name']) ?>
                                        <span class="cmp-range">
                                            <?= $t['range'] !== '' ? esc($t['range']) : 'no range' ?><?= $t['unit'] !== '' ? ' ' . esc($t['unit']) : '' ?>
                                        </span>
                                    </th>

                                    <?php foreach ($columns as $i => $col):
                                        $cell = $t['cells'][(int) $col['id']] ?? null;
                                        $flag = $cell ? (string) $cell['flag'] : 'normal';
                                    ?>
                                        <td class="<?= $i === 0 ? 'cmp-c-now' : '' ?>">
                                            <?php if (!$cell): ?>
                                                <span class="cmp-muted" title="Not tested on this date">—</span>
                                            <?php else: ?>
                                                <span class="cmp-val cmp-val--<?= esc($flag, 'attr') ?>"><?= esc($cell['result']) ?></span>
                                                <?php if (isset($flagLabels[$flag])): ?>
                                                    <span class="cmp-flag cmp-flag--<?= esc($flag, 'attr') ?>" title="<?= esc($flagNames[$flag], 'attr') ?>"><?= $flagLabels[$flag] ?></span>
                                                <?php endif; ?>
                                                <?php if ($cell['own_unit'] !== null): ?>
                                                    <span class="cmp-own">in <?= esc($cell['own_unit'] !== '' ? $cell['own_unit'] : 'no unit') ?></span>
                                                <?php endif; ?>
                                                <?php if ($cell['own_range'] !== null): ?>
                                                    <span class="cmp-own">range <?= esc($cell['own_range'] !== '' ? $cell['own_range'] : 'not given') ?></span>
                                                <?php endif; ?>
                                                <?php if ($cell['reported_flag'] !== null): ?>
                                                    <span class="cmp-own cmp-own--warn"
                                                          title="The printed result says <?= esc($flagNames[$cell['reported_flag']], 'attr') ?>; by the reference range it is <?= esc($flagNames[$flag], 'attr') ?>.">
                                                        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                                                        Report says <?= esc($flagNames[$cell['reported_flag']]) ?>
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>

                                        <?php if ($i === 0 && $hasEarlier): ?>
                                            <td class="cmp-c-change">
                                                <?php if ($dl === null): ?>
                                                    <span class="cmp-muted" title="No earlier value to compare with">—</span>
                                                <?php else: $since = 'since ' . $fmt($dl['from']); ?>
                                                    <?php if ($dl['kind'] === 'number' && $dl['trend'] === 'same'): ?>
                                                        <span class="cmp-chg cmp-chg--same" title="No change <?= esc($since, 'attr') ?>">
                                                            <i class="bi bi-dash" aria-hidden="true"></i> No change
                                                        </span>
                                                    <?php elseif ($dl['kind'] === 'number'): ?>
                                                        <span class="cmp-chg<?= $dl['trend'] ? ' cmp-chg--' . esc($dl['trend'], 'attr') : '' ?>" title="Change <?= esc($since, 'attr') ?>">
                                                            <i class="bi bi-arrow-<?= $dl['diff'] > 0 ? 'up' : 'down' ?>-short" aria-hidden="true"></i><?= esc($dl['text']) ?>
                                                            <?php if ($dl['pct'] !== null): ?><span class="cmp-chg-pct"><?= ($dl['pct'] > 0 ? '+' : '') . (int) $dl['pct'] ?>%</span><?php endif; ?>
                                                        </span>
                                                        <?php if ($dl['trend'] === 'better'): ?>
                                                            <span class="cmp-chg-word cmp-chg-word--better">Improving</span>
                                                        <?php elseif ($dl['trend'] === 'worse'): ?>
                                                            <span class="cmp-chg-word cmp-chg-word--worse">Getting worse</span>
                                                        <?php endif; ?>
                                                        <span class="visually-hidden"> <?= esc($since) ?></span>
                                                    <?php elseif ($dl['kind'] === 'text_changed'): ?>
                                                        <span class="cmp-chg" title="<?= esc($since, 'attr') ?>">was <?= esc($dl['was']) ?></span>
                                                    <?php elseif ($dl['kind'] === 'text_same'): ?>
                                                        <span class="cmp-chg cmp-chg--same" title="<?= esc($since, 'attr') ?>"><i class="bi bi-dash" aria-hidden="true"></i> No change</span>
                                                    <?php elseif ($dl['kind'] === 'unit_mismatch'): ?>
                                                        <span class="cmp-muted cmp-small" title="Earlier record used <?= esc($dl['was_unit'] ?: 'no unit', 'attr') ?>">Different unit</span>
                                                    <?php else: ?>
                                                        <span class="cmp-muted" title="One of the values is a limit like &lt;5, so it can't be subtracted">—</span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="cmp-empty cmp-empty--inline" id="cmpNoRows" hidden>No tests in this group.</p>
                </div>

                <div class="cmp-legend">
                    <span><span class="cmp-flag cmp-flag--high">H</span> above normal range</span>
                    <span><span class="cmp-flag cmp-flag--low">L</span> below normal range</span>
                    <?php if ($hasEarlier): ?>
                        <span><span class="cmp-chg cmp-chg--better">▲▼</span> moving toward normal</span>
                        <span><span class="cmp-chg cmp-chg--worse">▲▼</span> moving away from normal</span>
                        <span class="cmp-legend-note">Change is measured from the newest picked date that has the test. Hover a value for details.</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php else: ?>

        <?php
        $now    = $columns[0];
        $priors = array_slice($columns, 1);
        $nowImp = trim((string) ($now['interpretation'] ?? ''));

        /* What the impression says happened, read from its wording.
           Negated phrases ("no new lesion", "without progression") are
           dropped first so they don't count. */
        $verdictOf = static function (string $text): ?array {
            $t = mb_strtolower($text);
            $t = preg_replace('/\b(no|without|not|negative for)\b(\s+[a-z-]+){0,3}/', ' ', $t);
            // "Increased" / "decreased" are left out: whether that is
            // better or worse depends on what is measured.
            if (preg_match('/progress|worse|enlarg|deteriorat|\bnew\b|interval development|more prominent/', $t)) {
                return ['worse', 'Progressed', 'bi-arrow-up-right'];
            }
            if (preg_match('/improv|resolv|regress|clear(ed|ing)|less prominent|healing|healed/', $t)) {
                return ['better', 'Improved', 'bi-arrow-down-right'];
            }
            if (preg_match('/stable|unchanged|no (significant )?(interval )?change|similar|same as/', mb_strtolower($text))) {
                return ['same', 'Stable', 'bi-arrow-right'];
            }
            return null;
        };
        $verdict = $nowImp !== '' && $priors !== [] ? $verdictOf($nowImp) : null;

        $shotCaption = static fn (array $col, int $n, bool $isNow) =>
            ($isNow ? 'This visit' : $earlier($col['request_date'])) . ' · ' . $fmt($col['request_date'])
            . ' · ' . ($col['services'] ?: 'X-ray') . ' · image ' . ($n + 1) . ' of ' . count($col['images']);
        ?>

        <!-- ===================== X-RAY: SIDE-BY-SIDE COMPARISON ===================== -->
        <section class="cmp-card cmp-hero">
            <!-- Verdict banner: the answer to "what changed?" -->
            <div class="cmp-verdict cmp-verdict--<?= esc($verdict[0] ?? ($priors === [] ? 'none' : 'open'), 'attr') ?>">
                <?php if ($priors === []): ?>
                    <i class="bi bi-layout-split" aria-hidden="true"></i>
                    <div>
                        <strong><?= $history === [] ? 'No earlier study to compare with' : 'Pick an earlier study above' ?></strong>
                        <span><?= $history === [] ? 'This is the patient\'s first X-ray on file.' : 'It will appear here beside this visit.' ?></span>
                    </div>
                <?php elseif ($nowImp === ''): ?>
                    <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                    <div>
                        <strong>Not reported yet</strong>
                        <span>Compare the images below; the change will show here once the impression is written.</span>
                    </div>
                <?php elseif ($verdict): ?>
                    <i class="bi <?= $verdict[2] ?>" aria-hidden="true"></i>
                    <div>
                        <strong><?= esc($verdict[1]) ?> since <?= esc($fmt($priors[0]['request_date'])) ?></strong>
                        <span><?= esc(mb_strimwidth($nowImp, 0, 180, '…')) ?></span>
                    </div>
                <?php else: ?>
                    <i class="bi bi-chat-square-text" aria-hidden="true"></i>
                    <div>
                        <strong>Radiologist's impression</strong>
                        <span><?= esc(mb_strimwidth($nowImp, 0, 180, '…')) ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($verdict): ?>
                    <span class="cmp-verdict-note" title="Read from the wording of the impression">from the impression</span>
                <?php endif; ?>
            </div>

            <div class="cmp-sbs<?= $priors === [] ? ' is-single' : '' ?>">
                <!-- Left: this visit -->
                <div class="cmp-pane is-now">
                    <div class="cmp-pane-head">
                        <span class="cmp-pane-tag">This visit</span>
                        <strong><?= esc($fmt($now['request_date'])) ?></strong>
                        <span class="cmp-pane-meta"><?= esc($now['services'] ?: 'X-ray') ?></span>
                        <a class="cmp-open" href="<?= $openUrl($now) ?>"<?= $openAttrs ?>><?= $openLabel ?> <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <?= view('Compare/_pane', ['col' => $now, 'impression' => $nowImp, 'fmt' => $fmt]) ?>
                </div>

                <?php if ($priors !== []): ?>
                    <!-- Right: one earlier study at a time -->
                    <div class="cmp-pane">
                        <div class="cmp-pane-head">
                            <span class="cmp-pane-tag cmp-pane-tag--then">Earlier</span>
                            <?php if (count($priors) > 1): ?>
                                <div class="cmp-prior-tabs" role="tablist" aria-label="Earlier study">
                                    <?php foreach ($priors as $p => $pr): ?>
                                        <button type="button" role="tab" class="cmp-prior-tab<?= $p === 0 ? ' is-active' : '' ?>"
                                                data-prior="<?= $p ?>" aria-selected="<?= $p === 0 ? 'true' : 'false' ?>">
                                            <?= esc($fmt($pr['request_date'], 'M j, Y')) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <strong><?= esc($fmt($priors[0]['request_date'])) ?></strong>
                            <?php endif; ?>
                        </div>
                        <?php foreach ($priors as $p => $pr): ?>
                            <div class="cmp-prior" data-prior-pane="<?= $p ?>" <?= $p === 0 ? '' : 'hidden' ?>>
                                <span class="cmp-pane-meta cmp-pane-meta--row">
                                    <?= esc($earlier($pr['request_date'])) ?> · <?= esc($pr['services'] ?: 'X-ray') ?>
                                    <?php if (!empty($pr['radiologist_name'])): ?> · <?= esc($pr['radiologist_name']) ?><?php endif; ?>
                                    <a class="cmp-open" href="<?= $openUrl($pr) ?>"<?= $openAttrs ?>><?= $openLabel ?> <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                                </span>
                                <?= view('Compare/_pane', ['col' => $pr, 'impression' => trim((string) ($pr['interpretation'] ?? '')), 'fmt' => $fmt]) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- ===================== X-RAY: TIMELINE OF ALL PICKED STUDIES ===================== -->
        <?php if (count($priors) > 1): ?>
        <h2 class="cmp-section-title">All picked studies <span class="cmp-hint">newest first</span></h2>
        <?php endif; ?>
        <section class="cmp-studies<?= count($priors) > 1 ? '' : ' cmp-studies--hidden' ?>" style="--cols: <?= count($columns) ?>">
            <?php foreach ($columns as $i => $col):
                $impression = trim((string) ($col['interpretation'] ?? ''));
                $findings   = trim((string) ($col['findings'] ?? ''));
            ?>
                <article class="cmp-card cmp-study is-link<?= $i === 0 ? ' is-now' : '' ?>"
                         data-open="<?= $openUrl($col) ?>" data-new-tab="<?= $openNewTab ? '1' : '0' ?>"
                         title="<?= esc($openLabel . ' for ' . $fmt($col['request_date']), 'attr') ?>">
                    <header class="cmp-study-head">
                        <span class="cmp-col-label"><?= $i === 0 ? 'This visit' : esc($earlier($col['request_date'])) ?></span>
                        <strong><a class="cmp-study-link" href="<?= $openUrl($col) ?>"<?= $openAttrs ?>><?= esc($fmt($col['request_date'])) ?></a></strong>
                        <span class="cmp-pick-meta"><?= esc($col['services'] ?: 'Exam not listed') ?></span>
                        <span class="cmp-pick-meta">
                            <?= esc($statusOf($col)) ?>
                            <?php if (!empty($col['radiologist_name'])): ?> · <?= esc($col['radiologist_name']) ?><?php endif; ?>
                        </span>
                    </header>

                    <?php if ($col['images'] !== []): ?>
                        <div class="cmp-shots">
                            <?php foreach ($col['images'] as $n => $path): ?>
                                <a href="<?= base_url($path) ?>" target="_blank" rel="noopener" class="cmp-shot"
                                   data-caption="<?= esc(($i === 0 ? 'This visit' : $earlier($col['request_date'])) . ' · ' . $fmt($col['request_date']) . ' · ' . ($col['services'] ?: 'X-ray') . ' · image ' . ($n + 1) . ' of ' . count($col['images']), 'attr') ?>">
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

<?php if (!$isLab): ?>
    <!-- Image viewer: images open here instead of a new tab. -->
    <dialog class="cmp-viewer" id="cmpViewer" aria-label="X-ray image">
        <div class="cmp-viewer-bar">
            <span class="cmp-viewer-cap" id="cmpViewerCap"></span>
            <a class="cmp-viewer-btn" id="cmpViewerOpen" href="#" target="_blank" rel="noopener" title="Open full size in a new tab">
                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="visually-hidden">Open full size</span>
            </a>
            <button type="button" class="cmp-viewer-btn" id="cmpViewerClose" title="Close (Esc)">
                <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Close</span>
            </button>
        </div>
        <div class="cmp-viewer-stage">
            <button type="button" class="cmp-viewer-nav" id="cmpViewerPrev" title="Previous (←)"><i class="bi bi-chevron-left" aria-hidden="true"></i><span class="visually-hidden">Previous image</span></button>
            <img id="cmpViewerImg" alt="">
            <button type="button" class="cmp-viewer-nav" id="cmpViewerNext" title="Next (→)"><i class="bi bi-chevron-right" aria-hidden="true"></i><span class="visually-hidden">Next image</span></button>
        </div>
    </dialog>
<?php endif; ?>

<script>
(function () {
    /* Lab: summary tiles filter the table. */
    var table = document.getElementById('cmpMatrix');
    if (!table) return;
    var tiles = document.querySelectorAll('.cmp-tile');
    var rows  = table.querySelectorAll('tbody tr');
    var none  = document.getElementById('cmpNoRows');

    tiles.forEach(function (tile) {
        tile.addEventListener('click', function () {
            var f = tile.dataset.filter;
            // Clicking the active tile again shows everything.
            if (tile.classList.contains('is-active') && f !== 'all') f = 'all';
            var shown = 0;
            rows.forEach(function (tr) {
                var hit = f === 'all'
                    || (f === 'out' && tr.dataset.out === '1')
                    || ((f === 'worse' || f === 'better') && tr.dataset.trend === f);
                tr.hidden = !hit;
                if (hit) shown++;
            });
            tiles.forEach(function (t) {
                var on = t.dataset.filter === f;
                t.classList.toggle('is-active', on);
                t.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            none.hidden = shown !== 0;
        });
    });
})();

(function () {
    /* A study card opens that exam. Images inside keep opening the viewer,
       and selecting text doesn't count as a click. */
    document.querySelectorAll('.cmp-study.is-link').forEach(function (card) {
        card.addEventListener('click', function (e) {
            if (e.target.closest('a, button') || window.getSelection().toString()) return;
            if (card.dataset.newTab === '1' || e.ctrlKey || e.metaKey) {
                window.open(card.dataset.open, '_blank', 'noopener');
            } else {
                window.location = card.dataset.open;
            }
        });
    });
})();

(function () {
    /* X-ray side by side: earlier-study tabs, and thumbnails that swap the big image. */
    var tabs = document.querySelectorAll('.cmp-prior-tab');
    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            tabs.forEach(function (t) {
                var on = t === tab;
                t.classList.toggle('is-active', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            document.querySelectorAll('[data-prior-pane]').forEach(function (p) {
                p.hidden = p.dataset.priorPane !== tab.dataset.prior;
            });
        });
    });
    document.querySelectorAll('.cmp-thumb').forEach(function (th) {
        th.addEventListener('click', function () {
            var wrap = th.closest('.cmp-big-wrap');
            var big  = wrap.querySelector('.cmp-big');
            big.querySelector('img').src = th.dataset.src;
            big.dataset.href = th.dataset.src;
            wrap.querySelectorAll('.cmp-thumb').forEach(function (t) { t.classList.toggle('is-active', t === th); });
        });
    });
})();

(function () {
    /* X-ray: image viewer with previous / next across all studies on the page. */
    var dlg = document.getElementById('cmpViewer');
    if (!dlg || typeof dlg.showModal !== 'function') return;
    var shots = Array.prototype.slice.call(document.querySelectorAll('.cmp-shot'));
    var img = document.getElementById('cmpViewerImg');
    var cap = document.getElementById('cmpViewerCap');
    var open = document.getElementById('cmpViewerOpen');
    var at = 0;

    function show(i) {
        at = (i + shots.length) % shots.length;
        img.src = shots[at].href;
        img.alt = shots[at].dataset.caption || '';
        cap.textContent = shots[at].dataset.caption || '';
        open.href = shots[at].href;
        document.getElementById('cmpViewerPrev').hidden = shots.length < 2;
        document.getElementById('cmpViewerNext').hidden = shots.length < 2;
    }
    shots.forEach(function (a, i) {
        a.addEventListener('click', function (e) { e.preventDefault(); show(i); dlg.showModal(); });
    });
    // The big side-by-side image opens the same viewer at that image.
    document.querySelectorAll('.cmp-big').forEach(function (big) {
        big.addEventListener('click', function () {
            for (var i = 0; i < shots.length; i++) {
                if (shots[i].href === big.dataset.href) { show(i); dlg.showModal(); return; }
            }
        });
    });
    document.getElementById('cmpViewerPrev').addEventListener('click', function () { show(at - 1); });
    document.getElementById('cmpViewerNext').addEventListener('click', function () { show(at + 1); });
    document.getElementById('cmpViewerClose').addEventListener('click', function () { dlg.close(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') show(at - 1);
        if (e.key === 'ArrowRight') show(at + 1);
    });
})();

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

    function sync() {
        var n = 0;
        boxes.forEach(function (b) { if (b.checked) n++; });
        boxes.forEach(function (b) {
            var pick = b.closest('.cmp-pick');
            b.disabled = !b.checked && n >= max;
            pick.classList.toggle('is-on', b.checked);
            pick.classList.toggle('is-full', b.disabled);
            var icon = pick.querySelector('.cmp-pick-icon');
            icon.className = 'bi ' + (b.checked ? 'bi-check-circle-fill' : 'bi-plus-circle') + ' cmp-pick-icon';
        });
        note.textContent = n === 0
            ? 'Only this visit is shown'
            : n + ' of ' + max + ' picked' + (n >= max ? ' (untick one to add another)' : '');
    }
    boxes.forEach(function (b) {
        b.addEventListener('change', function () {
            sync();
            if (!dirty) {
                note.textContent = 'Updating…';
                form.classList.add('is-loading');
                form.submit();
            }
        });
    });
    sync();

    /* The quick links (Last one / All / None) leave the page too. */
    document.querySelectorAll('.cmp-quick a').forEach(function (a) {
        a.addEventListener('click', function (e) {
            if (dirty && !confirm('You have unsaved text in the report. Leave it and change the comparison?')) {
                e.preventDefault();
            }
        });
    });
})();
</script>

<?= $this->endSection() ?>
