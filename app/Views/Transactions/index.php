<?= $this->extend($layout) ?>
<?= $this->section('pageTitle') ?>Transactions<?= $this->endSection() ?>
<?= $this->section($section) ?>

<?php
/**
 * @var array  $rows @var array $filters @var array $summary @var array $counts
 * @var array  $dayTotals @var array $staffList @var int $pendingRefunds
 * @var int    $total @var int $page @var int $totalPages @var int $perPage
 * @var string $prefix @var bool $isAdminUser @var int $meId
 */

$base = base_url($prefix . '/transactions');

$kindMeta = [
    'payment'        => ['label' => 'Payment',          'tone' => 'in'],
    'refund'         => ['label' => 'Refund',           'tone' => 'out'],
    'refund_request' => ['label' => 'Refund requested', 'tone' => 'wait'],
    'invoice'        => ['label' => 'Invoice issued',   'tone' => 'bill'],
    'void'           => ['label' => 'Invoice voided',   'tone' => 'void'],
];
$invoiceStatus = [
    'draft' => 'Draft', 'unpaid' => 'Unpaid', 'partial' => 'Partially paid',
    'paid' => 'Paid', 'void' => 'Void', 'refunded' => 'Refunded',
];

$peso = fn(float $v): string => '₱' . number_format($v, 2);

/** Current filters as a query string, with overrides. */
$url = function (array $over = [], string $path = '') use ($filters, $base): string {
    $q = [
        'period' => $filters['period'],
        'from'   => $filters['period'] === 'custom' ? $filters['from'] : '',
        'to'     => $filters['period'] === 'custom' ? $filters['to']   : '',
        'kind'   => $filters['kind'] !== 'all' ? $filters['kind'] : '',
        'method' => $filters['method'],
        'staff'  => !$filters['mine'] && $filters['staff'] ? $filters['staff'] : '',
        'mine'   => $filters['mine'] ? '1' : '',
        'q'      => $filters['q'],
    ];
    $q = array_filter(array_merge($q, $over), fn($v) => $v !== '' && $v !== null && $v !== 'all');
    return $base . $path . ($q ? '?' . http_build_query($q) : '');
};

// "Nov 1 – 17, 2026" style range label
$rangeLabel = (function () use ($filters): string {
    $f = $filters['from']; $t = $filters['to'];
    if (!$f && !$t) return 'All dates';
    if (!$f) return 'Up to ' . date('M j, Y', strtotime($t));
    if (!$t) return 'From ' . date('M j, Y', strtotime($f));
    $a = strtotime($f); $b = strtotime($t);
    if ($f === $t)                        return date('l, M j, Y', $a);
    if (date('Y-m', $a) === date('Y-m', $b)) return date('M j', $a) . ' – ' . date('j, Y', $b);
    if (date('Y', $a) === date('Y', $b))     return date('M j', $a) . ' – ' . date('M j, Y', $b);
    return date('M j, Y', $a) . ' – ' . date('M j, Y', $b);
})();

$periods = [
    'today'      => 'Today',
    'yesterday'  => 'Yesterday',
    '7d'         => 'Last 7 days',
    'month'      => 'This month',
    'last_month' => 'Last month',
];

$hasNarrowing = $filters['q'] !== '' || $filters['method'] !== '' || $filters['staff'] || $filters['kind'] !== 'all';

// Method rows with any activity, biggest first, for the breakdown
// Cash drawer figures (the front desk takes cash only)
$cashIn  = (float) ($summary['methods']['cash']['in']  ?? 0);
$cashOut = (float) ($summary['methods']['cash']['out'] ?? 0);

/** Build the detail payload one row hands to the side sheet. */
$detail = function (array $t) use ($kindMeta, $invoiceStatus, $peso, $prefix, $isAdminUser): array {
    $kind  = $t['kind'];
    $amt   = (float) $t['amount'];
    $ts    = strtotime((string) $t['occurred_at']);
    $rel   = !empty($t['related_at']) ? date('M j, Y · g:i A', strtotime($t['related_at'])) : '';

    $services = [];
    $decoded  = json_decode((string) ($t['services'] ?? ''), true);
    if (is_array($decoded)) {
        foreach ($decoded as $s) {
            if (is_array($s)) {
                $p = $s['price'] ?? $s['charge'] ?? $s['amount'] ?? null;
                $services[] = ['name' => (string) ($s['name'] ?? $s['service_name'] ?? 'Service'),
                               'price' => $p !== null ? $peso((float) $p) : ''];
            } elseif (is_string($s) && $s !== '') {
                $services[] = ['name' => $s, 'price' => ''];
            }
        }
    }

    $status = '';
    switch ($kind) {
        case 'payment':
            $status = $t['src_status'] === 'refunded'
                ? 'This payment was later refunded' . ($rel ? ' on ' . $rel : '') . '.'
                : 'Received and applied to the invoice.';
            break;
        case 'refund':
            $status = 'Money returned to the patient for payment ' . $t['ref']
                    . ($rel ? ' (requested ' . $rel . ')' : '') . '.';
            break;
        case 'refund_request':
            $status = 'Waiting for an administrator to confirm. No money has moved yet.';
            break;
        case 'invoice':
            $status = 'Invoice is currently ' . strtolower($invoiceStatus[$t['src_status']] ?? $t['src_status']) . '.';
            break;
        case 'void':
            $status = 'Cancelled before any payment' . ($rel ? '. Issued ' . $rel : '') . '.';
            break;
    }

    $fields = [];
    $fields[] = ['When', date('D, M j, Y · g:i A', $ts)];
    if ($t['invoice_no'] && $kind !== 'invoice' && $kind !== 'void') $fields[] = ['Invoice', $t['invoice_no']];
    $fields[] = ['Patient', trim($t['patient_name'] . ($t['patient_code'] ? ' · ' . $t['patient_code'] : ''))];
    if ($t['request_type']) $fields[] = ['Department', $t['request_type'] === 'xray' ? 'X-ray' : 'Laboratory'];
    if ($kind === 'payment' && (float) $t['change_amount'] > 0) {
        $fields[] = ['Cash tendered', $peso($amt + (float) $t['change_amount'])];
        $fields[] = ['Change given',  $peso((float) $t['change_amount'])];
    }
    $staffLabel = ['payment' => 'Received by', 'refund' => 'Refunded by', 'refund_request' => 'Requested by',
                   'invoice' => 'Issued by', 'void' => 'Voided by'][$kind];
    $fields[] = [$staffLabel, $t['staff'] ?: '—'];
    if ($t['note'] && in_array($kind, ['refund', 'refund_request', 'void'], true)) $fields[] = ['Reason', $t['note']];
    if ($t['note'] && $kind === 'invoice') $fields[] = ['Discount note', $t['note']];

    $links = [];
    if (in_array($kind, ['payment', 'refund'], true)) {
        $links[] = ['label' => 'Print receipt', 'icon' => 'bi-printer', 'href' => base_url($prefix . '/billing/receipt/' . $t['src_id']), 'blank' => true];
    }
    if ($t['invoice_id']) {
        $links[] = ['label' => 'Open invoice', 'icon' => 'bi-receipt', 'href' => base_url($prefix . '/billing/view/' . $t['invoice_id']), 'primary' => true];
    }
    if ($kind === 'refund_request' && $isAdminUser) {
        $links = [['label' => 'Review request', 'icon' => 'bi-check2-square', 'href' => base_url('admin/payments'), 'primary' => true]];
    }

    $sign = $kind === 'payment' ? '+' : ($kind === 'refund' ? '−' : '');

    return [
        'kind'     => $kind,
        'label'    => $kindMeta[$kind]['label'],
        'tone'     => $kindMeta[$kind]['tone'],
        'ref'      => $t['ref'],
        'amount'   => $sign . $peso($amt),
        'caption'  => ['payment' => 'Cash in', 'refund' => 'Cash out', 'refund_request' => 'Not yet refunded',
                       'invoice' => 'Billed to patient', 'void' => 'Cancelled amount'][$kind],
        'status'   => $status,
        'fields'   => $fields,
        'services' => $services,
        'links'    => $links,
    ];
};
?>

