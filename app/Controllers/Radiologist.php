<?php

namespace App\Controllers;

use App\Models\AppointmentModel;
use App\Models\DiagnosticRequestModel;
use App\Models\NotificationModel;
use App\Models\PaymentModel;
use App\Models\ServiceModel;
use App\Models\UserModel;
use App\Controllers\Concerns\HandlesDepartmentReports;
use App\Controllers\Concerns\HandlesPatientTransfers;
use App\Controllers\Concerns\HandlesRequestServices;

class Radiologist extends BaseController
{
    use HandlesDepartmentReports;
    use HandlesPatientTransfers;
    use HandlesRequestServices;

    protected function transferType(): string { return DiagnosticRequestModel::TYPE_XRAY; }
    protected function transferBase(): string { return 'radiologist'; }
    protected function transferHome(): string { return 'radiologist/examinations'; }
    protected function requestViewPath(int $id): string { return 'radiologist/examination/view/' . $id; }

    private function checkAuth()
    {
        if (!session()->get('is_logged_in')) {
            return redirect()->to(base_url('login'));
        }

        $role = session()->get('role');
        if ($role !== 'radiologist') {
            return redirect()->to((new NotificationModel())->dashboardFor($role));
        }
        return null;
    }

    /** An X-ray request by id; lab rows are never reachable from here. */
    private function findXray($id): ?array
    {
        return (new DiagnosticRequestModel())
            ->where('id', (int) $id)
            ->where('type', DiagnosticRequestModel::TYPE_XRAY)
            ->first();
    }

    /** Refuse the write when the front desk assigned this study to another radiologist. */
    private function assignedElsewhere(array $examination)
    {
        $owner = DiagnosticRequestModel::assignedToOther($examination, PaymentModel::currentStaffId());
        if ($owner === null) {
            return null;
        }
        return redirect()->to(base_url('radiologist/examination/view/' . (int) $examination['id']))
                        ->with('error', 'This study is assigned to ' . $owner . '. Only they can work on it.');
    }

    private function departmentStatuses(): array
    {
        return [
            DiagnosticRequestModel::STATUS_IN_PROGRESS,
            DiagnosticRequestModel::STATUS_COMPLETED,
            DiagnosticRequestModel::STATUS_RELEASED,
        ];
    }

    /**
     * X-ray worklist counts from one grouped query.
     * pending = paid but not opened-and-saved by a radiologist yet,
     * processing = in reading (a radiologist has saved a draft).
     */
    private function departmentCounts(): array
    {
        return (new DiagnosticRequestModel())->getDepartmentCounts(DiagnosticRequestModel::TYPE_XRAY);
    }

    /**
     * ------------------------------------------------------------------
     * Payment precondition helper.
     * Mirrors the same guard used by MedTech.
     * ------------------------------------------------------------------
     */
    private function requestIsPaid(int $id, string $type = DiagnosticRequestModel::TYPE_XRAY): bool
    {
        return DiagnosticRequestModel::isPaid($id, $type);
    }

