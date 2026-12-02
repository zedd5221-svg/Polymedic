<?php

namespace App\Models;

/**
 * TransactionLedger
 * =================
 *
 * A read-only, chronological ledger of every money event at the front
 * desk, built on the fly from the two tables that already record them:
 *
 *   kind            source                        when                         cash effect
 *   --------------  ----------------------------  ---------------------------  -----------
 *   payment         payments (paid or refunded)   payment_date                 + amount
 *   refund          payments (refunded)           refund_reviewed_at           - amount
 *   refund_request  payments (refund pending)     refund_requested_at          none yet
 *   invoice         invoices                      created_at                   none (billed)
 *   void            invoices (void)               voided_at                    none
 *
 * Nothing is stored twice: a refunded payment shows as its original
 * payment AND as a separate refund on the day the money went back, which
 * is how a cashier's drawer and a bank statement read.
 */
class TransactionLedger
{
    public const KINDS = ['payment', 'refund', 'refund_request', 'invoice', 'void'];

    public const METHODS = ['cash', 'gcash', 'card', 'paymaya', 'insurance'];

    /** Kinds that move money; everything else is a record only. */
    public const CASH_KINDS = ['payment', 'refund'];

    private $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    // -----------------------------------------------------------------
    // SOURCE
    // -----------------------------------------------------------------

    private function unionSql(): string
    {
        return "
            SELECT 'payment' AS kind, p.id AS src_id, p.payment_date AS occurred_at,
                   p.reference_number AS ref, p.invoice_id, i.invoice_no,
                   p.patient_name, p.patient_code, p.request_type,
                   p.payment_method AS method, p.amount_paid AS amount,
                   p.received_by AS staff, p.received_by_id AS staff_id,
                   p.reference_no AS ext_ref, p.change_amount, p.notes AS note,
                   p.services, p.payment_status AS src_status,
                   p.refund_reviewed_at AS related_at
            FROM payments p
            LEFT JOIN invoices i ON i.id = p.invoice_id
            WHERE p.payment_status IN ('paid', 'refunded')

            UNION ALL

            SELECT 'refund', p.id, COALESCE(p.refund_reviewed_at, p.voided_at, p.updated_at),
                   p.reference_number, p.invoice_id, i.invoice_no,
                   p.patient_name, p.patient_code, p.request_type,
                   p.payment_method, p.amount_paid,
                   COALESCE(p.refund_reviewed_by, p.voided_by), p.refund_reviewed_by_id,
                   p.reference_no, NULL, COALESCE(p.refund_reason, p.void_reason),
                   p.services, p.payment_status,
                   p.refund_requested_at
            FROM payments p
            LEFT JOIN invoices i ON i.id = p.invoice_id
            WHERE p.payment_status = 'refunded'

            UNION ALL

            SELECT 'refund_request', p.id, p.refund_requested_at,
                   p.reference_number, p.invoice_id, i.invoice_no,
                   p.patient_name, p.patient_code, p.request_type,
                   p.payment_method, p.amount_paid,
                   p.refund_requested_by, p.refund_requested_by_id,
                   p.reference_no, NULL, p.refund_reason,
                   p.services, p.refund_status,
                   NULL
            FROM payments p
            LEFT JOIN invoices i ON i.id = p.invoice_id
            WHERE p.refund_status = 'pending' AND p.refund_requested_at IS NOT NULL

            UNION ALL

            SELECT 'invoice', i.id, i.created_at,
                   i.invoice_no, i.id, i.invoice_no,
                   i.patient_name, i.patient_code, i.request_type,
                   NULL, i.total,
                   i.created_by, i.created_by_id,
                   NULL, NULL, i.discount_reason,
                   NULL, i.status,
                   NULL
            FROM invoices i
            WHERE i.created_at IS NOT NULL

            UNION ALL

            SELECT 'void', i.id, i.voided_at,
                   i.invoice_no, i.id, i.invoice_no,
                   i.patient_name, i.patient_code, i.request_type,
                   NULL, i.total,
                   i.voided_by, NULL,
                   NULL, NULL, i.void_reason,
                   NULL, i.status,
                   i.created_at
            FROM invoices i
            WHERE i.status = 'void' AND i.voided_at IS NOT NULL
        ";
    }

    /**
     * WHERE clause over the union.
     *
     * $skip lets the summary and tab counts reuse every filter except
     * the one they break down by (kind, or kind + method).
     */
    private function where(array $f, array $skip = []): string
    {
        $db    = $this->db;
        $parts = [];

        if (!empty($f['from'])) {
            $parts[] = 't.occurred_at >= ' . $db->escape($f['from'] . ' 00:00:00');
        }
        if (!empty($f['to'])) {
            $parts[] = 't.occurred_at <= ' . $db->escape($f['to'] . ' 23:59:59');
        }
        if (!in_array('kind', $skip, true) && !empty($f['kind']) && $f['kind'] !== 'all') {
            $parts[] = 't.kind = ' . $db->escape($f['kind']);
        }
        if (!in_array('method', $skip, true) && !empty($f['method'])) {
            $parts[] = 't.method = ' . $db->escape($f['method']);
        }
        if (!empty($f['staff'])) {
            $parts[] = 't.staff_id = ' . (int) $f['staff'];
        }
        if (($f['q'] ?? '') !== '') {
            $like = $db->escape('%' . $db->escapeLikeString($f['q']) . '%');
            $parts[] = "(t.ref LIKE {$like} ESCAPE '!' OR t.invoice_no LIKE {$like} ESCAPE '!' OR t.patient_name LIKE {$like} ESCAPE '!'"
                     . " OR t.patient_code LIKE {$like} ESCAPE '!' OR t.ext_ref LIKE {$like} ESCAPE '!')";
        }

        return $parts ? 'WHERE ' . implode(' AND ', $parts) : '';
    }