<div class="led" id="ledger">

    <!-- ── PERIOD ─────────────────────────────────────────────── -->
    <div class="led-top">
        <div class="led-period-wrap">
            <nav class="led-seg" aria-label="Period">
                <?php foreach ($periods as $key => $label): $on = $filters['period'] === $key; ?>
                    <a href="<?= esc($url(['period' => $key, 'from' => '', 'to' => '', 'page' => '']), 'attr') ?>"
                       class="led-seg-btn<?= $on ? ' is-on' : '' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= esc($label) ?></a>
                <?php endforeach; ?>
                <button type="button" class="led-seg-btn<?= $filters['period'] === 'custom' ? ' is-on' : '' ?>"
                        data-led-custom aria-expanded="<?= $filters['period'] === 'custom' ? 'true' : 'false' ?>" aria-controls="ledCustom">
                    <i class="bi bi-calendar3" aria-hidden="true"></i> Custom
                </button>
            </nav>

            <form class="led-custom" id="ledCustom" method="get" action="<?= $base ?>"<?= $filters['period'] === 'custom' ? '' : ' hidden' ?>>
                <input type="hidden" name="period" value="custom">
                <?php foreach (['kind', 'method', 'q'] as $k): if (($filters[$k] ?? '') !== '' && $filters[$k] !== 'all'): ?>
                    <input type="hidden" name="<?= $k ?>" value="<?= esc($filters[$k], 'attr') ?>">
                <?php endif; endforeach; ?>
                <?php if ($filters['mine']): ?><input type="hidden" name="mine" value="1"><?php endif; ?>
                <label class="visually-hidden" for="ledFrom">From</label>
                <input type="date" id="ledFrom" name="from" class="led-input" value="<?= esc($filters['from'], 'attr') ?>" max="<?= date('Y-m-d') ?>">
                <span class="led-to" aria-hidden="true">to</span>
                <label class="visually-hidden" for="ledTo">To</label>
                <input type="date" id="ledTo" name="to" class="led-input" value="<?= esc($filters['to'], 'attr') ?>" max="<?= date('Y-m-d') ?>">
                <button type="submit" class="led-btn">Apply</button>
            </form>
        </div>

        <div class="led-top-actions">
            <a class="led-btn" href="<?= esc($url(['page' => ''], '/export'), 'attr') ?>">
                <i class="bi bi-download" aria-hidden="true"></i><span>Export CSV</span>
            </a>
            <a class="led-btn led-btn--primary" id="ledPrint" href="<?= esc($url(['page' => ''], '/print'), 'attr') ?>">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print ledger</span>
            </a>
        </div>
    </div>

    <?php if ($pendingRefunds > 0): ?>
        <div class="led-note" role="status">
            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
            <?php if ($isAdminUser): ?>
                <span><strong><?= $pendingRefunds ?> refund <?= $pendingRefunds === 1 ? 'request is' : 'requests are' ?></strong> waiting for your approval.</span>
                <a href="<?= base_url('admin/payments') ?>" class="led-note-link">Review <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            <?php else: ?>
                <span><strong><?= $pendingRefunds ?> of your refund <?= $pendingRefunds === 1 ? 'request is' : 'requests are' ?></strong> waiting for an administrator. Hold the money until it is confirmed.</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- ── SUMMARY ─────────────────────────────────────────────── -->
    <section class="led-summary" aria-label="Totals for <?= esc($rangeLabel, 'attr') ?>">
        <div class="led-kpis">
            <div class="led-kpi led-kpi--lead">
                <span class="led-kpi-label">Net collected</span>
                <span class="led-kpi-value"><?= $peso($summary['net']) ?></span>
                <span class="led-kpi-sub"><?= esc($rangeLabel) ?></span>
            </div>
            <div class="led-kpi">
                <span class="led-kpi-label"><span class="led-dot led-dot--in"></span>Collected</span>
                <span class="led-kpi-value"><?= $peso($summary['collected']) ?></span>
                <span class="led-kpi-sub"><?= number_format($summary['collected_n']) ?> payment<?= $summary['collected_n'] === 1 ? '' : 's' ?></span>
            </div>
            <div class="led-kpi">
                <span class="led-kpi-label"><span class="led-dot led-dot--out"></span>Refunded</span>
                <span class="led-kpi-value"><?= $summary['refunded'] > 0 ? '−' : '' ?><?= $peso($summary['refunded']) ?></span>
                <span class="led-kpi-sub">
                    <?= number_format($summary['refunded_n']) ?> refund<?= $summary['refunded_n'] === 1 ? '' : 's' ?>
                    <?php if ($summary['pending_n']): ?> · <?= $summary['pending_n'] ?> pending<?php endif; ?>
                </span>
            </div>
            <div class="led-kpi">
                <span class="led-kpi-label"><span class="led-dot led-dot--bill"></span>Billed</span>
                <span class="led-kpi-value"><?= $peso($summary['billed']) ?></span>
                <span class="led-kpi-sub">
                    <?= number_format($summary['billed_n']) ?> invoice<?= $summary['billed_n'] === 1 ? '' : 's' ?>
                    <?php if ($summary['voided_n']): ?> · <?= $summary['voided_n'] ?> voided<?php endif; ?>
                </span>
            </div>
        </div>

        <div class="led-methods">
            <h2 class="led-h"><i class="bi bi-cash-stack" aria-hidden="true"></i> Cash drawer <span><?= $filters['staff'] ? '· this cashier' : '· all cashiers' ?></span></h2>
            <dl class="led-drawer">
                <div><dt>Cash received</dt><dd><?= $peso($cashIn) ?></dd></div>
                <div><dt>Less refunds paid out</dt><dd><?= $cashOut > 0 ? '−' . $peso($cashOut) : $peso(0) ?></dd></div>
                <div class="led-drawer-total"><dt>Should be on hand</dt><dd><?= $peso($cashIn - $cashOut) ?></dd></div>
            </dl>
            <p class="led-drawer-hint">
                Excludes the opening float.
                <?php if ($summary['change'] > 0): ?>Patients handed over <?= $peso($cashIn + $summary['change']) ?>; <?= $peso($summary['change']) ?> went back as change.<?php endif; ?>
            </p>
        </div>
    </section>

    <!-- ── LEDGER ──────────────────────────────────────────────── -->
    <section class="led-panel" aria-label="Transactions">

        <nav class="led-tabs" aria-label="Transaction type">
            <?php
            $tabs = ['all' => 'All', 'payment' => 'Payments', 'refund' => 'Refunds',
                     'refund_request' => 'Refund requests', 'invoice' => 'Invoices', 'void' => 'Voids'];
            foreach ($tabs as $key => $label):
                if ($key === 'refund_request' && !$counts[$key] && $filters['kind'] !== $key) continue;
                $on = $filters['kind'] === $key;
            ?>
                <a href="<?= esc($url(['kind' => $key, 'page' => '']), 'attr') ?>"
                   class="led-tab<?= $on ? ' is-on' : '' ?>"<?= $on ? ' aria-current="true"' : '' ?>>
                    <?php if ($key !== 'all'): ?><span class="led-dot led-dot--<?= $kindMeta[$key]['tone'] ?>"></span><?php endif; ?>
                    <?= esc($label) ?>
                    <span class="led-tab-n"><?= number_format($counts[$key] ?? 0) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <form class="led-filters" method="get" action="<?= $base ?>">
            <input type="hidden" name="period" value="<?= esc($filters['period'], 'attr') ?>">
            <?php if ($filters['period'] === 'custom'): ?>
                <input type="hidden" name="from" value="<?= esc($filters['from'], 'attr') ?>">
                <input type="hidden" name="to" value="<?= esc($filters['to'], 'attr') ?>">
            <?php endif; ?>
            <?php if ($filters['kind'] !== 'all'): ?><input type="hidden" name="kind" value="<?= esc($filters['kind'], 'attr') ?>"><?php endif; ?>

            <div class="led-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <label class="visually-hidden" for="ledQ">Search transactions</label>
                <input type="search" id="ledQ" name="q" class="led-input" value="<?= esc($filters['q'], 'attr') ?>"
                       placeholder="Patient name, PAT code, PAY or INV number" autocomplete="off">
            </div>

            <?php if ($filters['mine']): ?>
                <input type="hidden" name="mine" value="1">
            <?php else: ?>
                <label class="visually-hidden" for="ledStaff">Handled by</label>
                <select id="ledStaff" name="staff" class="led-input led-select" data-autosubmit>
                    <option value="">Everyone</option>
                    <?php foreach ($staffList as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= (int) $filters['staff'] === (int) $s['id'] ? ' selected' : '' ?>>
                            <?= esc($s['full_name']) ?><?= (int) $s['id'] === $meId ? ' (you)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <a class="led-chip<?= $filters['mine'] ? ' is-on' : '' ?>"
               href="<?= esc($url(['mine' => $filters['mine'] ? '' : '1', 'staff' => '', 'page' => '']), 'attr') ?>"
               aria-pressed="<?= $filters['mine'] ? 'true' : 'false' ?>">
                <i class="bi <?= $filters['mine'] ? 'bi-check2' : 'bi-person' ?>" aria-hidden="true"></i> Only mine
            </a>

            <button type="submit" class="led-btn led-btn--primary">Search</button>
            <?php if ($hasNarrowing || $filters['mine']): ?>
                <a class="led-btn led-btn--ghost" href="<?= esc($base . '?period=' . $filters['period']
                    . ($filters['period'] === 'custom' ? '&from=' . $filters['from'] . '&to=' . $filters['to'] : ''), 'attr') ?>">Clear</a>
            <?php endif; ?>
        </form>

        <div class="led-table-wrap">
            <table class="led-table">
                <thead>
                    <tr>
                        <th scope="col" class="led-c-time">Time</th>
                        <th scope="col">Type</th>
                        <th scope="col">Reference</th>
                        <th scope="col">Patient</th>
                        <th scope="col" class="led-c-details">Details</th>
                        <th scope="col" class="led-c-staff">Handled by</th>
                        <th scope="col" class="led-num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="7">
                        <div class="led-empty">
                            <i class="bi bi-journal" aria-hidden="true"></i>
                            <h3><?= $hasNarrowing || $filters['mine'] ? 'No transactions match' : 'No transactions ' . (in_array($filters['period'], ['today', 'yesterday'], true) ? strtolower($periods[$filters['period']]) : 'in this period') ?></h3>
                            <p><?= $hasNarrowing || $filters['mine']
                                ? 'Nothing in ' . esc($rangeLabel) . ' fits these filters.'
                                : 'Payments, refunds and invoices appear here the moment they are recorded.' ?></p>
                            <?php if ($hasNarrowing || $filters['mine']): ?>
                                <a class="led-btn" href="<?= esc($base . '?period=' . $filters['period'], 'attr') ?>">Clear filters</a>
                            <?php elseif ($filters['period'] !== '7d' && $filters['period'] !== 'month'): ?>
                                <a class="led-btn" href="<?= esc($base . '?period=month', 'attr') ?>">Show this month</a>
                            <?php else: ?>
                                <a class="led-btn" href="<?= esc($base . '?period=last_month', 'attr') ?>">Show last month</a>
                            <?php endif; ?>
                        </div>
                    </td></tr>
                <?php else:
                    $lastDay = null;
                    $payload = [];
                    foreach ($rows as $i => $t):
                        $kind = $t['kind'];
                        $meta = $kindMeta[$kind];
                        $ts   = strtotime((string) $t['occurred_at']);
                        $day  = date('Y-m-d', $ts);
                        $amt  = (float) $t['amount'];
                        $payload[$i] = $detail($t);

                        if ($day !== $lastDay):
                            $lastDay = $day;
                            $dt = $dayTotals[$day] ?? ['n' => 0, 'net' => 0];
                            $dayName = $day === date('Y-m-d') ? 'Today' : ($day === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('l', $ts));
                ?>
                    <tr class="led-day">
                        <th colspan="7" scope="rowgroup">
                            <span class="led-day-name"><?= $dayName ?>, <?= date('M j, Y', $ts) ?></span>
                            <span class="led-day-meta">
                                <?= $dt['n'] ?> transaction<?= $dt['n'] === 1 ? '' : 's' ?>
                                <span class="led-day-net">Net <?= $dt['net'] < 0 ? '−' : '' ?><?= $peso(abs($dt['net'])) ?></span>
                            </span>
                        </th>
                    </tr>
                <?php endif;

                        // Details column, by kind
                        $services = json_decode((string) ($t['services'] ?? ''), true);
                        $svcNames = is_array($services) ? array_values(array_filter(array_map(
                            fn($s) => is_array($s) ? ($s['name'] ?? $s['service_name'] ?? '') : (string) $s, $services))) : [];
                        $dept = $t['request_type'] === 'xray' ? 'X-ray' : ($t['request_type'] === 'lab' ? 'Lab' : '');
                ?>
                    <tr class="led-row led-row--<?= $meta['tone'] ?>" data-led-row="<?= $i ?>">
                        <td class="led-c-time"><?= date('g:i A', $ts) ?></td>
                        <td>
                            <span class="led-type"><span class="led-dot led-dot--<?= $meta['tone'] ?>"></span><?= esc($meta['label']) ?></span>
                        </td>
                        <td class="led-c-ref">
                            <button type="button" class="led-ref" data-led-open="<?= $i ?>"
                                    aria-label="<?= esc($meta['label'] . ' ' . $t['ref'] . ', show details', 'attr') ?>"><?= esc($t['ref']) ?></button>
                        </td>
                        <td>
                            <span class="led-name"><?= esc($t['patient_name']) ?></span>
                            <?php if ($t['patient_code']): ?><span class="led-sub"><?= esc($t['patient_code']) ?></span><?php endif; ?>
                        </td>
                        <td class="led-c-details">
                            <?php if ($kind === 'invoice'): ?>
                                <span class="led-detail"><?= $dept ? esc($dept) . ' · ' : '' ?>invoice now <?= esc(strtolower($invoiceStatus[$t['src_status']] ?? $t['src_status'])) ?></span>
                            <?php elseif (in_array($kind, ['refund', 'refund_request', 'void'], true)): ?>
                                <span class="led-detail" title="<?= esc((string) $t['note'], 'attr') ?>"><?= esc($t['note'] ?: 'No reason given') ?></span>
                                <?php if ($t['invoice_no'] && $kind !== 'void'): ?><span class="led-sub"><?= esc($t['invoice_no']) ?></span><?php endif; ?>
                            <?php else: ?>
                                <span class="led-detail" title="<?= esc(implode(', ', $svcNames), 'attr') ?>">
                                    <?= $dept ? esc($dept) . ' · ' : '' ?><?= esc($svcNames[0] ?? 'Payment') ?><?= count($svcNames) > 1 ? ' +' . (count($svcNames) - 1) : '' ?>
                                </span>
                                <span class="led-sub">
                                    <?= esc($t['invoice_no'] ?: '') ?>
                                    <?php if ($t['src_status'] === 'refunded'): ?><span class="led-flag">Later refunded</span><?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="led-c-staff"><?= esc($t['staff'] ?: '—') ?></td>
                        <td class="led-num">
                            <?php if ($kind === 'payment'): ?>
                                <span class="led-amt led-amt--in">+<?= $peso($amt) ?></span>
                            <?php elseif ($kind === 'refund'): ?>
                                <span class="led-amt led-amt--out">−<?= $peso($amt) ?></span>
                            <?php elseif ($kind === 'void'): ?>
                                <span class="led-amt led-amt--muted"><s><?= $peso($amt) ?></s></span>
                            <?php else: ?>
                                <span class="led-amt led-amt--muted"><?= $peso($amt) ?></span>
                                <span class="led-sub"><?= $kind === 'invoice' ? 'billed' : 'on hold' ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total > 0): ?>
            <footer class="led-foot">
                <span>
                    Showing <strong><?= number_format(($page - 1) * $perPage + 1) ?>–<?= number_format(min($total, $page * $perPage)) ?></strong>
                    of <strong><?= number_format($total) ?></strong>
                </span>
                <?php if ($totalPages > 1): ?>
                    <nav class="led-pager" aria-label="Pages">
                        <a class="led-page<?= $page <= 1 ? ' is-off' : '' ?>" href="<?= $page <= 1 ? '#' : esc($url(['page' => $page - 1]), 'attr') ?>" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a>
                        <?php for ($p = 1; $p <= $totalPages; $p++):
                            if ($p === 1 || $p === $totalPages || abs($p - $page) <= 1): ?>
                                <a class="led-page<?= $p === $page ? ' is-on' : '' ?>" href="<?= esc($url(['page' => $p]), 'attr') ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= $p ?></a>
                            <?php elseif (abs($p - $page) === 2): ?>
                                <span class="led-gap">…</span>
                        <?php endif; endfor; ?>
                        <a class="led-page<?= $page >= $totalPages ? ' is-off' : '' ?>" href="<?= $page >= $totalPages ? '#' : esc($url(['page' => $page + 1]), 'attr') ?>" aria-label="Next page"><i class="bi bi-chevron-right"></i></a>
                    </nav>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </section>