    private function getAvailableXrayServices()
    {
        $serviceModel = new ServiceModel();

        $services = $serviceModel->getXrayServices();

        $categoryMap = [
            'Chest'             => [
                'chest', 'thoracic bony', 'thoracic bony cage',
            ],
            'Skull & Face'      => [
                'skull', 'towner', 'orbit', 'nasap',
                'paranasal', 'pns', 'neck', 'cervical',
            ],
            'Spine & Pelvis'    => [
                'thoracic vert', 'thoracolumbar', 'lumbosacral',
                'lumbar', 'whole spine', 'pelvis', 'frog leg',
            ],
            'Upper Extremities' => [
                'shoulder', 'humerus', 'arm', 'elbow',
                'forearm', 'radius', 'wrist',
                'hand', 'finger', 'metacarpal',
            ],
            'Lower Extremities' => [
                'leg', 'knee', 'foot', 'ankle',
            ],
            'Abdomen'           => [
                'abdomen',
            ],
        ];

        $categoryCounts = [];
        foreach ($categoryMap as $cat => $_) {
            $categoryCounts[$cat] = 0;
        }
        $categoryCounts['Other'] = 0;

        foreach ($services as $service) {
            $name    = strtolower((string) ($service['service_name'] ?? ''));
            $matched = false;

            foreach ($categoryMap as $cat => $keywords) {
                foreach ($keywords as $kw) {
                    if (strpos($name, $kw) !== false) {
                        $categoryCounts[$cat]++;
                        $matched = true;
                        break 2;
                    }
                }
            }

            if (!$matched) {
                $categoryCounts['Other']++;
            }
        }

        $categoryCounts = array_filter($categoryCounts);

        return [
            'services'       => $services,
            'count'          => count($services),
            'categoryCounts' => $categoryCounts,
        ];
    }

    public function dashboard()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model        = new DiagnosticRequestModel();
        $paymentModel = new PaymentModel();
        $type         = DiagnosticRequestModel::TYPE_XRAY;

        $departmentStatuses = $this->departmentStatuses();

        $data = $this->departmentCounts();

        $model->resetQuery();
        $data['recent_examinations'] = $model
            ->where('type', $type)
            ->whereIn('status', $departmentStatuses)
            ->orderBy('created_at', 'DESC')
            ->limit(10)
            ->findAll();
        $data['recent_examinations'] = DiagnosticRequestModel::withDepartmentStatus($data['recent_examinations']);

        $model->resetQuery();
        $data['pending_examinations'] = $model
            ->where('type', $type)
            ->where('status', DiagnosticRequestModel::STATUS_IN_PROGRESS)
            ->orderBy('created_at', 'ASC')
            ->limit(5)
            ->findAll();
        $data['pending_examinations'] = DiagnosticRequestModel::withDepartmentStatus($data['pending_examinations']);

        $data['today_revenue']   = $paymentModel->getXrayRevenueToday();
        $data['monthly_revenue'] = $paymentModel->getXrayRevenueThisMonth();

        $data['servicesCatalog'] = $this->getAvailableXrayServices();

        // "Weekly Study Volume" card: this week's studies per day by modality.
        $model->resetQuery();
        $data['weekly_data'] = $model->getWeeklyVolumeData();

        $data['kpiTrends']  = $this->getKpiTrends(14, (int) $data['total']);
        $data['turnaround'] = $this->getTurnaroundStats(14);

