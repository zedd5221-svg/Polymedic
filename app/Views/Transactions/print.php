<?php
/*
 * Transaction Ledger — printable A4 document (admin + receptionist).
 * Built on the shared report paper (Reports/_paper_*.php): letterhead,
 * running page footer, certification and signature block.
 * Data: Transactions::printLedger().
 *
 * @var array $clinic @var array $filters @var array $rows @var array $summary
 * @var string $staffName @var string $preparedBy @var string $preparedRole
 * @var string $reportNo @var string $backUrl
 */

$fmtRange = function (string $f, string $t): string {
    if (!$f && !$t) return 'All dates';
    $f = $f ?: $t; $t = $t ?: $f;
    $a = strtotime($f); $b = strtotime($t);
    if ($f === $t) return date('F j, Y', $a);
    if (date('Y-m', $a) === date('Y-m', $b)) return date('F j', $a) . '–' . date('j, Y', $b);
    if (date('Y', $a) === date('Y', $b))     return date('F j', $a) . ' – ' . date('F j, Y', $b);
    return date('F j, Y', $a) . ' – ' . date('F j, Y', $b);
};
$periodLabel = $fmtRange($filters['from'], $filters['to']);

$typeLabels = [
    'all' => 'All entries', 'payment' => 'Payments only', 'refund' => 'Refunds only',
    'refund_request' => 'Refund requests only', 'invoice' => 'Invoices only', 'void' => 'Voided invoices only',
];
$rowType = [
    'payment' => 'Payment', 'refund' => 'Refund', 'refund_request' => 'Refund req.',
    'invoice' => 'Invoice', 'void' => 'Void',
];

$coverage = $staffName !== '' ? $staffName : 'All cashiers';
$shown    = $typeLabels[$filters['kind']] ?? 'All entries';
if ($filters['q'] !== '') $shown .= ' · “' . $filters['q'] . '”';

$paper = [
    'kind'      => 'Cashier record',
    'title'     => 'Transaction Ledger',
    'no'        => $reportNo,
    'meta'      => [
        'Reporting period' => $periodLabel,
        'Coverage'         => $coverage,
        'Entries shown'    => $shown,
        'Date prepared'    => date('F j, Y · g:i A'),
    ],
    'unit'      => 'Front Desk · Billing and Collections',
    'conf'      => 'Confidential · For internal use only · Amounts in Philippine Peso (PHP)',
    'backUrl'   => $backUrl,
    'backLabel' => 'Back to transactions',
    'pageTitle' => 'Transaction Ledger ' . $reportNo,
];
include APPPATH . 'Views/Reports/_paper_top.php';

// ── Figures ─────────────────────────────────────────────────────
$s        = $summary;
$cashIn   = (float) ($s['methods']['cash']['in']  ?? 0);
$cashOut  = (float) ($s['methods']['cash']['out'] ?? 0);
$cashNet  = $cashIn - $cashOut;
$otherIn  = $s['collected'] - $cashIn;
$otherOut = $s['refunded']  - $cashOut;
$tendered = $cashIn + (float) $s['change'];