    // -----------------------------------------------------------------
    // QUERIES
    // -----------------------------------------------------------------

    /** One page of ledger rows, newest first. $perPage = 0 returns all. */
    public function rows(array $f, int $perPage = 25, int $page = 1): array
    {
        $sql = 'SELECT t.* FROM (' . $this->unionSql() . ') t ' . $this->where($f)
             . " ORDER BY t.occurred_at DESC, FIELD(t.kind, 'refund', 'void', 'refund_request', 'payment', 'invoice'), t.src_id DESC";

        if ($perPage > 0) {
            $sql .= ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);
        }

        return $this->db->query($sql)->getResultArray();
    }

    public function count(array $f): int
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS n FROM (' . $this->unionSql() . ') t ' . $this->where($f)
        )->getRowArray();

        return (int) ($row['n'] ?? 0);
    }

    /** Row count per kind for the tabs (ignores the kind filter). */
    public function countsByKind(array $f): array
    {
        $rows = $this->db->query(
            'SELECT t.kind, COUNT(*) AS n FROM (' . $this->unionSql() . ') t '
            . $this->where($f, ['kind']) . ' GROUP BY t.kind'
        )->getResultArray();

        $out = array_fill_keys(self::KINDS, 0);
        foreach ($rows as $r) {
            $out[$r['kind']] = (int) $r['n'];
        }
        $out['all'] = array_sum($out);

        return $out;
    }

    /**
     * Period totals. Ignores the kind and method filters so the
     * numbers stay put while the user flips tabs.
     */
    public function summary(array $f): array
    {
        $rows = $this->db->query(
            'SELECT t.kind, t.method, COUNT(*) AS n, COALESCE(SUM(t.amount), 0) AS amt, '
            . 'COALESCE(SUM(t.change_amount), 0) AS chg FROM (' . $this->unionSql() . ') t '
            . $this->where($f, ['kind', 'method']) . ' GROUP BY t.kind, t.method'
        )->getResultArray();

        $s = [
            'collected' => 0.0, 'collected_n' => 0,
            'refunded'  => 0.0, 'refunded_n'  => 0,
            'billed'    => 0.0, 'billed_n'    => 0,
            'voided_n'  => 0,
            'pending'   => 0.0, 'pending_n'   => 0,
            'change'    => 0.0,
            'methods'   => array_fill_keys(self::METHODS, ['in' => 0.0, 'out' => 0.0, 'n' => 0]),
        ];

        foreach ($rows as $r) {
            $amt    = (float) $r['amt'];
            $n      = (int) $r['n'];
            $method = (string) ($r['method'] ?? '');

            switch ($r['kind']) {
                case 'payment':
                    $s['collected']   += $amt;
                    $s['collected_n'] += $n;
                    $s['change']      += (float) $r['chg'];
                    if (isset($s['methods'][$method])) {
                        $s['methods'][$method]['in'] += $amt;
                        $s['methods'][$method]['n']  += $n;
                    }
                    break;
                case 'refund':
                    $s['refunded']   += $amt;
                    $s['refunded_n'] += $n;
                    if (isset($s['methods'][$method])) {
                        $s['methods'][$method]['out'] += $amt;
                    }
                    break;
                case 'invoice':
                    $s['billed']   += $amt;
                    $s['billed_n'] += $n;
                    break;
                case 'void':
                    $s['voided_n'] += $n;
                    break;
                case 'refund_request':
                    $s['pending']   += $amt;
                    $s['pending_n'] += $n;
                    break;
            }
        }

        $s['net'] = $s['collected'] - $s['refunded'];

        return $s;
    }

    /** Per-day net cash and row count for the day headers. */
    public function dayTotals(array $f): array
    {
        $rows = $this->db->query(
            "SELECT DATE(t.occurred_at) AS d, COUNT(*) AS n,
                    COALESCE(SUM(CASE t.kind WHEN 'payment' THEN t.amount
                                             WHEN 'refund'  THEN -t.amount ELSE 0 END), 0) AS net
             FROM (" . $this->unionSql() . ') t ' . $this->where($f) . ' GROUP BY DATE(t.occurred_at)'
        )->getResultArray();

        $out = [];
        foreach ($rows as $r) {
            $out[$r['d']] = ['n' => (int) $r['n'], 'net' => (float) $r['net']];
        }

        return $out;
    }

    /** Refund requests still waiting on an administrator (all time). */
    public function pendingRefundRequests(?int $staffId = null): int
    {
        $b = $this->db->table('payments')->where('refund_status', 'pending');
        if ($staffId) {
            $b->where('refund_requested_by_id', $staffId);
        }

        return (int) $b->countAllResults();
    }

    /** Staff who have handled money, for the "Handled by" filter. */
    public function staffOptions(): array
    {
        return $this->db->table('users')
            ->select('id, full_name, role')
            ->whereIn('role', ['admin', 'receptionist'])
            ->orderBy('full_name')
            ->get()->getResultArray();
    }
}