        return view('Radiologist/dashboard', $data);
    }

    private function getKpiTrends(int $days, int $totalStudies): array
    {
        $db    = db_connect();
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $end   = date('Y-m-d');
        $type  = DiagnosticRequestModel::TYPE_XRAY;

        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
        }

        $series = function (string $dateExpr, string $valueExpr, array $where = []) use ($db, $dates, $start, $end, $type) {
            $b = $db->table('diagnostic_requests')
                ->select("$dateExpr AS d, $valueExpr AS v", false)
                ->where('type', $type)
                ->where("$dateExpr >=", $start)
                ->where("$dateExpr <=", $end);
            foreach ($where as $col => $val) {
                // a null value means $col is a raw SQL condition
                $val === null ? $b->where($col, null, false) : $b->where($col, $val);
            }
            $rows = $b->groupBy('d')->get()->getResultArray();

            $map = [];
            foreach ($rows as $r) {
                $map[$r['d']] = (float) $r['v'];
            }
            return array_map(fn($d) => $map[$d] ?? 0, $dates);
        };

        $newTotal = $series('DATE(created_at)', 'COUNT(*)');
        $total    = [];
        $running  = $totalStudies - array_sum($newTotal);
        foreach ($newTotal as $n) {
            $running += $n;
            $total[]  = $running;
        }

        return [
            'dates'       => $dates,
            'pending'     => $series('DATE(created_at)', 'COUNT(*)', [DiagnosticRequestModel::untouchedSql($type) => null]),
            'processing'  => $series('DATE(created_at)', 'COUNT(*)', ['status' => 'in_progress', 'NOT ' . DiagnosticRequestModel::untouchedSql($type) => null]),
            'completed'   => $series('DATE(updated_at)', 'COUNT(*)', ['status' => 'completed']),
            'released'    => $series('DATE(released_at)', 'COUNT(*)', ['status' => 'released']),
            'total'       => $total,
            'requested'   => $newTotal,
            'revenue_today' => $this->getXrayRevenueSeries($dates, false),
            'revenue_month' => $this->getXrayRevenueSeries($dates, true),
        ];
    }

    /**
     * Request-to-release turnaround for X-ray studies released in the
     * last $days days: median, 90th percentile and a bucketed spread.
     */
    private function getTurnaroundStats(int $days): array
    {
        $since = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));

        $rows = db_connect()->table('diagnostic_requests')
            ->select('TIMESTAMPDIFF(MINUTE, created_at, released_at) AS m', false)
            ->where('type', DiagnosticRequestModel::TYPE_XRAY)
            ->where('status', DiagnosticRequestModel::STATUS_RELEASED)
            ->where('released_at IS NOT NULL', null, false)
            ->where('released_at >=', $since)
            ->get()
            ->getResultArray();

        $minutes = [];
        foreach ($rows as $r) {
            if ($r['m'] !== null && (int) $r['m'] >= 0) {
                $minutes[] = (int) $r['m'];
            }
        }
        sort($minutes);

        $n        = count($minutes);
        $quantile = static function (float $q) use ($minutes, $n): ?float {
            if ($n === 0) { return null; }
            $pos  = ($n - 1) * $q;
            $low  = (int) floor($pos);
            $high = (int) ceil($pos);
            return $minutes[$low] + ($minutes[$high] - $minutes[$low]) * ($pos - $low);
        };

        $buckets = ['Under 1 h' => 0, '1–4 h' => 0, '4–24 h' => 0, 'Over 24 h' => 0];
        foreach ($minutes as $m) {
            if ($m < 60)        { $buckets['Under 1 h']++; }
            elseif ($m < 240)   { $buckets['1–4 h']++; }
            elseif ($m < 1440)  { $buckets['4–24 h']++; }
            else                { $buckets['Over 24 h']++; }
        }

        return [
            'days'    => $days,
            'count'   => $n,
            'median'  => $quantile(0.5),
            'p90'     => $quantile(0.9),
            'buckets' => $buckets,
        ];
    }

    private function getXrayRevenueSeries(array $dates, bool $cumulative): array
    {
        if (empty($dates)) { return []; }

        $db    = db_connect();
        $monthStart = date('Y-m-01');
        // Month-to-date must include paid days from before the chart window.
        $start = $cumulative ? min($dates[0], $monthStart) : $dates[0];
        $end   = end($dates);

        $rows = $db->table('payments')
            ->select('DATE(payment_date) AS d, SUM(amount_paid) AS v', false)
            ->where('payment_status', 'paid')
            ->where('request_type', DiagnosticRequestModel::TYPE_XRAY)
            ->where('DATE(payment_date) >=', $start)
            ->where('DATE(payment_date) <=', $end)
            ->groupBy('d')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $r) {
            $map[$r['d']] = (float) $r['v'];
        }

        $series = array_map(fn($d) => $map[$d] ?? 0, $dates);

        if (!$cumulative) {
            return $series;
        }

        $running = 0;
        foreach ($map as $d => $v) {
            if ($d >= $monthStart && $d < $dates[0]) {
                $running += $v;
            }
        }

        $out = [];
        foreach ($dates as $i => $d) {
            if ($d < $monthStart) {
                $out[] = 0;
                continue;
            }
            $running += $series[$i];
            $out[]    = $running;
        }
        return $out;
    }

    public function examinations()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model = new DiagnosticRequestModel();
        $type  = DiagnosticRequestModel::TYPE_XRAY;

        $departmentStatuses = $this->departmentStatuses();

        $data['examinations'] = $model
            ->where('type', $type)
            ->whereIn('status', $departmentStatuses)
            ->orderBy('created_at', 'DESC')
            ->findAll();

        $data['examinations'] = DiagnosticRequestModel::withDepartmentStatus($data['examinations'], true);
        $data['examinations'] = \App\Libraries\ResetaUpload::attachCounts($data['examinations']);
        $data['counts']       = $this->departmentCounts();
        $data['transfer']     = $this->transferPanelData();

        return view('Radiologist/examinations', $data);
    }

    /** GET radiologist/examination/prescription/{id}/{n}: the patient's prescription photo for an X-ray request. */
    public function prescription($id, $n = 1)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        return \App\Libraries\ResetaUpload::respondForRequest((int) $id, DiagnosticRequestModel::TYPE_XRAY, (int) $n);
    }

    public function viewExamination($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model = new DiagnosticRequestModel();
        $data['examination'] = $this->findXray($id);
        if ($data['examination']) {
            [$data['examination']] = DiagnosticRequestModel::withDepartmentStatus([$data['examination']], true);
        }

        if (!$data['examination']) {
            return redirect()->to(base_url('radiologist/examinations'))
                            ->with('error', 'Examination not found');
        }

        // Pass the payment state to the view so it can disable the
        // report form when the study has not been paid yet.
        $data['isPaid'] = !empty($data['examination']['is_paid']);

        // Patient booked without choosing an exam: the radiologist adds
        // it, which raises the invoice the front desk collects.
        $data['billState']      = $data['examination']['bill_state'] ?? null;
        $data['invoice']        = $data['examination']['invoice'] ?? null;
        $data['serviceCatalog'] = $data['billState'] === DiagnosticRequestModel::STATE_NEEDS_SERVICES
            ? $this->departmentCatalog() : [];
        $data['visitReason'] = '';
        if ($data['billState'] === DiagnosticRequestModel::STATE_NEEDS_SERVICES && !empty($data['examination']['appointment_id'])) {
            $appointment         = (new AppointmentModel())->find((int) $data['examination']['appointment_id']);
            $data['visitReason'] = (string) ($appointment['visit_reason'] ?? '');
        }

        // Set when another radiologist has this study; saving is refused.
        $data['assignedTo'] = DiagnosticRequestModel::assignedToOther($data['examination'], PaymentModel::currentStaffId());

        // Earlier X-ray studies for this patient, for the Compare button.
        $data['pastCount'] = count($model->patientHistory($data['examination'], DiagnosticRequestModel::TYPE_XRAY));

        return view('Radiologist/view_examination', $data);
    }

    public function saveDraft($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $interpretation = $this->request->getPost('interpretation');

        try {
            $model       = new DiagnosticRequestModel();
            $examination = $this->findXray($id);

            if (!$examination) {
                return redirect()->to(base_url('radiologist/examinations'))
                                ->with('error', 'Examination not found');
            }

            // Payment precondition.
            if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_XRAY)) {
                return redirect()->to(base_url('radiologist/examinations'))
                                ->with('error', 'This study has not been paid yet. '
                                    . 'The receptionist must click Start before the report can be written.');
            }

            if ($blocked = $this->assignedElsewhere($examination)) return $blocked;

            if ($examination['status'] === 'released') {
                return redirect()->to(base_url('radiologist/examination/view/' . $id))
                                ->with('error', 'This report has already been released and cannot be edited.');
            }

            // Preserve an already-advanced status. Only a `pending`
            // request is moved to `in_progress` by saving a draft.
            $status = $examination['status'] === DiagnosticRequestModel::STATUS_PENDING
                ? DiagnosticRequestModel::STATUS_IN_PROGRESS
                : $examination['status'];

            $update = [
                'interpretation' => $interpretation,
                'findings'       => '',   // merged into the one Findings / Impression field
                'status'         => $status,
            ];
            if (($comparison = $this->comparisonToSave($examination)) !== null) {
                $update['comparison'] = $comparison;
            }

            if (empty($examination['radiologist_name'])) {
                $update['radiologist_name'] = PaymentModel::currentCashierName();
                $update['radiologist_id']   = PaymentModel::currentStaffId();
            }

            $model->update($id, $update);

            return redirect()->to($this->reportReturnUrl((int) $id))
                            ->with('success', 'Draft saved. Complete it when the findings / impression is filled.');

        } catch (\Exception $e) {
            log_message('error', 'Save draft error: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Error saving draft');
        }
    }

    public function saveFindings($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $interpretation = trim((string) $this->request->getPost('interpretation'));

        try {
            $model       = new DiagnosticRequestModel();
            $examination = $this->findXray($id);

            if (!$examination) {
                return redirect()->to(base_url('radiologist/examinations'))
                                ->with('error', 'Examination not found');
            }

            // Payment precondition.
            if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_XRAY)) {
                return redirect()->to(base_url('radiologist/examinations'))
                                ->with('error', 'This study has not been paid yet. '
                                    . 'The receptionist must click Start before the report can be saved.');
            }

            if ($blocked = $this->assignedElsewhere($examination)) return $blocked;

            if ($examination['status'] === 'released') {
                return redirect()->to(base_url('radiologist/examination/view/' . $id))
                                ->with('error', 'This report has already been released and cannot be edited.');
            }

            if ($interpretation === '') {
                return redirect()->to(base_url('radiologist/examination/view/' . $id))
                                ->with('error', 'Cannot complete this report: Findings / Impression must not be empty. Use Save draft to keep working.');
            }

            $update = [
                'interpretation' => $interpretation,
                'findings'       => '',   // merged into the one Findings / Impression field
                'status'         => 'completed',
            ];
            if (($comparison = $this->comparisonToSave($examination)) !== null) {
                $update['comparison'] = $comparison;
            }

            if (empty($examination['radiologist_name'])) {
                $update['radiologist_name'] = PaymentModel::currentCashierName();
                $update['radiologist_id']   = PaymentModel::currentStaffId();
            }

            $model->update($id, $update);

            return redirect()->to($this->reportReturnUrl((int) $id))
                            ->with('success', 'Report completed. Ready to release.');

        } catch (\Exception $e) {
            log_message('error', 'Save findings error: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Error saving report');
        }
    }

    /* ============================================================
       RADIOLOGY REPORT — workload / turnaround for the x-ray room.
       Logic lives in HandlesDepartmentReports; this is the config.
       GET: range, from, to, radiologist, export=csv (page), annex=0 (paper)
       ============================================================ */
    protected function reportDepartment(): array
    {
        return [
            'type'         => DiagnosticRequestModel::TYPE_XRAY,
            'base'         => 'radiologist',
            'view'         => 'Radiologist/reports',
            'staffParam'   => 'radiologist',
            'tat'          => ['stat' => 2, 'urgent' => 4, 'routine' => 24],   // hours, by priority
            'name'         => 'Radiology',
            'unitName'     => 'Department of Radiology',
            'title'        => 'Radiology Workload & Turnaround Report',
            'paperTitle'   => 'Radiology Report',
            'prefix'       => 'XR',
            'case'         => ['study', 'studies'],
            'item'         => ['exam', 'exams'],
            'staff'        => ['Radiologist', 'radiologists'],
            'status'       => [
                'pending' => 'Awaiting reading', 'in_progress' => 'Reading', 'draft' => 'Draft saved',
                'completed' => 'Awaiting release', 'released' => 'Released',
            ],
            'revenueLabel' => 'X-ray revenue',
            'worklist'     => 'radiologist/examinations',
            'open'         => 'radiologist/examination/view/',
            'print'        => 'radiologist/examination/print/',
            'images'       => true,
            'sections'     => false,
            'signs'        => [['Prepared by', 'Radiologist'], ['Reviewed by', 'Chief Radiologist'], ['Noted by', 'Medical Director']],
        ];
    }

    public function reports()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        return $this->departmentReportPage();
    }

    /** Printable A4 radiology report for the same filters as reports(). */
    public function reportPaper()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        return $this->departmentReportPaper();
    }

    public function printResult($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model = new DiagnosticRequestModel();
        $examination = $this->findXray($id);

        if (!$examination) {
            return redirect()->to(base_url('radiologist/examinations'))
                            ->with('error', 'Examination not found');
        }

        $data['examination'] = $examination;

        $radiologistName = trim((string) ($examination['radiologist_name'] ?? ''));

        if ($radiologistName === '') {
            $radiologistName = trim((string) (session()->get('full_name') ?? ''));
        }

        $data['radiologist_license'] = '';

        if ($radiologistName !== '') {
            $userModel = new UserModel();
            $radiologistUser = $userModel
                ->where('full_name', $radiologistName)
                ->where('role', 'radiologist')
                ->first();

            if ($radiologistUser && !empty($radiologistUser['prc_license'])) {
                $data['radiologist_license'] = trim((string) $radiologistUser['prc_license']);
            }
        }

        return view('Radiologist/print_result', $data);
    }

    /**
     * The Comparison line to store, or null when the form did not send one.
     * With no earlier X-ray study on file there is nothing to compare, so
     * it is always "None available." whatever was posted.
     */
    private function comparisonToSave(array $examination): ?string
    {
        $posted = $this->request->getPost('comparison');
        if ($posted === null) {
            return null;
        }
        $history = (new DiagnosticRequestModel())->patientHistory($examination, DiagnosticRequestModel::TYPE_XRAY);
        return $history === [] ? \App\Controllers\Compare::comparisonLine([]) : trim((string) $posted);
    }

    /**
     * Where a report save goes back to: the comparison page when the
     * radiologist wrote the report there (keeping the picked studies),
     * otherwise the examination page.
     */
    private function reportReturnUrl(int $id): string
    {
        if ($this->request->getPost('back') !== 'compare') {
            return base_url('radiologist/examination/view/' . $id);
        }
        $with = array_map('intval', (array) ($this->request->getPost('with') ?? []));
        return base_url('radiologist/compare/xray/' . $id) . '?' . http_build_query(['picked' => 1, 'with' => $with]);
    }

    /**
     * Save the Impression text that came along with an image
     * upload or removal, as a draft. Same rules as saveDraft(): the status
     * is never moved backwards and the radiologist is credited on first save.
     * Does nothing if the form did not send the text or it is unchanged.
     */
    private function keepTypedReport(array $examination): void
    {
        $interpretation = $this->request->getPost('interpretation');
        $comparison     = $this->comparisonToSave($examination);

        if ($interpretation === null && $comparison === null) {
            return;
        }

        $update = [];
        if ($interpretation !== null && trim((string) $interpretation) !== DiagnosticRequestModel::xrayReportText($examination)) {
            $update['interpretation'] = (string) $interpretation;
            $update['findings']       = '';
        }
        if ($comparison !== null && $comparison !== (string) ($examination['comparison'] ?? '')) {
            $update['comparison'] = $comparison;
        }
        if ($update === []) {
            return;
        }

        if (($examination['status'] ?? '') === DiagnosticRequestModel::STATUS_PENDING) {
            $update['status'] = DiagnosticRequestModel::STATUS_IN_PROGRESS;
        }
        if (empty($examination['radiologist_name'])) {
            $update['radiologist_name'] = PaymentModel::currentCashierName();
            $update['radiologist_id']   = PaymentModel::currentStaffId();
        }

        (new DiagnosticRequestModel())->update((int) $examination['id'], $update);
    }

    public function uploadImage($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $model       = new DiagnosticRequestModel();
        $examination = $this->findXray($id);

        if (!$examination) {
            return redirect()->back()->with('error', 'Examination not found.');
        }

        // Payment precondition — a study that hasn't been paid cannot
        // have images uploaded against it.
        if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_XRAY)) {
            return redirect()->back()->with('error', 'This study has not been paid yet.');
        }

        if ($blocked = $this->assignedElsewhere($examination)) return $blocked;

        if (($examination['status'] ?? '') === 'released') {
            return redirect()->back()->with('error', 'This report has already been released. Images can no longer be changed.');
        }

        // Uploading / removing an image reloads the page; keep whatever
        // was typed in the Impression instead of losing it.
        $this->keepTypedReport($examination);

        $files = $this->request->getFileMultiple('xray_images');

        if (empty($files) || !is_array($files)) {
            return redirect()->back()->with('error', 'No images selected.');
        }

        $existing = [];
        if (!empty($examination['image_paths'])) {
            $decoded = json_decode($examination['image_paths'], true);
            if (is_array($decoded)) {
                $existing = array_values(array_filter($decoded, 'is_string'));
            }
        } elseif (!empty($examination['image_path'])) {
            $existing = [$examination['image_path']];
        }

        $remainingSlots = 5 - count($existing);
        if ($remainingSlots <= 0) {
            return redirect()->back()->with('error', 'This study already has the maximum of 5 images. Remove one before uploading another.');
        }

        $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $allowedExt  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        $uploadDir = FCPATH . 'uploads/xray';

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            log_message('error', 'Upload directory could not be created: ' . $uploadDir);
            return redirect()->back()->with('error', 'Server could not prepare the upload directory.');
        }

        $added   = [];
        $skipped = 0;

        foreach ($files as $file) {
            if (count($added) >= $remainingSlots) {
                $skipped++;
                continue;
            }

            if (!$file || !$file->isValid() || $file->hasMoved()) {
                $skipped++;
                continue;
            }

            $mime = $file->getMimeType();
            $ext  = strtolower($file->getExtension());

            if (!in_array($mime, $allowedMime, true) || !in_array($ext, $allowedExt, true)) {
                $skipped++;
                continue;
            }

            $newName = 'xray_' . $id . '_' . bin2hex(random_bytes(6)) . '.' . $ext;

            try {
                $file->move($uploadDir, $newName);
            } catch (\Exception $e) {
                log_message('error', 'Move failed for examination ' . $id . ': ' . $e->getMessage());
                $skipped++;
                continue;
            }

            $added[] = 'uploads/xray/' . $newName;
        }

        if (empty($added)) {
            return redirect()->back()->with('error', 'No valid image was uploaded. Accepted formats: JPEG, PNG, GIF, WEBP.');
        }

        $allPaths = array_merge($existing, $added);

        $model->update($id, [
            'image_path'  => $allPaths[0],
            'image_paths' => json_encode(array_values($allPaths)),
        ]);

        $count = count($added);
        $msg   = $count === 1
            ? 'Image uploaded'
            : $count . ' images uploaded';

        if ($skipped > 0) {
            $msg .= '. ' . $skipped . ' skipped (wrong type or over the 5-image limit)';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function removeImage($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $path = (string) $this->request->getPost('image_path');
        if ($path === '') {
            return redirect()->back()->with('error', 'No image specified.');
        }

        $model       = new DiagnosticRequestModel();
        $examination = $this->findXray($id);

        if (!$examination) {
            return redirect()->back()->with('error', 'Examination not found.');
        }

        if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_XRAY)) {
            return redirect()->back()->with('error', 'This study has not been paid yet.');
        }

        if ($blocked = $this->assignedElsewhere($examination)) return $blocked;

        if (($examination['status'] ?? '') === 'released') {
            return redirect()->back()->with('error', 'This report has already been released. Images can no longer be changed.');
        }

        // Uploading / removing an image reloads the page; keep whatever
        // was typed in the Impression instead of losing it.
        $this->keepTypedReport($examination);

        $paths = [];
        if (!empty($examination['image_paths'])) {
            $decoded = json_decode($examination['image_paths'], true);
            if (is_array($decoded)) {
                $paths = array_values(array_filter($decoded, 'is_string'));
            }
        } elseif (!empty($examination['image_path'])) {
            $paths = [$examination['image_path']];
        }

        // Only ever delete a file this examination actually references.
        if (!in_array($path, $paths, true)) {
            return redirect()->back()->with('error', 'That image does not belong to this examination.');
        }

        $paths = array_values(array_filter($paths, static fn ($p) => $p !== $path));

        // Keep the file while another study still points at it.
        $sharedElsewhere = db_connect()->table('diagnostic_requests')
            ->where('id !=', (int) $id)
            ->groupStart()
                ->where('image_path', $path)
                ->orLike('image_paths', json_encode($path), 'both', null, true)
                ->orLike('image_paths', $path, 'both', null, true)
            ->groupEnd()
            ->countAllResults() > 0;

        $normalized = str_replace('\\', '/', $path);
        if (!$sharedElsewhere && str_starts_with($normalized, 'uploads/xray/') && !str_contains($normalized, '..')) {
            $full = FCPATH . $normalized;
            if (is_file($full)) {
                @unlink($full);
            }
        }

        $model->update($id, [
            'image_path'  => $paths[0] ?? null,
            'image_paths' => empty($paths) ? null : json_encode($paths),
        ]);

        return redirect()->back()->with('success', 'Image removed.');
    }

    public function releaseResult($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        try {
            $model       = new DiagnosticRequestModel();
            $examination = $this->findXray($id);

            if (!$examination) {
                return redirect()->to(base_url('radiologist/examinations'))
                                ->with('error', 'Examination not found');
            }

            // Payment precondition.
            if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_XRAY)) {
                return redirect()->to(base_url('radiologist/examinations'))
                                ->with('error', 'This study has not been paid yet.');
            }

            if ($blocked = $this->assignedElsewhere($examination)) return $blocked;

            if ($examination['status'] === 'released') {
                return redirect()->to(base_url('radiologist/examination/view/' . $id))
                                ->with('error', 'This result has already been released.');
            }

            if (DiagnosticRequestModel::xrayReportText($examination) === '') {
                return redirect()->to(base_url('radiologist/examination/view/' . $id))
                                ->with('error', 'Cannot release: Findings / Impression must be filled first.');
            }

            // Same order as the page: Save report first, then release.
            if ($examination['status'] !== DiagnosticRequestModel::STATUS_COMPLETED) {
                return redirect()->to(base_url('radiologist/examination/view/' . $id))
                                ->with('error', 'Cannot release yet: click Save report first.');
            }

            $update = [
                'status'      => 'released',
                'released_at' => date('Y-m-d H:i:s'),
            ];

            if (empty($examination['radiologist_name'])) {
                $update['radiologist_name'] = PaymentModel::currentCashierName();
                $update['radiologist_id']   = PaymentModel::currentStaffId();
            }

            $model->update($id, $update);

            NotificationModel::notify(
                'xray',
                'X-ray Result Released',
                'X-ray result released for patient ' . $examination['patient_name'],
                $id,
                'radiologist/examination/view/' . $id
            );

            return redirect()->to(base_url('radiologist/examinations'))
                            ->with('success', 'Result released. Ready to print at the front desk.');

        } catch (\Exception $e) {
            log_message('error', 'Release result error: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Error releasing result');
        }
    }
}