// Register totals, built from the rows actually printed
$groups = [];
$tot    = ['in' => 0.0, 'out' => 0.0, 'bill' => 0.0, 'n' => 0];
foreach ($rows as $t) {
    $day = date('Y-m-d', strtotime((string) $t['occurred_at']));
    $groups[$day]['rows'][] = $t;
    $groups[$day]['in']   = ($groups[$day]['in']   ?? 0) + ($t['kind'] === 'payment' ? (float) $t['amount'] : 0);
    $groups[$day]['out']  = ($groups[$day]['out']  ?? 0) + ($t['kind'] === 'refund'  ? (float) $t['amount'] : 0);
    $groups[$day]['bill'] = ($groups[$day]['bill'] ?? 0)
        + ($t['kind'] === 'invoice' ? (float) $t['amount'] : ($t['kind'] === 'void' ? -(float) $t['amount'] : 0));
}
foreach ($groups as $g) {
    $tot['in'] += $g['in']; $tot['out'] += $g['out']; $tot['bill'] += $g['bill']; $tot['n'] += count($g['rows']);
}
?>

    <!-- ===== 1. SUMMARY ===== -->
    <section>
        <h2><span class="num">1</span> Summary <small><?= esc($periodLabel) ?></small></h2>
        <dl class="figs">
            <div class="fig"><dt>Collected</dt><dd><?= $peso($s['collected']) ?></dd><span class="vs"><?= number_format($s['collected_n']) ?> official receipt<?= $s['collected_n'] === 1 ? '' : 's' ?></span></div>
            <div class="fig"><dt>Refunded</dt><dd><?= $amt(-$s['refunded'], true) ?></dd><span class="vs"><?= number_format($s['refunded_n']) ?> refund<?= $s['refunded_n'] === 1 ? '' : 's' ?><?= $s['pending_n'] ? ' · ' . $s['pending_n'] . ' pending' : '' ?></span></div>
            <div class="fig"><dt>Net collected</dt><dd><?= $peso($s['net']) ?></dd><span class="vs">collected less refunds</span></div>
            <div class="fig"><dt>Billed</dt><dd><?= $peso($s['billed']) ?></dd><span class="vs"><?= number_format($s['billed_n']) ?> invoice<?= $s['billed_n'] === 1 ? '' : 's' ?><?= $s['voided_n'] ? ' · ' . $s['voided_n'] . ' voided' : '' ?></span></div>
        </dl>
    </section>

    <!-- ===== 2. CASH RECONCILIATION ===== -->
    <section>
        <h2><span class="num">2</span> Cash Reconciliation <small><?= esc($coverage) ?></small></h2>
        <div class="two">
            <div class="box">
                <h3>Per system record</h3>
                <dl>
                    <div><dt>Cash received</dt><dd><?= $amt($cashIn) ?></dd></div>
                    <div><dt>Less: cash refunded</dt><dd><?= $amt(-$cashOut) ?></dd></div>
                    <div class="t"><dt>Cash that should be on hand</dt><dd><?= $amt($cashNet, true) ?></dd></div>
                </dl>
                <dl style="margin-top:8px">
                    <div class="muted"><dt>Memo: cash tendered by patients</dt><dd><?= $amt($tendered) ?></dd></div>
                    <div class="muted"><dt>Memo: change returned</dt><dd><?= $amt($s['change']) ?></dd></div>
                    <?php if (abs($otherIn) > 0.004 || abs($otherOut) > 0.004): ?>
                        <div class="muted"><dt>Memo: non-cash receipts on record</dt><dd><?= $amt($otherIn - $otherOut) ?></dd></div>
                    <?php endif; ?>
                </dl>
            </div>
            <div class="box">
                <h3>Physical cash count</h3>
                <dl>
                    <div><dt>Cash counted in drawer</dt><span class="blank"></span></div>
                    <div><dt>Less: opening float</dt><span class="blank"></span></div>
                    <div><dt>Net cash counted</dt><span class="blank"></span></div>
                    <div class="t"><dt>Over / (short)</dt><span class="blank"></span></div>
                </dl>
                <p class="note">Count the drawer before signing. Net cash counted should equal the system figure of <?= $peso($cashNet) ?>.</p>
            </div>
        </div>
    </section>

    <!-- ===== 3. REGISTER ===== -->
    <section class="long">
        <h2><span class="num">3</span> Transaction Register <small><?= number_format($tot['n']) ?> entr<?= $tot['n'] === 1 ? 'y' : 'ies' ?></small></h2>
        <div class="scroll">
        <table class="dense register">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Reference</th>
                    <th>Type</th>
                    <th>Patient</th>
                    <th>Handled by</th>
                    <th class="r">Cash in</th>
                    <th class="r">Cash out</th>
                    <th class="r">Billed</th>
                </tr>
            </thead>
            <?php if (!$groups): ?>
                <tbody><tr><td colspan="8" class="muted">No transactions in this period.</td></tr></tbody>
            <?php endif; ?>
            <?php foreach ($groups as $day => $g): ?>
                <tbody>
                    <tr class="group"><td colspan="8"><?= date('l, F j, Y', strtotime($day)) ?></td></tr>
                    <?php foreach ($g['rows'] as $t):
                        $k = $t['kind']; $a = (float) $t['amount']; ?>
                        <tr<?= $k === 'refund_request' ? ' class="muted"' : '' ?>>
                            <td class="nowrap"><?= date('g:i A', strtotime((string) $t['occurred_at'])) ?></td>
                            <td class="mono"><?= esc($t['ref']) ?><?php if ($t['invoice_no'] && !in_array($k, ['invoice', 'void'], true)): ?><br><span class="muted"><?= esc($t['invoice_no']) ?></span><?php endif; ?></td>
                            <td class="nowrap"><?= $rowType[$k] ?><?php if ($k === 'payment' && $t['src_status'] === 'refunded'): ?> <span class="tag">Refunded</span><?php endif; ?><?php if ($k === 'refund_request'): ?> <span class="tag">Pending</span><?php endif; ?></td>
                            <td><?= esc($t['patient_name']) ?><?php if ($t['patient_code']): ?><br><span class="muted"><?= esc($t['patient_code']) ?></span><?php endif; ?></td>
                            <td class="nowrap"><?= esc($t['staff'] ?: '—') ?></td>
                            <td class="r"><?= $k === 'payment' ? $amt($a) : '–' ?></td>
                            <td class="r"><?= $k === 'refund' ? $amt(-$a) : ($k === 'refund_request' ? '<span class="muted">(' . number_format($a, 2) . ')*</span>' : '–') ?></td>
                            <td class="r"><?= $k === 'invoice' ? $amt($a) : ($k === 'void' ? $amt(-$a) : '–') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="sub">
                        <td colspan="5">Total for <?= date('M j', strtotime($day)) ?> · <?= count($g['rows']) ?> entr<?= count($g['rows']) === 1 ? 'y' : 'ies' ?></td>
                        <td class="r"><?= $amt($g['in']) ?></td>
                        <td class="r"><?= $amt(-$g['out']) ?></td>
                        <td class="r"><?= $amt($g['bill']) ?></td>
                    </tr>
                </tbody>
            <?php endforeach; ?>
            <tfoot>
                <tr>
                    <td colspan="5">Period total</td>
                    <td class="r"><?= $amt($tot['in'], true) ?></td>
                    <td class="r"><?= $amt(-$tot['out'], true) ?></td>
                    <td class="r"><?= $amt($tot['bill'], true) ?></td>
                </tr>
            </tfoot>
        </table>
        </div>
        <ol class="notes" style="margin-top:8px">
            <li>Amounts in parentheses are deductions: refunds paid out and invoices voided.</li>
            <li>Billed amounts are charges to patients, not cash. A refunded payment is listed on the day it was paid and again on the day the refund was released.</li>
            <?php if ($s['pending_n']): ?><li>* Refund requests awaiting administrator approval. No cash has left the drawer for these.</li><?php endif; ?>
        </ol>
    </section>

