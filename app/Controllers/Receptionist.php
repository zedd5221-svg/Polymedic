<?php

namespace App\Controllers;

use App\Libraries\PatientName;
use App\Models\AppointmentModel;
use App\Models\DiagnosticRequestModel;
use App\Models\NotificationModel;
use App\Models\ServiceModel;
use App\Models\PatientModel;
use App\Models\PaymentModel;
use App\Models\AvailabilityModel;
use App\Models\InvoiceModel;
use App\Models\UserModel;
use App\Controllers\Concerns\BuildsRevenueReport;
use App\Controllers\Concerns\HandlesDiagnosticRequests;

class Receptionist extends BaseController
{
    use HandlesDiagnosticRequests;
    use BuildsRevenueReport;

    // The 'auth:receptionist' route filter is the real guard; this is
    // a second check in case a route is ever registered without it.
    private function checkAuth()
    {
        if (!session()->get('is_logged_in')) {
            return redirect()->to(base_url('login'));
        }

        if (session()->get('role') !== 'receptionist') {
            return redirect()->to((new NotificationModel())->dashboardFor(session()->get('role')));
        }
        return null;
    }

    public function dashboard()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $appointmentModel = new AppointmentModel();
        $today            = date('Y-m-d');

        $data['today_appointments'] = $appointmentModel
            ->where('appointment_date', $today)
            ->orderBy('appointment_time', 'ASC')
            ->findAll();

        $data['pending_appointments'] = $appointmentModel
            ->where('status', 'pending')
            ->countAllResults();

        // Patients checked in today (approval records the arrival time).
        $data['today_arrived'] = $appointmentModel
            ->where('DATE(arrival_time)', $today)
            ->countAllResults();

        // Requests waiting for the front desk to start (and charge) them.
        $data['pending_diagnostic'] = (new DiagnosticRequestModel())
            ->where('status', DiagnosticRequestModel::STATUS_PENDING)
            ->countAllResults();

        // Invoices that still carry a balance.
        $data['unpaid_bills'] = (new InvoiceModel())
            ->whereIn('status', [InvoiceModel::STATUS_UNPAID, InvoiceModel::STATUS_PARTIAL])
            ->countAllResults();

        // Sum amount_paid (money collected) instead of total_amount (invoice total).
        $data['today_collections'] = $this->collectedBetween($today, $today);

        $data['total_patients'] = count($this->collectPatients());

        $data['weekly_appointments'] = $this->getWeeklyAppointmentData();
        // Rolling 7 days ending today, so the labels cannot be a fixed Mon-Sun.
        $data['weekly_labels'] = array_map(static fn($i) => date('D', strtotime("-$i days")), range(6, 0));
        $data['appointment_calendar'] = $this->getAppointmentCalendar();

        $serviceData = $this->getServiceDistributionData();
        $data['service_labels'] = $serviceData['labels'];
        $data['service_counts'] = $serviceData['counts'];

        $data['kpiTrends'] = $this->getKpiTrends(14, (int) $data['total_patients']);

