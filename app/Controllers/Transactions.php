<?php

namespace App\Controllers;

use App\Models\PaymentModel;
use App\Models\TransactionLedger;

/**
 * Transactions — the front-desk ledger.
 *
 * Shared by admin and receptionist (same pattern as Billing): the
 * route filters are the outer guard, checkAuth() re-checks the role.
 * Read-only; every action (refund, void, approve) stays on the page
 * that already owns it, and the ledger links there.
 */
class Transactions extends BaseController
{
    private const PER_PAGE = 25;

    private const PERIODS = ['today', 'yesterday', '7d', 'month', 'last_month', 'custom'];

    private function checkAuth()
    {
        if (!session()->get('is_logged_in')) {
            return redirect()->to(base_url('login'));
        }
        if (!in_array((string) session()->get('role'), ['admin', 'receptionist'], true)) {
            return redirect()->to(base_url('login'));
        }

        return null;
    }

    private function isAdmin(): bool
    {
        return session()->get('role') === 'admin';
    }

    /** Read and normalise the query string. */
    private function filters(): array
    {
        $get = fn(string $k) => trim((string) ($this->request->getGet($k) ?? ''));

        $period = $get('period');
        $from   = $get('from');
        $to     = $get('to');
        $isDate = fn(string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);

        // A hand-picked date wins over the preset.
        if (($isDate($from) || $isDate($to)) && $period !== 'custom' && !in_array($period, self::PERIODS, true)) {
            $period = 'custom';
        }
        if (!in_array($period, self::PERIODS, true)) {
            $period = 'month';
        }

        switch ($period) {
            case 'today':      $from = $to = date('Y-m-d'); break;
            case 'yesterday':  $from = $to = date('Y-m-d', strtotime('-1 day')); break;
            case '7d':         $from = date('Y-m-d', strtotime('-6 days')); $to = date('Y-m-d'); break;
            case 'month':      $from = date('Y-m-01'); $to = date('Y-m-d'); break;
            case 'last_month': $from = date('Y-m-01', strtotime('first day of last month'));
                               $to   = date('Y-m-t',  strtotime('first day of last month')); break;
            default:
                $from = $isDate($from) ? $from : '';
                $to   = $isDate($to)   ? $to   : '';
                if ($from && $to && $from > $to) {
                    [$from, $to] = [$to, $from];
                }
        }

        $kind = $get('kind');
        $mine = $get('mine') === '1';

        return [
            'period' => $period,
            'from'   => $from,
            'to'     => $to,
            'kind'   => in_array($kind, TransactionLedger::KINDS, true) ? $kind : 'all',
            'method' => '', // the front desk is cash-only; no method filter
            'staff'  => $mine ? (int) PaymentModel::currentStaffId() : (int) $get('staff'),
            'mine'   => $mine,
            'q'      => mb_substr($get('q'), 0, 80),
        ];
    }

    public function index()
    {
        if ($r = $this->checkAuth()) return $r;

        $ledger  = new TransactionLedger();
        $f       = $this->filters();
        $total   = $ledger->count($f);
        $pages   = max(1, (int) ceil($total / self::PER_PAGE));
        $page    = min($pages, max(1, (int) ($this->request->getGet('page') ?? 1)));
        $isAdmin = $this->isAdmin();
        $prefix  = $isAdmin ? 'admin' : 'receptionist';

        return view('Transactions/index', [
            'layout'      => $isAdmin ? 'Layouts/AdminLayout' : 'Layouts/ReceptionistLayout',
            'section'     => $isAdmin ? 'adminContent' : 'receptionistContent',
            'prefix'      => $prefix,
            'isAdminUser' => $isAdmin,
            'meId'        => (int) PaymentModel::currentStaffId(),
            'filters'     => $f,
            'rows'        => $ledger->rows($f, self::PER_PAGE, $page),
            'total'       => $total,
            'page'        => $page,
            'totalPages'  => $pages,
            'perPage'     => self::PER_PAGE,
            'counts'      => $ledger->countsByKind($f),
            'summary'     => $ledger->summary($f),
            'dayTotals'   => $ledger->dayTotals($f),
            'staffList'   => $ledger->staffOptions(),
            'pendingRefunds' => $ledger->pendingRefundRequests($isAdmin ? null : (int) PaymentModel::currentStaffId()),
        ]);
    }

    /** Printable A4 ledger on the clinic letterhead (Reports paper system). */
    public function printLedger()
    {
        if ($r = $this->checkAuth()) return $r;

        $ledger  = new TransactionLedger();
        $f       = $this->filters();
        $isAdmin = $this->isAdmin();
        $prefix  = $isAdmin ? 'admin' : 'receptionist';

        $staffName = '';
        if ($f['staff']) {
            foreach ($ledger->staffOptions() as $s) {
                if ((int) $s['id'] === (int) $f['staff']) { $staffName = $s['full_name']; break; }
            }
        }

        $from = $f['from'] ?: date('Y-m-d');
        $to   = $f['to']   ?: date('Y-m-d');
        $qs   = (string) $this->request->getUri()->getQuery();

        return view('Transactions/print', [
            'clinic'       => config('Clinic')->toArray(),
            'filters'      => $f,
            'rows'         => $ledger->rows($f, 0),
            'summary'      => $ledger->summary($f),
            'dayTotals'    => $ledger->dayTotals($f),
            'staffName'    => $staffName,
            'preparedBy'   => PaymentModel::currentCashierName(),
            'preparedRole' => $isAdmin ? 'Clinic Administrator' : 'Front Desk / Cashier',
            'reportNo'     => 'TL-' . date('ymd', strtotime($from)) . ($from !== $to ? '-' . date('ymd', strtotime($to)) : ''),
            'backUrl'      => base_url($prefix . '/transactions') . ($qs !== '' ? '?' . $qs : ''),
        ]);
    }

    /** CSV of every row matching the current filters. */
    public function export()
    {
        if ($r = $this->checkAuth()) return $r;

        $f    = $this->filters();
        $rows = (new TransactionLedger())->rows($f, 0);

        $labels = [
            'payment' => 'Payment', 'refund' => 'Refund', 'refund_request' => 'Refund requested',
            'invoice' => 'Invoice issued', 'void' => 'Invoice voided',
        ];

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8 (₱, ñ) correctly with a BOM
        fputcsv($out, ['Date', 'Time', 'Type', 'Reference', 'Invoice', 'Patient', 'Patient code',
                       'Department', 'Cash in', 'Cash out', 'Billed', 'Handled by', 'Note']);

        foreach ($rows as $t) {
            $ts   = strtotime((string) $t['occurred_at']);
            $amt  = number_format((float) $t['amount'], 2, '.', '');
            $kind = $t['kind'];
            fputcsv($out, [
                date('Y-m-d', $ts),
                date('H:i', $ts),
                $labels[$kind] ?? $kind,
                $t['ref'],
                $t['invoice_no'],
                $t['patient_name'],
                $t['patient_code'],
                $t['request_type'] === 'xray' ? 'X-ray' : ($t['request_type'] === 'lab' ? 'Laboratory' : ''),
                $kind === 'payment' ? $amt : '',
                $kind === 'refund' ? $amt : '',
                $kind === 'invoice' ? $amt : '',
                $t['staff'],
                $t['note'],
            ]);
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        $name = 'polymedic-transactions_' . ($f['from'] ?: 'start') . '_to_' . ($f['to'] ?: date('Y-m-d')) . '.csv';

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody($csv);
    }
}