</div>

<!-- ── DETAIL SHEET ─────────────────────────────────────────── -->
<dialog class="led-sheet" id="ledSheet" aria-labelledby="ledSheetTitle">
    <div class="led-sheet-in">
        <header class="led-sheet-head">
            <div>
                <span class="led-type" id="ledSheetType"></span>
                <h2 class="led-sheet-title" id="ledSheetTitle"></h2>
            </div>
            <button type="button" class="led-x" data-led-close aria-label="Close details"><i class="bi bi-x-lg"></i></button>
        </header>
        <div class="led-sheet-body">
            <div class="led-sheet-amt">
                <span class="led-sheet-amt-v" id="ledSheetAmt"></span>
                <span class="led-sheet-amt-c" id="ledSheetCap"></span>
            </div>
            <p class="led-sheet-status" id="ledSheetStatus"></p>
            <dl class="led-dl" id="ledSheetFields"></dl>
            <div id="ledSheetSvcWrap">
                <h3 class="led-h">Services</h3>
                <ul class="led-svc" id="ledSheetSvc"></ul>
            </div>
        </div>
        <footer class="led-sheet-foot" id="ledSheetLinks"></footer>
    </div>
</dialog>

<script type="application/json" id="ledData"><?= json_encode($payload ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<script>
(function () {
    var root  = document.getElementById('ledger');
    var sheet = document.getElementById('ledSheet');
    if (!root || !sheet) return;

    var data = {};
    try { data = JSON.parse(document.getElementById('ledData').textContent || '{}'); } catch (e) {}

    var $ = function (id) { return document.getElementById(id); };
    var lastTrigger = null;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }

    function open(idx, trigger) {
        var d = data[idx];
        if (!d) return;
        lastTrigger = trigger || null;

        var type = $('ledSheetType');
        type.textContent = '';
        type.appendChild(el('span', 'led-dot led-dot--' + d.tone));
        type.appendChild(document.createTextNode(d.label));

        $('ledSheetTitle').textContent = d.ref;
        $('ledSheetAmt').textContent = d.amount;
        $('ledSheetAmt').className = 'led-sheet-amt-v led-amt--' + (d.kind === 'payment' ? 'in' : d.kind === 'refund' ? 'out' : 'muted');
        $('ledSheetCap').textContent = d.caption;
        $('ledSheetStatus').textContent = d.status;

        var dl = $('ledSheetFields');
        dl.textContent = '';
        d.fields.forEach(function (f) {
            var row = el('div', 'led-dl-row');
            row.appendChild(el('dt', '', f[0]));
            row.appendChild(el('dd', '', f[1]));
            dl.appendChild(row);
        });

        var ul = $('ledSheetSvc');
        ul.textContent = '';
        $('ledSheetSvcWrap').hidden = !d.services.length;
        d.services.forEach(function (s) {
            var li = el('li');
            li.appendChild(el('span', '', s.name));
            li.appendChild(el('span', 'led-svc-p', s.price));
            ul.appendChild(li);
        });

        var foot = $('ledSheetLinks');
        foot.textContent = '';
        foot.hidden = !d.links.length;
        d.links.forEach(function (l) {
            var a = el('a', 'led-btn' + (l.primary ? ' led-btn--primary' : ''));
            a.href = l.href;
            if (l.blank) { a.target = '_blank'; a.rel = 'noopener'; }
            var i = el('i', 'bi ' + l.icon); i.setAttribute('aria-hidden', 'true');
            a.appendChild(i);
            a.appendChild(el('span', '', l.label));
            foot.appendChild(a);
        });

        root.querySelectorAll('.led-row.is-sel').forEach(function (r) { r.classList.remove('is-sel'); });
        var row = root.querySelector('[data-led-row="' + idx + '"]');
        if (row) row.classList.add('is-sel');

        if (typeof sheet.showModal === 'function') { if (!sheet.open) sheet.showModal(); }
        else sheet.setAttribute('open', '');
    }

    function close() {
        if (sheet.open && typeof sheet.close === 'function') sheet.close();
        else sheet.removeAttribute('open');
    }

    sheet.addEventListener('close', function () {
        root.querySelectorAll('.led-row.is-sel').forEach(function (r) { r.classList.remove('is-sel'); });
        if (lastTrigger) lastTrigger.focus();
    });

    // Click anywhere on a row (but let real links/buttons do their own thing)
    root.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-led-open]');
        if (btn) { open(btn.getAttribute('data-led-open'), btn); return; }
        if (e.target.closest('a, button, input, select, label')) return;
        var row = e.target.closest('[data-led-row]');
        if (row) open(row.getAttribute('data-led-row'), row.querySelector('[data-led-open]'));
    });

    sheet.addEventListener('click', function (e) {
        if (e.target === sheet || e.target.closest('[data-led-close]')) close();
    });

    // Custom range toggle
    var customBtn = root.querySelector('[data-led-custom]');
    var customForm = $('ledCustom');
    if (customBtn && customForm) {
        customBtn.addEventListener('click', function () {
            var show = customForm.hidden;
            customForm.hidden = !show;
            customBtn.setAttribute('aria-expanded', show ? 'true' : 'false');
            if (show) $('ledFrom').focus();
        });
    }

    // Ctrl/Cmd+P opens the proper print document instead of printing the screen
    var printLink = $('ledPrint');
    document.addEventListener('keydown', function (e) {
        if (printLink && (e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && (e.key === 'p' || e.key === 'P')) {
            e.preventDefault();
            window.location.href = printLink.href;
        }
    });

    // Selects apply immediately
    root.querySelectorAll('[data-autosubmit]').forEach(function (s) {
        s.addEventListener('change', function () { s.form.submit(); });
    });
})();
</script>