        return view('Receptionist/dashboard', $data);
    }

    private function getKpiTrends(int $days, int $totalPatients): array
    {
        $db    = db_connect();
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $end   = date('Y-m-d');

        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
        }

        $series = function (string $table, string $dateExpr, string $valueExpr, array $where = []) use ($db, $dates, $start, $end) {
            $b = $db->table($table)
                ->select("$dateExpr AS d, $valueExpr AS v", false)
                ->where("$dateExpr >=", $start)
                ->where("$dateExpr <=", $end);
            foreach ($where as $col => $val) {
                is_array($val) ? $b->whereIn($col, $val) : $b->where($col, $val);
            }
            $rows = $b->groupBy('d')->get()->getResultArray();

            $map = [];
            foreach ($rows as $r) {
                $map[$r['d']] = (float) $r['v'];
            }
            return array_map(fn($d) => $map[$d] ?? 0, $dates);
        };

        $newPatients = $series('patients', 'DATE(created_at)', 'COUNT(*)');
        $patients    = [];
        $running     = $totalPatients - array_sum($newPatients);
        foreach ($newPatients as $n) {
            $running    += $n;
            $patients[]  = $running;
        }

        return [
            'dates'       => $dates,
            'patients'    => $patients,
            'today'       => $series('appointments', 'appointment_date', 'COUNT(*)'),
            'pending'     => $series('appointments', 'DATE(created_at)', 'COUNT(*)', ['status' => 'pending']),
            'arrived'     => $series('appointments', 'DATE(arrival_time)', 'COUNT(*)'),
            'diagnostics' => $series('diagnostic_requests', 'DATE(created_at)', 'COUNT(*)', ['status' => 'pending']),
            'unpaid'      => $series('invoices', 'DATE(created_at)', 'COUNT(*)', ['status' => ['unpaid', 'partial']]),
            'collections' => $this->getCollectionsSeries($dates),
        ];
    }

    private function getCollectionsSeries(array $dates): array
    {
        if (empty($dates)) { return []; }

        $db    = db_connect();
        $start = $dates[0];
        $end   = end($dates);

        $rows = $db->table('payments')
            ->select('DATE(payment_date) AS d, SUM(amount_paid) AS v', false)
            ->where('payment_status', 'paid')
            ->where('DATE(payment_date) >=', $start)
            ->where('DATE(payment_date) <=', $end)
            ->groupBy('d')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $r) {
            $map[$r['d']] = (float) $r['v'];
        }

        return array_map(fn($d) => $map[$d] ?? 0, $dates);
    }

    /* ============================================================
       PATIENTS KPI TRENDS
       ============================================================
       14-day daily series feeding the KPI sparklines on the
       receptionist Patients page.
       Shape: ['total' => [...], 'online' => [...], 'walkin' => [...]]
       ============================================================ */
    private function getPatientsKpiTrends(int $days = 14): array
    {
        $db    = db_connect();
        $end   = date('Y-m-d');
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
        }

        $series = function (string $sql, array $bind) use ($db, $dates): array {
            try {
                $rows = $db->query($sql, $bind)->getResultArray();
                $map  = [];
                foreach ($rows as $r) {
                    $map[$r['d']] = (float) ($r['v'] ?? 0);
                }
                return array_map(fn($d) => $map[$d] ?? 0.0, $dates);
            } catch (\Throwable $e) {
                log_message('warning', 'Receptionist::getPatientsKpiTrends query failed: ' . $e->getMessage());
                return array_fill(0, count($dates), 0.0);
            }
        };

        // New patient registrations per day (any source).
        $total = $series("
            SELECT DATE(created_at) AS d, COUNT(*) AS v
            FROM patients
            WHERE DATE(created_at) BETWEEN ? AND ?
            GROUP BY d
        ", [$start, $end]);

        // Online signups.
        $online = $series("
            SELECT DATE(created_at) AS d, COUNT(*) AS v
            FROM patients
            WHERE LOWER(source) LIKE 'online%'
              AND DATE(created_at) BETWEEN ? AND ?
            GROUP BY d
        ", [$start, $end]);

        // Walk-in signups (accepts 'walk-in', 'walkin', and similar spellings).
        $walkin = $series("
            SELECT DATE(created_at) AS d, COUNT(*) AS v
            FROM patients
            WHERE (
                LOWER(source) LIKE 'walk%-in%'
                OR LOWER(source) LIKE 'walkin%'
            )
              AND DATE(created_at) BETWEEN ? AND ?
            GROUP BY d
        ", [$start, $end]);

        return [
            'total'  => $total,
            'online' => $online,
            'walkin' => $walkin,
        ];
    }

    /* ============================================================
       PAYMENTS KPI TRENDS
       ============================================================
       14-day daily series feeding the KPI sparklines on the
       receptionist Payments page.
       Shape: ['today' => [...], 'count' => [...], 'patients' => [...], 'monthly' => [...]]
       ============================================================ */
    private function getPaymentsKpiTrends(int $days = 14): array
    {
        $db    = db_connect();
        $end   = date('Y-m-d');
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
        }

        $series = function (string $sql, array $bind) use ($db, $dates): array {
            try {
                $rows = $db->query($sql, $bind)->getResultArray();
                $map  = [];
                foreach ($rows as $r) {
                    $map[$r['d']] = (float) ($r['v'] ?? 0);
                }
                return array_map(fn($d) => $map[$d] ?? 0.0, $dates);
            } catch (\Throwable $e) {
                log_message('warning', 'Receptionist::getPaymentsKpiTrends query failed: ' . $e->getMessage());
                return array_fill(0, count($dates), 0.0);
            }
        };

        $today = $series("
            SELECT DATE(payment_date) AS d, SUM(amount_paid) AS v
            FROM payments
            WHERE payment_status = 'paid'
              AND DATE(payment_date) BETWEEN ? AND ?
            GROUP BY d
        ", [$start, $end]);

        $count = $series("
            SELECT DATE(payment_date) AS d, COUNT(*) AS v
            FROM payments
            WHERE payment_status = 'paid'
              AND DATE(payment_date) BETWEEN ? AND ?
            GROUP BY d
        ", [$start, $end]);

        $patients = $series("
            SELECT DATE(payment_date) AS d, COUNT(DISTINCT patient_code) AS v
            FROM payments
            WHERE payment_status = 'paid'
              AND patient_code IS NOT NULL
              AND patient_code <> ''
              AND patient_code <> 'N/A'
              AND DATE(payment_date) BETWEEN ? AND ?
            GROUP BY d
        ", [$start, $end]);

        $monthStart = date('Y-m-01');
        $monthDaily = $series("
            SELECT DATE(payment_date) AS d, SUM(amount_paid) AS v
            FROM payments
            WHERE payment_status = 'paid'
              AND DATE(payment_date) BETWEEN ? AND ?
            GROUP BY d
        ", [$monthStart, $end]);

        $monthMap = [];
        foreach ($dates as $i => $d) {
            $monthMap[$d] = $monthDaily[$i] ?? 0.0;
        }
        $running = 0.0;
        $cursor  = $monthStart;
        $sumLookup = [];
        while ($cursor <= $end) {
            $running += $monthMap[$cursor] ?? 0.0;
            $sumLookup[$cursor] = $running;
            $cursor = date('Y-m-d', strtotime($cursor . ' +1 day'));
        }
        $monthly = [];
        foreach ($dates as $d) {
            $monthly[] = $sumLookup[$d] ?? 0.0;
        }

        return [
            'today'    => $today,
            'count'    => $count,
            'patients' => $patients,
            'monthly'  => $monthly,
        ];
    }

    public function appointments()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            $model = new AppointmentModel();
            $model->checkLateAppointments();

            $data = $this->appointmentStatusCounts();
            $services = new ServiceModel();
            $data['labServices']  = $services->getServicesByCategory('laboratory');
            $data['xrayServices'] = $services->getServicesByCategory('xray');
            $data['appointments'] = $model->orderBy('appointment_date', 'DESC')
                                          ->orderBy('appointment_time', 'ASC')
                                          ->findAll();
            // Time-slot filter options follow the clinic hours set in Availability.
            $data['slotTimes'] = (new AvailabilityModel())->generateSlotTimes();

            return view('Receptionist/appointments', $data);
        } catch (\Throwable $e) {
            log_message('error', 'Appointments error: ' . $e->getMessage());
            return redirect()->to(base_url('receptionist/dashboard'))
                             ->with('error', 'Could not load appointments. Please try again.');
        }
    }

    public function appointmentView($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model = new AppointmentModel();
        $data['appointment'] = $model->find($id);

        if (!$data['appointment']) {
            return redirect()->to(base_url('receptionist/appointments'))
                            ->with('error', 'Appointment not found');
        }

        $data['lab_services']  = json_decode($data['appointment']['lab_services'] ?? '', true) ?? [];
        $data['xray_services'] = json_decode($data['appointment']['xray_services'] ?? '', true) ?? [];
        $data['patient']       = $this->patientForAppointment($data['appointment']);

        $data['statusClass'] = [
            'pending'   => 'warning',
            'approved'  => 'primary',
            'cancelled' => 'danger',
            'late'      => 'dark',
            'expired'   => 'secondary'
        ];

        $data['viewMode'] = 'appointment';
        $data['missingRequests'] = $this->appointmentMissingRequests($data['appointment']);

        return view('Receptionist/appointment_view', $data);
    }

    public function viewPatient($id = null)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $id = (int) $id;
        $patient = $id > 0 ? (new PatientModel())->find($id) : null;

        if (! $patient) {
            return redirect()->to(base_url('receptionist/patients'))
                             ->with('error', 'Patient not found.');
        }

        return view('Receptionist/appointment_view', $this->patientViewData($patient));
    }

    public function approveAppointment($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model = new AppointmentModel();
        $appointment = $model->find($id);

        if (!$appointment) {
            return redirect()->to(base_url('receptionist/appointments'))
                            ->with('error', 'Appointment not found');
        }

        if (in_array($appointment['status'], ['cancelled', 'no_show', 'expired'])) {
            return redirect()->to(base_url('receptionist/appointments'))
                            ->with('error', 'This appointment cannot be approved');
        }

        $model->update($id, [
            'status'       => 'approved',
            'arrival_time' => $appointment['arrival_time'] ?: date('Y-m-d H:i:s'),
        ]);

        $patient = (new PatientModel())->findOrCreateFromAppointment($appointment);
        $emailNote = \App\Libraries\AppointmentNotifier::approved($appointment, $patient);
        $notes   = $this->createRequestsFromAppointment($appointment, $patient['patient_code'] ?? null);

        $message = 'Appointment approved.';
        if ($notes !== []) {
            $message .= ' ' . implode(' ', $notes);
        } else {
            $message .= ' (No diagnostic services selected)';
        }
        if ($patient) {
            $message .= ' Patient Code: ' . $patient['patient_code'];
        }
        $message = trim($message . ' ' . $emailNote);

        return redirect()->to(base_url('receptionist/appointments'))
                        ->with('success', $message);
    }

    public function cancelAppointment($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model = new AppointmentModel();
        $appointment = $model->find($id);

        if (!$appointment) {
            return redirect()->to(base_url('receptionist/appointments'))
                            ->with('error', 'Appointment not found');
        }

        if ($appointment['status'] === 'cancelled') {
            return redirect()->to(base_url('receptionist/appointments'))
                            ->with('error', 'This appointment is already cancelled');
        }

        $model->update($id, ['status' => 'cancelled']);

        return redirect()->to(base_url('receptionist/appointments'))
                        ->with('success', 'Appointment cancelled');
    }

    // Appointments have no "completed" status: approval is their last step,
    // and the work itself is tracked on the diagnostic requests.

    public function patients()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $patients = $this->collectPatients();

        return view('Receptionist/patients', [
            'patients'  => $patients,
            'total'     => count($patients),
            // 14-day series feeding the KPI sparklines in Receptionist/patients.
            'kpiTrends' => $this->getPatientsKpiTrends(14),
        ]);
    }

    public function payments()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $today    = date('Y-m-d');
        $payments = (new PaymentModel())->orderBy('payment_date', 'DESC')->findAll();

        $todayCount = (new PaymentModel())
            ->where('payment_status', PaymentModel::STATUS_PAID)
            ->where('payment_date >=', $today . ' 00:00:00')
            ->where('payment_date <=', $today . ' 23:59:59')
            ->countAllResults();

        $this->attachPatientGender($payments);
        $this->attachInvoiceState($payments);

        return view('Receptionist/payments', [
            'payments'       => $payments,
            'unpaidInvoices' => $this->openUnpaidBills(),
            'total'          => count($payments),
            // Sum amount_paid — money actually collected — not total_amount.
            'today_total'    => $this->collectedBetween($today, $today),
            'today_count'    => $todayCount,
            'monthly_total'  => $this->collectedBetween(date('Y-m-01'), $today),
            'total_patients' => count(array_unique(array_column($payments, 'patient_name'))),
            // 14-day series feeding the KPI sparklines in Receptionist/payments.
            'kpiTrends'      => $this->getPaymentsKpiTrends(14),
        ]);
    }

    /* ============================================================
       FRONT-DESK REPORT
       ============================================================
       End-of-shift / period collection report. Money figures come
       from the payments table by payment_date (same source as the
       Payments page), so "collected" here always matches there.
       Refunded rows are listed and subtracted from gross receipts;
       unpaid balances come from invoices and are "as of now".
       GET: range (today|yesterday|week|month|last_month|custom),
            from, to, cashier, export=csv
       ============================================================ */
    public function reports()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        [$range, $from, $to] = $this->reportRange();
        $cashier = trim((string) ($this->request->getGet('cashier') ?? ''));

        [$days, $prevFrom, $prevTo] = $this->previousWindow($from, $to);

        $payments = $this->reportPayments($from, $to, $cashier);

        if ($this->request->getGet('export') === 'csv') {
            return $this->reportCsv($payments, $from, $to);
        }

        $summary = $this->summarisePayments($payments);
        $prev    = $this->summarisePayments($this->reportPayments($prevFrom, $prevTo, $cashier));

        $cashiers = array_column(
            db_connect()->table('payments')
                ->select('received_by')->distinct()
                ->where('received_by IS NOT NULL')->where('received_by <>', '')
                ->orderBy('received_by')->get()->getResultArray(),
            'received_by'
        );

        $clinic = config('Clinic')->toArray();

        return view('Receptionist/reports', [
            'range'       => $range,
            'from'        => $from,
            'to'          => $to,
            'days'        => $days,
            'prevFrom'    => $prevFrom,
            'prevTo'      => $prevTo,
            'cashier'     => $cashier,
            'cashiers'    => $cashiers,
            'payments'    => $payments,
            'summary'     => $summary,
            'prev'        => $prev,
            'daily'       => $this->dailyCollections($payments, $from, $to),
            'activity'    => $this->frontDeskActivity($from, $to),
            'unpaid'      => $this->unpaidInvoices(),
            'clinic'      => $clinic,
            'preparedBy'  => PaymentModel::currentCashierName(),
        ]);
    }

    /* ============================================================
       REVENUE REPORT — printable A4 business report
       Same filters and figures as reports(), laid out as a paper
       report: statement vs previous period and year-to-date,
       collections, schedule, receivables, certification.
       GET: range, from, to, cashier (as reports()), annex=0
       ============================================================ */
    public function revenueReport()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        return view('Reports/revenue', $this->revenueReportData(base_url('receptionist/reports'), 'Front Desk / Cashier'));
    }

    /** Net collected per day across the window (zero-filled), or per hour for a single day. */
    private function dailyCollections(array $payments, string $from, string $to): array
    {
        $hourly  = $from === $to;
        $buckets = [];

        if ($hourly) {
            for ($h = 7; $h <= 19; $h++) {
                $buckets[sprintf('%02d', $h)] = ['label' => date('g A', mktime($h, 0, 0)), 'amount' => 0.0, 'count' => 0];
            }
        } else {
            for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
                $buckets[$d] = ['label' => date('M j', strtotime($d)), 'amount' => 0.0, 'count' => 0];
            }
        }

        foreach ($payments as $p) {
            if (($p['payment_status'] ?? '') !== PaymentModel::STATUS_PAID) continue;
            $ts  = strtotime((string) $p['payment_date']);
            $key = $hourly ? date('H', $ts) : date('Y-m-d', $ts);
            if (!isset($buckets[$key])) {
                // Out-of-hours payment: add a bucket rather than drop it.
                $buckets[$key] = ['label' => date('g A', $ts), 'amount' => 0.0, 'count' => 0];
            }
            $buckets[$key]['amount'] += (float) $p['amount_paid'];
            $buckets[$key]['count']++;
        }
        ksort($buckets);

        return ['hourly' => $hourly, 'buckets' => array_values($buckets)];
    }

    /** Appointments, registrations and diagnostic requests handled in the window. */
    private function frontDeskActivity(string $from, string $to): array
    {
        $db  = db_connect();
        $out = ['appointments' => [], 'patients' => ['online' => 0, 'walkin' => 0, 'total' => 0], 'requests' => []];

        try {
            foreach ($db->query(
                'SELECT status, COUNT(*) AS n FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY status',
                [$from, $to]
            )->getResultArray() as $r) {
                $out['appointments'][strtolower((string) $r['status'])] = (int) $r['n'];
            }

            $row = $db->query("
                SELECT COUNT(*) AS total,
                       SUM(LOWER(source) LIKE 'online%') AS online,
                       SUM(LOWER(source) LIKE 'walk%') AS walkin
                FROM patients WHERE DATE(created_at) BETWEEN ? AND ?
            ", [$from, $to])->getRowArray();
            $out['patients'] = [
                'total'  => (int) ($row['total'] ?? 0),
                'online' => (int) ($row['online'] ?? 0),
                'walkin' => (int) ($row['walkin'] ?? 0),
            ];

            foreach ($db->query(
                'SELECT type, status, COUNT(*) AS n FROM diagnostic_requests WHERE request_date BETWEEN ? AND ? GROUP BY type, status',
                [$from, $to]
            )->getResultArray() as $r) {
                $out['requests'][$r['type']][$r['status']] = (int) $r['n'];
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Receptionist::frontDeskActivity query failed: ' . $e->getMessage());
        }

        return $out;
    }

    /** Transaction log for the window as a CSV download. */
    private function reportCsv(array $payments, string $from, string $to)
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF"); // BOM so Excel reads ₱ / ñ correctly
        fputcsv($fh, ['Date', 'Time', 'Reference', 'Patient Code', 'Patient', 'Department', 'Services', 'Billed', 'Amount Paid', 'Change', 'Method', 'Status', 'Received By', 'Void Reason']);

        foreach ($payments as $p) {
            $decoded  = json_decode((string) ($p['services'] ?? '[]'), true);
            $services = [];
            foreach (is_array($decoded) ? $decoded : [] as $item) {
                $services[] = is_array($item) ? ($item['name'] ?? $item['service_name'] ?? '') : (string) $item;
            }
            $ts = strtotime((string) $p['payment_date']);
            fputcsv($fh, [
                date('Y-m-d', $ts),
                date('H:i', $ts),
                ($p['reference_number'] ?? '') ?: ($p['reference_no'] ?? ''),
                $p['patient_code'] ?? '',
                $p['patient_name'] ?? '',
                strtoupper((string) ($p['request_type'] ?? '')),
                implode('; ', array_filter($services)),
                number_format((float) ($p['total_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($p['amount_paid'] ?? 0), 2, '.', ''),
                number_format((float) ($p['change_amount'] ?? 0), 2, '.', ''),
                ucfirst((string) ($p['payment_method'] ?? '')),
                ucfirst((string) ($p['payment_status'] ?? '')),
                $p['received_by'] ?? '',
                $p['void_reason'] ?? '',
            ]);
        }

        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        $name = 'collection-report_' . $from . ($from !== $to ? '_to_' . $to : '') . '.csv';

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody($csv);
    }

    public function diagnosticRequests()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $diagnosticModel = new DiagnosticRequestModel();
        $serviceModel    = new ServiceModel();

        $data['requests'] = $this->getCombinedRequests($diagnosticModel);

        $data['counts'] = $this->monitoringCounts($data['requests']);

        $data['labServices'] = $serviceModel->getServicesByCategory('laboratory');
        $data['xrayServices'] = $serviceModel->getServicesByCategory('xray');

        // Suggestions for the "Referring physician" field.
        $data['referringStaff'] = (new UserModel())->getReferringStaff();

        return view('Receptionist/diagnostic_requests', $data);
    }

    private function getCombinedRequests($diagnosticModel)
    {
        $rows = $diagnosticModel
            ->orderBy('created_at', 'DESC')
            ->findAll();

        $combined = [];
        $locks    = $this->startLocks($rows);

        foreach ($rows as $row) {
            $type = $row['type'] ?? 'lab';

            $rawServices = $type === 'xray'
                ? ($row['exam_type'] ?? $row['services'] ?? '')
                : ($row['lab_services'] ?? $row['services'] ?? '');

            // Use the priority chosen when the request was created.
            $priority = strtolower((string) ($row['priority'] ?? '')) === 'stat' ? 'stat' : 'routine';

            $services = explode(', ', (string) $rawServices);
            $services = array_values(array_filter(array_map('trim', $services), 'strlen'));

            $prefix = $type === 'xray' ? 'XRAY' : 'LAB';

            $combined[] = [
                'id' => $row['id'],
                'type' => $type,
                'reference' => !empty($row['reference_number'])
                    ? $row['reference_number']
                    : $prefix . '-' . date('y') . '-' . str_pad((string) $row['id'], 4, '0', STR_PAD_LEFT),
                'patient_name' => $row['patient_name'] ?? 'Unknown',
                'patient_age' => $row['age'] ?? 'N/A',
                'patient_gender' => $row['gender'] ?? 'N/A',
                'email' => $row['email'] ?? '',
                'phone' => $row['phone'] ?? '',
                'services' => $services,
                'services_display' => implode(', ', array_slice($services, 0, 3)) . (count($services) > 3 ? ' +' . (count($services) - 3) : ''),
                'status' => $row['status'] ?? 'pending',
                'priority' => $priority,
                'doctor_name' => $row['doctor_name'] ?? '',
                'created_at' => $row['created_at'],
                'request_type' => $type === 'xray' ? 'X-Ray' : 'Laboratory',
                'source' => !empty($row['appointment_id']) ? 'Online' : 'Walk-in',
                'monitor' => DiagnosticRequestModel::monitorStage($row),
                'start_lock' => $locks[(int) $row['id']] ?? null,
            ];
        }

        usort($combined, function($a, $b) {
            return strtotime((string) $b['created_at']) - strtotime((string) $a['created_at']);
        });

        return $combined;
    }


    public function createDiagnosticRequest()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        // 'lab', 'xray' or 'both' (one request per department).
        $requestType = (string) $this->request->getPost('request_type');
        $types       = $this->walkInTypes($requestType);
        [$patientName, $nameError] = PatientName::fromRequest($this->request, 'patient_name');
        $age = $this->request->getPost('age');
        $gender = $this->request->getPost('gender');
        $priority = $this->request->getPost('priority') === 'stat' ? 'stat' : 'routine';
        $doctors = $this->walkInDoctors($this->request->getPost('doctor_name'), $this->request->getPost('doctor_by_type'), $types);
        $email = trim($this->request->getPost('email') ?? '');
        $phone = trim($this->request->getPost('phone') ?? '');
        $servicesByType = $this->walkInServices($this->request->getPost('services'), $types);

        $errors = [];
        if ($types === []) {
            $errors[] = 'Select Laboratory, X-Ray or Lab + X-Ray as the request type';
        }
        if ($nameError !== null) {
            $errors[] = $nameError;
        }
        if (!is_numeric($age) || (int) $age < 0 || (int) $age > 130) {
            $errors[] = 'Age must be a number between 0 and 130';
        }
        if (!in_array($gender, ['Male', 'Female'], true)) {
            $errors[] = 'Sex must be Male or Female';
        }
        $errors = array_merge($errors, $this->walkInServiceErrors($servicesByType));

        if (!empty($errors)) {
            return redirect()->back()
                            ->with('validation_errors', $errors)
                            ->with('error', 'Please fix the errors below')
                            ->withInput();
        }

        $patientModel = new PatientModel();
        $patient = null;
        $patientCode = 'N/A';

        try {
            log_message('debug', 'Creating patient: ' . $patientName . ', Age: ' . $age . ', Gender: ' . $gender . ', Phone: ' . $phone);

            // Same person only when the name matches; a shared email or phone alone is not enough
            $existingPatient = $patientModel->findSamePerson($patientName, $age, $gender, (string) $email, (string) $phone);
            if ($existingPatient) {
                log_message('debug', 'Found existing patient: ' . $existingPatient['patient_code']);
            }

            if ($existingPatient) {
                $updateData = [];
                if (empty($existingPatient['email']) && !empty($email)) {
                    $updateData['email'] = $email;
                }
                if (empty($existingPatient['phone']) && !empty($phone)) {
                    $updateData['phone'] = $phone;
                }
                if (($existingPatient['source'] ?? 'online') !== 'walk-in') {
                    $updateData['source'] = 'walk-in';
                }
                if (!empty($updateData)) {
                    $patientModel->update($existingPatient['id'], $updateData);
                    log_message('debug', 'Updated existing patient: ' . $existingPatient['id']);
                }
                $patient = $patientModel->find($existingPatient['id']);
                $patientCode = $patient['patient_code'] ?? 'N/A';
                log_message('debug', 'Using existing patient with code: ' . $patientCode);
            } else {
                $newPatientCode = $patientModel->generatePatientCode();
                log_message('debug', 'Generated new patient code: ' . $newPatientCode);

                $patientData = [
                    'patient_code' => $newPatientCode,
                    'full_name' => $patientName,
                    'email' => $email ?: null,
                    'phone' => $phone ?: null,
                    'age' => $age,
                    'gender' => $gender,
                    'source' => 'walk-in'
                ];

                try {
                    $patientModel->insert($patientData);
                    $patientId = $patientModel->getInsertID();

                    if ($patientId) {
                        $patient = $patientModel->find($patientId);
                        $patientCode = $patient['patient_code'] ?? $newPatientCode;
                        log_message('debug', 'Patient created with ID: ' . $patientId . ', Code: ' . $patientCode);
                    } else {
                        log_message('error', 'Patient insert returned no ID for: ' . $patientName);
                    }
                } catch (\Exception $insertException) {
                    log_message('error', 'Patient insert exception: ' . $insertException->getMessage());

                    if (strpos($insertException->getMessage(), 'Duplicate entry') !== false) {
                        log_message('debug', 'Duplicate entry detected, trying to find existing patient...');
                        $existing = $patientModel->where('full_name', $patientName)
                                                ->where('age', $age)
                                                ->where('gender', $gender)
                                                ->first();
                        if ($existing) {
                            $patient = $existing;
                            $patientCode = $patient['patient_code'] ?? 'N/A';
                            log_message('debug', 'Found existing patient after duplicate error: ' . $patientCode);
                        } else {
                            $fallbackCode = 'PAT-' . date('y') . '-' . date('Hi') . rand(10, 99);
                            log_message('debug', 'Using fallback code: ' . $fallbackCode);
                            $patientData['patient_code'] = $fallbackCode;
                            try {
                                $patientModel->insert($patientData);
                                $patientId = $patientModel->getInsertID();
                                if ($patientId) {
                                    $patient = $patientModel->find($patientId);
                                    $patientCode = $patient['patient_code'] ?? $fallbackCode;
                                    log_message('debug', 'Patient created with fallback code: ' . $patientCode);
                                }
                            } catch (\Exception $fallbackException) {
                                log_message('error', 'Fallback insert also failed: ' . $fallbackException->getMessage());
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Patient creation error: ' . $e->getMessage());
            log_message('error', 'Stack trace: ' . $e->getTraceAsString());
        }

        if ($patientCode === null || $patientCode === '' || $patientCode === 'N/A') {
            return redirect()->back()
                             ->withInput()
                             ->with('error', 'Could not assign a patient code. '
                                 . 'Please try again, or create the patient from the Patients page first.');
        }

        try {
            $created = $this->insertWalkInRequests($servicesByType, [
                'name'   => $patientName,
                'code'   => $patientCode,
                'age'    => $age,
                'gender' => $gender,
                'email'  => $email,
                'phone'  => $phone,
            ], $doctors, $priority);
        } catch (\Throwable $e) {
            log_message('error', 'Create diagnostic request error: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Could not create the request. Please try again.');
        }

        $labels = ['lab' => 'Lab', 'xray' => 'X-Ray'];
        foreach ($created as $type => $row) {
            NotificationModel::dispatch(
                $type,
                $type === 'lab' ? 'New Lab Request (Walk-in)' : 'New X-Ray Request (Walk-in)',
                'New ' . ($type === 'lab' ? 'lab' : 'X-Ray') . ' request for walk-in patient ' . $patientName,
                $row['id'],
                null,
                true,
                $gender
            );
        }

        $what = count($created) > 1
            ? 'Requests created (' . implode(', ', array_column($created, 'reference')) . ')'
            : $labels[array_key_first($created)] . ' request created';

        return redirect()->to(base_url('receptionist/diagnostic-requests'))
                        ->with('success', $what . '. ' . $patientName . ' · ' . $patientCode);
    }

    public function updateDiagnosticStatus($id, $type, $status)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            $assignee = (int) $this->request->getPost('assigned_to');
            return $this->response->setJSON($this->changeDiagnosticStatus((int) $id, (string) $type, (string) $status, $assignee ?: null));
        } catch (\Throwable $e) {
            log_message('error', 'Update diagnostic status error: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Error updating status. Please try again.']);
        }
    }

    /** Staff (with workload) the Start modal can assign a request to. */
    public function assignmentOptions($id, $type)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            return $this->response->setJSON($this->assignmentOptionsFor((int) $id, (string) $type));
        } catch (\Throwable $e) {
            log_message('error', 'Assignment options error: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Could not load the available staff. Please try again.']);
        }
    }

    public function deleteDiagnosticRequest($id, $type)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            if (!in_array($type, ['lab', 'xray'], true)) {
                return $this->response->setJSON(['success' => false, 'message' => 'Invalid request type']);
            }

            $model = new DiagnosticRequestModel();

            $request = $model
                ->where('id', (int) $id)
                ->where('type', $type)
                ->first();

            if (!$request) {
                return $this->response->setJSON(['success' => false, 'message' => 'Request not found']);
            }

            $model->delete((int) $id);

            return $this->response->setJSON(['success' => true, 'message' => 'Request deleted successfully']);

        } catch (\Exception $e) {
            log_message('error', 'Delete diagnostic request error: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Error deleting request']);
        }
    }

    public function getRequestDetails($id, $type)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            if (!in_array($type, ['lab', 'xray'], true)) {
                return $this->response->setJSON(['success' => false, 'message' => 'Invalid request type']);
            }

            $model = new DiagnosticRequestModel();

            $request = $model
                ->where('id', (int) $id)
                ->where('type', $type)
                ->first();

            if (!$request) {
                return $this->response->setJSON(['success' => false, 'message' => 'Request not found']);
            }

            $patientCode = $request['patient_code'] ?? null;
            if (empty($patientCode)) {
                $patientModel = new PatientModel();
                $patient = $patientModel->where('full_name', $request['patient_name'])->first();
                if ($patient) {
                    $patientCode = $patient['patient_code'] ?? 'N/A';
                } else {
                    $patientCode = 'N/A';
                }
            }

            $source = !empty($request['appointment_id']) ? 'Online' : 'Walk-in';
            $priority = $request['priority'] ?? 'routine';
            $updatedAt = $request['updated_at'] ?? $request['created_at'] ?? null;

            return $this->response->setJSON([
                'success' => true,
                'data' => [
                    'id' => $request['id'],
                    'patient_name' => $request['patient_name'] ?? 'Unknown',
                    'patient_code' => $patientCode,
                    'age' => $request['age'] ?? 'N/A',
                    'gender' => $request['gender'] ?? 'N/A',
                    'email' => $request['email'] ?? '',
                    'phone' => $request['phone'] ?? '',
                    'services' => $request['services'] ?? '',
                    'status' => $request['status'] ?? 'pending',
                    'doctor_name' => $request['doctor_name'] ?? '',
                    'created_at' => $request['created_at'] ?? date('Y-m-d H:i:s'),
                    'updated_at' => $updatedAt,
                    // X-ray: one Findings / Impression text (sent as interpretation).
                    'findings' => ($request['type'] ?? '') === 'xray' ? null : ($request['findings'] ?? null),
                    'remarks' => $request['remarks'] ?? null,
                    'released_at' => $request['released_at'] ?? null,
                    'source' => $source,
                    'priority' => $priority,
                    'radiologist_name' => $request['radiologist_name'] ?? null,
                    'med_tech_name' => $request['med_tech_name'] ?? null,
                    'interpretation' => ($request['type'] ?? '') === 'xray' ? DiagnosticRequestModel::xrayReportText($request) : ($request['interpretation'] ?? null),
                    'image_path' => $request['image_path'] ?? null,
                    'exam_date' => $request['request_date'] ?? null,
                    'request_date' => $request['request_date'] ?? null,
                    'monitor' => DiagnosticRequestModel::monitorStage($request),
                ]
            ]);

        } catch (\Exception $e) {
            log_message('error', 'Get request details error: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Error fetching details']);
        }
    }

    // =============================================
    // PRINT — department-aware (matches Admin)
    // =============================================
    public function printRequest($id, $type)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $type = strtolower((string) $type);
        if (!in_array($type, ['lab', 'xray'], true)) {
            return redirect()->to(base_url('receptionist/diagnostic-requests'))
                             ->with('error', 'Unknown request type.');
        }

        $row = (new DiagnosticRequestModel())
            ->where('id', (int) $id)
            ->where('type', $type)
            ->first();

        if (!$row) {
            return redirect()->to(base_url('receptionist/diagnostic-requests'))
                             ->with('error', 'Request not found.');
        }

        return $this->renderPrintable($row, $type);
    }

    public function syncWalkInPatients()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $patientModel = new PatientModel();
        $count = $patientModel->syncWalkInPatients();

        return redirect()->to(base_url('receptionist/patients'))
                        ->with('success', "Patients synced. {$count} walk-in record(s) added.");
    }

    /** Appointments per day for the last 7 days (oldest first), one query. */
    private function getWeeklyAppointmentData()
    {
        $start = date('Y-m-d', strtotime('-6 days'));

        $rows = db_connect()->table('appointments')
            ->select('appointment_date AS d, COUNT(*) AS n')
            ->where('appointment_date >=', $start)
            ->where('appointment_date <=', date('Y-m-d'))
            ->groupBy('appointment_date')
            ->get()->getResultArray();
        $counts = array_column($rows, 'n', 'd');

        $weeklyData = [];
        for ($i = 6; $i >= 0; $i--) {
            $weeklyData[] = (int) ($counts[date('Y-m-d', strtotime("-$i days"))] ?? 0);
        }

        return $weeklyData;
    }

    /**
     * Appointments per day from January 1 last year to December 31 this year,
     * as 'Y-m-d' => count. Days with none are left out. Future dates hold
     * bookings already made.
     */
    private function getAppointmentCalendar(): array
    {
        $year = (int) date('Y');

        $rows = db_connect()->table('appointments')
            ->select('appointment_date AS d, COUNT(*) AS n')
            ->where('appointment_date >=', ($year - 1) . '-01-01')
            ->where('appointment_date <=', $year . '-12-31')
            ->groupBy('appointment_date')
            ->get()->getResultArray();

        return array_map('intval', array_column($rows, 'n', 'd'));
    }
    private function getServiceDistributionData()
    {
        $appointmentModel = new AppointmentModel();
        $today = date('Y-m-d');

        $todayAppointments = $appointmentModel
            ->where('appointment_date', $today)
            ->findAll();

        $serviceCounts = [];

        foreach ($todayAppointments as $appt) {
            $labList  = json_decode($appt['lab_services']  ?? '[]', true);
            $xrayList = json_decode($appt['xray_services'] ?? '[]', true);

            $hasLab  = is_array($labList)  && count(array_filter($labList))  > 0;
            $hasXray = is_array($xrayList) && count(array_filter($xrayList)) > 0;

            if ($hasLab && $hasXray) {
                $type = 'Laboratory + X-Ray';
            } elseif ($hasXray) {
                $type = 'X-Ray';
            } elseif ($hasLab) {
                $type = 'Laboratory';
            } else {
                $raw  = trim((string) ($appt['service_type'] ?? ''));
                $type = $raw !== '' ? ucfirst(strtolower($raw)) : 'Unspecified';
            }

            $serviceCounts[$type] = ($serviceCounts[$type] ?? 0) + 1;
        }

        if (empty($serviceCounts)) {
            return [
                'labels' => [],
                'counts' => []
            ];
        }

        return [
            'labels' => array_keys($serviceCounts),
            'counts' => array_values($serviceCounts)
        ];
    }

    public function getDashboardData()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            $data = [
                'weekly_appointments' => $this->getWeeklyAppointmentData(),
                'service_distribution' => $this->getServiceDistributionData()
            ];

            return $this->response->setJSON([
                'success' => true,
                'data' => $data
            ]);

        } catch (\Exception $e) {
            log_message('error', 'Get dashboard data error: ' . $e->getMessage());
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Error fetching dashboard data'
            ]);
        }
    }

    public function getPaymentDetails($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            $paymentModel = new PaymentModel();
            $payment = $paymentModel->find($id);

            if (!$payment) {
                return $this->response->setJSON(['success' => false, 'message' => 'Payment not found']);
            }

            return $this->response->setJSON([
                'success' => true,
                'data' => $payment
            ]);

        } catch (\Exception $e) {
            log_message('error', 'Get payment details error: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Error fetching payment details']);
        }
    }

    // The printable receipt lives in the Billing module.
    public function printReceipt($id)
    {
        return redirect()->to(base_url('receptionist/billing/receipt/' . (int) $id));
    }

    /**
     * Receptionist asks for a refund. Nothing is refunded yet: the request
     * (with the customer's reason) waits for an administrator, who is
     * notified and confirms or rejects it.
     */
    public function requestRefund($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        if (!$this->refundConfirmed()) {
            return $this->refundResponse($this->refundNotConfirmed(), base_url('receptionist/payments'));
        }

        try {
            $result = (new PaymentModel())->requestRefund((int) $id, (string) $this->request->getPost('reason'));
            return $this->refundResponse($result, base_url('receptionist/payments'));
        } catch (\Throwable $e) {
            log_message('error', 'Refund request error: ' . $e->getMessage());
            return $this->refundResponse(['ok' => false, 'message' => 'Error sending the refund request.'], base_url('receptionist/payments'));
        }
    }

    /* ============================================================
       AVAILABILITY + OVERRIDE BOOKING
       ============================================================ */

    public function appointmentSlots()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $date = (string) $this->request->getGet('date');
        $type = (string) ($this->request->getGet('type') ?? 'laboratory');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->response->setStatusCode(400)
                ->setJSON(['ok' => false, 'error' => 'Invalid date.']);
        }

        $availability = new AvailabilityModel();

        if (!$availability->isWorkingDay($date)) {
            return $this->response->setJSON([
                'ok' => true, 'working' => false,
                'error' => 'The clinic is closed on that date.',
                'slots' => [],
            ]);
        }

        $depts   = $availability->departmentsFor($type);
        $perDept = [];
        foreach ($depts as $d) {
            $perDept[$d] = $availability->slotsFor($date, $d);
        }

        $merged = [];
        foreach ($perDept[$depts[0]] as $i => $slot) {
            $available = $slot['available'];
            foreach ($depts as $d) {
                if (!$perDept[$d][$i]['available']) { $available = false; break; }
            }
            $merged[] = [
                'time'      => $slot['time'],
                'label'     => $slot['label'],
                'available' => $available,
                'blocked'   => $slot['blocked'],
                'reason'    => $slot['reason'],
            ];
        }

        return $this->response->setJSON([
            'ok' => true, 'working' => true, 'date' => $date,
            'type' => $type, 'slots' => $merged,
        ]);
    }

    /**
     * Override booking: the front desk books a patient into a slot the
     * online form would refuse (full, or blocked for equipment downtime),
     * e.g. an urgent case, a doctor's referral that can't wait, or a
     * patient already standing at the counter.
     *
     * It skips the capacity check only. Everything else a normal approval
     * does still happens, in one step: the appointment is saved as
     * approved, the patient gets (or keeps) their record and code, and
     * the lab / X-ray requests are created so the departments see them.
     * Every override records why it was made and by whom.
     */
    public function overrideBook()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $back = static fn (string $msg) => redirect()->back()->withInput()
            ->with('error', $msg)->with('reopen_override', true);

        $rules = [
            'appointment_date' => 'required|valid_date[Y-m-d]',
            'appointment_time' => 'required|regex_match[/^\d{2}:\d{2}$/]',
            'age'              => 'required|is_natural|less_than_equal_to[130]',
            'gender'           => 'required|in_list[Male,Female,Other]',
            'service_type'     => 'required|in_list[laboratory,xray,both]',
            'email'            => 'permit_empty|valid_email',
            'phone'            => 'permit_empty|max_length[30]',
            'override_reason'  => 'required|min_length[5]|max_length[255]',
        ];
        $labels = [
            'appointment_date' => 'Date', 'appointment_time' => 'Time', 'full_name' => 'Patient name',
            'age' => 'Age', 'gender' => 'Gender', 'service_type' => 'Service', 'email' => 'Email',
            'phone' => 'Phone', 'override_reason' => 'Reason for override',
        ];

        // Readable names in messages ("Reason for override", not "override_reason")
        foreach ($rules as $field => $rule) {
            $rules[$field] = ['label' => $labels[$field] ?? $field, 'rules' => $rule];
        }

        if (!$this->validate($rules)) {
            $first = array_key_first($this->validator->getErrors());
            return $back($this->validator->getError($first));
        }

        [$fullName, $nameError] = PatientName::fromRequest($this->request, 'full_name');
        if ($nameError !== null) {
            return $back($nameError);
        }

        $date = (string) $this->request->getPost('appointment_date');
        $time = (string) $this->request->getPost('appointment_time');
        $type = (string) $this->request->getPost('service_type');

        if ($date < date('Y-m-d')) {
            return $back('Override bookings cannot be made for a past date.');
        }
        if (!(new AvailabilityModel())->isWorkingDay($date)) {
            return $back('The clinic is closed on that date. Overrides skip a full slot, not a closed day.');
        }

        // Only keep the services for the department(s) chosen
        $lab  = in_array($type, ['laboratory', 'both'], true)
            ? $this->cleanServiceList((array) ($this->request->getPost('lab_services') ?? [])) : [];
        $xray = in_array($type, ['xray', 'both'], true)
            ? $this->cleanServiceList((array) ($this->request->getPost('xray_services') ?? [])) : [];

        if ($type === 'both' && ($lab === [] || $xray === [])) {
            return $back('For "Both", pick at least one laboratory test and one X-ray exam.');
        }
        if ($lab === [] && $xray === []) {
            return $back('Pick at least one ' . ($type === 'xray' ? 'X-ray exam.' : 'laboratory test.'));
        }

        $email  = trim((string) $this->request->getPost('email'));
        $phone  = trim((string) $this->request->getPost('phone'));
        $reason = trim((string) $this->request->getPost('override_reason'));
        $staff  = PaymentModel::currentCashierName();

        $appointmentModel = new AppointmentModel();
        $appointmentData  = [
            'reference_number' => 'APPT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'appointment_date' => $date,
            'appointment_time' => $time,
            'full_name'        => $fullName,
            'age'              => (int) $this->request->getPost('age'),
            'gender'           => (string) $this->request->getPost('gender'),
            'email'            => $email !== '' ? $email : null,
            'phone'            => $phone !== '' ? $phone : null,
            'service_type'     => $type,
            'lab_services'     => $lab  !== [] ? json_encode(array_values($lab))  : null,
            'xray_services'    => $xray !== [] ? json_encode(array_values($xray)) : null,
            'other_requests'   => trim((string) $this->request->getPost('other_requests')) ?: null,
            'status'           => 'approved',
            'is_override'      => 1,
            'override_reason'  => mb_substr($reason, 0, 255),
            'override_by'      => $staff,
            // Arrived only when they are booked for today (usually at the counter)
            'arrival_time'     => $date === date('Y-m-d') ? date('Y-m-d H:i:s') : null,
        ];

        $appointmentId = (int) $appointmentModel->insert($appointmentData);
        if (!$appointmentId) {
            return $back('Could not save the override booking. Please try again.');
        }
        $appointmentData['id'] = $appointmentId;

        // Same as Approve: patient record + department requests, so nothing is left hanging
        $patient = (new PatientModel())->findOrCreateFromAppointment($appointmentData);
        $notes   = $this->createRequestsFromAppointment($appointmentData, $patient['patient_code'] ?? null);

        log_message('info', "Override booking {$appointmentData['reference_number']} for {$appointmentData['full_name']} "
            . "on {$date} {$time} by {$staff}: {$reason}");

        $message = 'Override booking ' . $appointmentData['reference_number'] . ' created. ' . implode(' ', $notes);
        if ($patient) {
            $message .= ' Patient Code: ' . $patient['patient_code'];
        }

        return redirect()->to(base_url('receptionist/appointments'))->with('success', trim($message));
    }
}