<?php
$paper['cert'] = 'I hereby certify that the foregoing is a true and correct record of all transactions handled by '
    . esc($coverage === 'All cashiers' ? 'the front desk of ' . $clinic['name'] : $coverage)
    . ' for the period ' . esc($periodLabel) . ', as recorded in the clinic information system, and that cash of <b>'
    . esc($peso($cashNet)) . '</b> has been counted and turned over in full.';
$paper['signs'] = [
    [$preparedBy, 'Prepared by', $preparedRole],
    ['', 'Counted and checked by', 'Billing Supervisor'],
    ['', 'Approved by', 'Clinic Administrator'],
];
$paper['endnote'] = 'Not valid as an official receipt';
include APPPATH . 'Views/Reports/_paper_signoff.php';
?>

<style>
    /* Register: day blocks stay readable across page breaks */
    table.register td { vertical-align:top; }
    table.register .mono br + .muted { font-family:var(--sans); font-size:7.5pt; }
    table.register tbody { break-inside:auto; }
    table.register tr.group td { font-family:var(--serif); font-size:9.5pt; padding-top:9px; border-bottom:1px solid var(--rule); }
    table.register tr.sub td { font-size:8.5pt; padding-bottom:4px; }
</style>

<?php include APPPATH . 'Views/Reports/_paper_end.php'; ?>