<style>
/* ── Transactions ledger (led-) ───────────────────────────────── */
.led {
    --led-in:   var(--pm-success);
    --led-out:  var(--pm-warning);
    --led-wait: var(--pm-dk-fg-blue, #1D4ED8);
    --led-bill: var(--pm-accent);
    --led-void: var(--pm-text-muted);
    color: var(--pm-text-soft);
    font-size: .875rem;
}
.led *:focus-visible { outline: 2px solid var(--pm-accent); outline-offset: 2px; border-radius: 6px; }

/* Buttons + inputs */
.led-btn {
    display: inline-flex; align-items: center; gap: .4rem;
    height: 36px; padding: 0 .85rem;
    font-size: .8125rem; font-weight: 600; line-height: 1;
    color: var(--pm-text-soft); background: var(--pm-surface);
    border: 1px solid var(--pm-line); border-radius: 8px;
    text-decoration: none; cursor: pointer; white-space: nowrap;
    transition: background .15s, border-color .15s, color .15s;
}
.led-btn:hover { background: var(--pm-subtle); color: var(--pm-text); }
.led-btn--primary, .led-btn--primary:hover { color: #fff; }
.led-btn--primary { background: var(--pm-accent); border-color: var(--pm-accent); }
.led-btn--primary:hover { background: var(--pm-accent-hover); border-color: var(--pm-accent-hover); }
.led-btn--ghost { border-color: transparent; background: transparent; }

.led-input {
    height: 36px; padding: 0 .75rem;
    font: inherit; font-size: .8125rem; color: var(--pm-text);
    background: var(--pm-surface); border: 1px solid var(--pm-line); border-radius: 8px;
    transition: border-color .15s, box-shadow .15s;
}
.led-input:focus { outline: none; border-color: var(--pm-accent); box-shadow: 0 0 0 3px var(--pm-accent-soft); }
.led-select { padding-right: 2rem; cursor: pointer; }

/* Top row: period + actions */
.led-top { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin-bottom: 1rem; }
.led-period-wrap { display: flex; align-items: center; gap: .6rem; flex-wrap: wrap; }
.led-seg {
    display: inline-flex; padding: 3px; gap: 2px;
    background: var(--pm-surface); border: 1px solid var(--pm-line); border-radius: 10px;
    overflow-x: auto; max-width: 100%; scrollbar-width: none;
}
.led-seg::-webkit-scrollbar { display: none; }
.led-seg-btn {
    display: inline-flex; align-items: center; gap: .35rem;
    height: 30px; padding: 0 .75rem;
    font: inherit; font-size: .8125rem; font-weight: 600; color: var(--pm-text-muted);
    background: none; border: 0; border-radius: 7px;
    text-decoration: none; white-space: nowrap; cursor: pointer;
    transition: background .15s, color .15s;
}
.led-seg-btn:hover { color: var(--pm-text); background: var(--pm-subtle); }
.led-seg-btn.is-on { color: #fff; background: var(--pm-accent); }
.led-custom { display: inline-flex; align-items: center; gap: .4rem; flex-wrap: wrap; }
.led-custom[hidden] { display: none; }
.led-to { font-size: .75rem; color: var(--pm-text-muted); }
.led-top-actions { display: flex; gap: .5rem; }

/* Notice */
.led-note {
    display: flex; align-items: center; gap: .6rem; flex-wrap: wrap;
    padding: .7rem .95rem; margin-bottom: 1rem;
    font-size: .8125rem; color: var(--pm-text);
    background: var(--pm-tint-amber); border: 1px solid var(--pm-dk-edge-amber, #F6DDB0); border-radius: 12px;
}
.led-note > i { color: var(--pm-warning); }
.led-note-link { margin-left: auto; font-weight: 600; color: var(--pm-accent-text); text-decoration: none; white-space: nowrap; }
.led-note-link:hover { text-decoration: underline; }

/* Summary */
.led-summary {
    display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
    margin-bottom: 1rem;
    background: var(--pm-surface); border: 1px solid var(--pm-line); border-radius: 16px; overflow: hidden;
}
.led-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.led-kpi {
    display: flex; flex-direction: column; gap: .2rem; min-width: 0;
    padding: 1rem 1.15rem;
    border-right: 1px solid var(--pm-line); border-bottom: 1px solid var(--pm-line);
}
.led-kpi:nth-child(n+3) { border-bottom: 0; }
.led-kpi-label { display: inline-flex; align-items: center; gap: .45rem; font-size: .75rem; font-weight: 600; color: var(--pm-text-muted); }
.led-kpi-value { font-size: 1.35rem; font-weight: 650; letter-spacing: -.02em; color: var(--pm-text); font-variant-numeric: tabular-nums; }
.led-kpi-sub { font-size: .75rem; color: var(--pm-text-muted); }
.led-kpi--lead { background: linear-gradient(135deg, #224B58, #163642); border-color: rgba(255,255,255,.08); }
.led-kpi--lead .led-kpi-label { color: #9CD0D8; }
.led-kpi--lead .led-kpi-value { color: #fff; font-size: 1.6rem; }
.led-kpi--lead .led-kpi-sub { color: rgba(255,255,255,.72); }

.led-methods { display: flex; flex-direction: column; padding: 1rem 1.15rem; min-width: 0; }
.led-h { display: flex; align-items: center; gap: .4rem; margin: 0 0 .6rem; font-size: .75rem; font-weight: 600; color: var(--pm-text); }
.led-h i { color: var(--pm-text-muted); }
.led-h span { font-weight: 500; color: var(--pm-text-muted); }
.led-drawer { margin: 0; }
.led-drawer > div {
    display: flex; justify-content: space-between; gap: 1rem;
    padding: .4rem 0; font-size: .8125rem; border-bottom: 1px solid var(--pm-line);
}
.led-drawer dt { font-weight: 500; color: var(--pm-text-soft); }
.led-drawer dd { margin: 0; font-weight: 600; color: var(--pm-text); font-variant-numeric: tabular-nums; }
.led-drawer > .led-drawer-total { border-bottom: 0; padding-top: .55rem; }
.led-drawer-total dt { font-weight: 600; color: var(--pm-text); }
.led-drawer-total dd { font-size: 1.05rem; }
.led-drawer-hint { margin: auto 0 0; padding-top: .5rem; font-size: .72rem; line-height: 1.45; color: var(--pm-text-muted); }

/* Dots / type labels */
.led-dot { display: inline-block; flex: none; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.led-dot--in   { color: var(--led-in); }
.led-dot--out  { color: var(--led-out); }
.led-dot--wait { color: var(--led-wait); }
.led-dot--bill { color: var(--led-bill); }
.led-dot--void { color: var(--led-void); }
.led-type { display: inline-flex; align-items: center; gap: .45rem; font-size: .8125rem; font-weight: 500; color: var(--pm-text); white-space: nowrap; }

/* Panel */
.led-panel { background: var(--pm-surface); border: 1px solid var(--pm-line); border-radius: 16px; overflow: hidden; }
.led-tabs { display: flex; gap: .15rem; padding: 0 .75rem; border-bottom: 1px solid var(--pm-line); overflow-x: auto; scrollbar-width: none; }
.led-tabs::-webkit-scrollbar { display: none; }
.led-tab {
    position: relative; display: inline-flex; align-items: center; gap: .45rem;
    padding: .85rem .6rem; font-size: .8125rem; font-weight: 600;
    color: var(--pm-text-muted); text-decoration: none; white-space: nowrap;
}
.led-tab:hover, .led-tab.is-on { color: var(--pm-text); }
.led-tab.is-on::after { content: ""; position: absolute; left: .4rem; right: .4rem; bottom: -1px; height: 2px; border-radius: 2px 2px 0 0; background: var(--pm-accent); }
.led-tab-n { min-width: 1.4rem; padding: .05rem .4rem; font-size: .7rem; text-align: center; color: var(--pm-text-muted); background: var(--pm-subtle); border-radius: 999px; font-variant-numeric: tabular-nums; }
.led-tab.is-on .led-tab-n { color: var(--pm-accent-text); background: var(--pm-accent-soft); }

.led-filters { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; padding: .8rem 1rem; border-bottom: 1px solid var(--pm-line); }
.led-search { position: relative; flex: 1 1 260px; max-width: 420px; }
.led-search > i { position: absolute; left: .75rem; top: 50%; transform: translateY(-50%); font-size: .8rem; color: var(--pm-text-muted); pointer-events: none; }
.led-search .led-input { width: 100%; padding-left: 2.1rem; }
.led-chip {
    display: inline-flex; align-items: center; gap: .35rem;
    height: 36px; padding: 0 .8rem;
    font-size: .8125rem; font-weight: 600; color: var(--pm-text-soft);
    border: 1px dashed var(--pm-line-strong); border-radius: 999px; text-decoration: none; white-space: nowrap;
}
.led-chip:hover { color: var(--pm-text); background: var(--pm-subtle); }
.led-chip.is-on { color: var(--pm-accent-text); background: var(--pm-accent-soft); border: 1px solid var(--pm-accent-line); }

/* Table */
.led-table-wrap { overflow-x: auto; }
.led-table { width: 100%; border-collapse: collapse; font-size: .8125rem; }
.led-table thead th {
    padding: .6rem 1rem; text-align: left;
    font-size: .7rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase;
    color: var(--pm-text-muted); background: var(--pm-table-head);
    border-bottom: 1px solid var(--pm-line); white-space: nowrap;
}
.led-table td { padding: .7rem 1rem; vertical-align: middle; border-bottom: 1px solid var(--pm-line); }
.led-day th {
    padding: .55rem 1rem; text-align: left;
    background: var(--pm-subtle); border-bottom: 1px solid var(--pm-line);
}
.led-day th { font-weight: 600; }
.led-day-name { font-size: .78rem; color: var(--pm-text); }
.led-day-meta { float: right; display: inline-flex; gap: .9rem; font-size: .75rem; font-weight: 500; color: var(--pm-text-muted); font-variant-numeric: tabular-nums; }
.led-day-net { color: var(--pm-text); font-weight: 600; }

.led-row { cursor: pointer; transition: background .12s; }
.led-row:hover { background: var(--pm-table-hover); }
.led-row.is-sel { background: var(--pm-accent-soft); }
.led-c-time { white-space: nowrap; color: var(--pm-text-muted); font-variant-numeric: tabular-nums; width: 1%; }
.led-c-ref { white-space: nowrap; }
.led-ref {
    padding: .15rem .5rem;
    font-family: var(--pm-mono); font-size: .75rem; font-weight: 600; color: var(--pm-text);
    background: var(--pm-subtle); border: 0; border-radius: 6px; cursor: pointer;
}
.led-ref:hover { color: var(--pm-accent-text); background: var(--pm-accent-soft); }
.led-name { display: block; font-weight: 600; color: var(--pm-text); line-height: 1.3; }
.led-sub { display: block; font-size: .72rem; color: var(--pm-text-muted); line-height: 1.35; }
.led-c-details { max-width: 280px; }
.led-detail { display: block; max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--pm-text-soft); }
.led-flag { margin-left: .35rem; font-weight: 600; color: var(--led-out); }
.led-c-staff { white-space: nowrap; color: var(--pm-text-soft); }
.led-faint { color: var(--pm-text-muted); }

.led-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.led-amt { font-weight: 600; }
.led-amt--in  { color: var(--led-in); }
.led-amt--out { color: var(--pm-text); }
.led-amt--muted { color: var(--pm-text-muted); font-weight: 500; }
.led-row--void .led-name, .led-row--wait .led-name { color: var(--pm-text-soft); }

.led-empty { padding: 3rem 1rem; text-align: center; }
.led-empty > i { display: block; margin-bottom: .6rem; font-size: 1.7rem; color: var(--pm-text-muted); }
.led-empty h3 { margin: 0 0 .3rem; font-size: .95rem; font-weight: 600; color: var(--pm-text); }
.led-empty p { margin: 0 auto 1rem; max-width: 26rem; font-size: .8125rem; color: var(--pm-text-muted); }

.led-foot { display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; padding: .7rem 1rem; font-size: .78rem; color: var(--pm-text-muted); }
.led-foot strong { color: var(--pm-text); font-variant-numeric: tabular-nums; }
.led-pager { display: flex; gap: .25rem; align-items: center; }
.led-page {
    min-width: 32px; height: 32px; padding: 0 .5rem;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .78rem; font-weight: 600; color: var(--pm-text-soft);
    border: 1px solid var(--pm-line); border-radius: 8px; text-decoration: none; font-variant-numeric: tabular-nums;
}
.led-page:hover { background: var(--pm-subtle); }
.led-page.is-on { color: #fff; background: var(--pm-accent); border-color: var(--pm-accent); }
.led-page.is-off { opacity: .45; pointer-events: none; }
.led-gap { color: var(--pm-text-muted); padding: 0 .15rem; }

/* Side sheet */
.led-sheet {
    position: fixed; inset: 0 0 0 auto; margin: 0;
    width: min(440px, 100vw); height: 100dvh; max-height: none; max-width: none;
    padding: 0; border: 0; border-left: 1px solid var(--pm-line);
    background: var(--pm-surface); color: var(--pm-text-soft);
    box-shadow: -12px 0 32px rgba(15, 23, 42, .12);
}
.led-sheet::backdrop { background: rgba(15, 23, 42, .32); }
.led-sheet[open] { animation: led-in .2s cubic-bezier(.2, .8, .2, 1); }
@keyframes led-in { from { transform: translateX(24px); opacity: 0; } to { transform: none; opacity: 1; } }
.led-sheet-in { display: flex; flex-direction: column; height: 100%; }
.led-sheet-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: 1.1rem 1.25rem; border-bottom: 1px solid var(--pm-line); }
.led-sheet-title { margin: .3rem 0 0; font-family: var(--pm-mono); font-size: 1rem; font-weight: 600; color: var(--pm-text); }
.led-x { width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; color: var(--pm-text-muted); background: none; border: 1px solid var(--pm-line); border-radius: 8px; cursor: pointer; }
.led-x:hover { color: var(--pm-text); background: var(--pm-subtle); }
.led-sheet-body { flex: 1; overflow-y: auto; padding: 1.25rem; }
.led-sheet-amt { display: flex; flex-direction: column; gap: .15rem; margin-bottom: .75rem; }
.led-sheet-amt-v { font-size: 1.85rem; font-weight: 650; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
.led-sheet-amt-c { font-size: .75rem; font-weight: 600; color: var(--pm-text-muted); }
.led-sheet-status { margin: 0 0 1.1rem; padding: .65rem .8rem; font-size: .8125rem; line-height: 1.45; background: var(--pm-subtle); border-radius: 10px; }
.led-dl { margin: 0 0 1.25rem; }
.led-dl-row { display: grid; grid-template-columns: 8.5rem minmax(0, 1fr); gap: .75rem; padding: .5rem 0; border-bottom: 1px solid var(--pm-line); }
.led-dl dt { font-size: .78rem; font-weight: 500; color: var(--pm-text-muted); }
.led-dl dd { margin: 0; font-size: .8125rem; color: var(--pm-text); overflow-wrap: anywhere; }
.led-svc { list-style: none; margin: 0; padding: 0; }
.led-svc li { display: flex; justify-content: space-between; gap: 1rem; padding: .45rem 0; font-size: .8125rem; color: var(--pm-text); border-bottom: 1px dashed var(--pm-line); }
.led-svc-p { font-variant-numeric: tabular-nums; color: var(--pm-text-soft); white-space: nowrap; }
.led-sheet-foot { display: flex; justify-content: flex-end; gap: .5rem; flex-wrap: wrap; padding: .9rem 1.25rem; border-top: 1px solid var(--pm-line); }
.led-sheet-foot[hidden] { display: none; }

/* Responsive */
@media (max-width: 1100px) {
    .led-summary { grid-template-columns: 1fr; }
    .led-methods { border-top: 1px solid var(--pm-line); }
}
@media (max-width: 1000px) {
    .led-c-staff { display: none; }
}
@media (max-width: 720px) {
    .led-c-details, .led-c-time { display: none; }
    .led-day-meta { float: none; display: flex; margin-top: .15rem; }
    .led-search { max-width: none; flex-basis: 100%; }
    .led-select { flex: 1 1 140px; }
    .led-top-actions { width: 100%; }
    .led-top-actions .led-btn { flex: 1; justify-content: center; }
    .led-kpi-value { font-size: 1.15rem; }
    .led-kpi--lead .led-kpi-value { font-size: 1.3rem; }
    .led-table td, .led-table thead th, .led-day th { padding-left: .75rem; padding-right: .75rem; }
}

@media (prefers-reduced-motion: reduce) {
    .led *, .led-sheet { transition: none !important; animation: none !important; }
}
</style>

<?= $this->endSection() ?>
