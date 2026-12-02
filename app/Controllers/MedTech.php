<?php

namespace App\Controllers;

use App\Models\AppointmentModel;
use App\Models\DiagnosticRequestModel;
use App\Models\LabResultModel;
use App\Models\NotificationModel;
use App\Models\PaymentModel;
use App\Models\ServiceModel;
use App\Models\UserModel;
use App\Controllers\Concerns\HandlesDepartmentReports;
use App\Controllers\Concerns\HandlesPatientTransfers;
use App\Controllers\Concerns\HandlesRequestServices;

class MedTech extends BaseController
{
    use HandlesDepartmentReports;
    use HandlesPatientTransfers;
    use HandlesRequestServices;

    protected function transferType(): string { return DiagnosticRequestModel::TYPE_LAB; }
    protected function transferBase(): string { return 'medtech'; }
    protected function transferHome(): string { return 'medtech/requests'; }
    protected function requestViewPath(int $id): string { return 'medtech/request/view/' . $id; }

    private function checkAuth()
    {
        if (!session()->get('is_logged_in')) {
            return redirect()->to(base_url('login'));
        }

        $role = session()->get('role');
        if ($role !== 'med_tech' && $role !== 'technologist') {
            return redirect()->to((new NotificationModel())->dashboardFor($role));
        }
        return null;
    }

    /** A laboratory request by id; X-ray rows are never reachable from here. */
    private function findLab($id): ?array
    {
        return (new DiagnosticRequestModel())
            ->where('id', (int) $id)
            ->where('type', DiagnosticRequestModel::TYPE_LAB)
            ->first();
    }

    /** Who processed the request: set once, by the first med tech to save it. */
    private function stampTechnologist(array $request, array $update): array
    {
        if (trim((string) ($request['med_tech_name'] ?? '')) === '') {
            $update['med_tech_name'] = PaymentModel::currentCashierName();
            $update['med_tech_id']   = PaymentModel::currentStaffId();
        }
        return $update;
    }

    /** Refuse the write when the front desk assigned this request to another med tech. */
    private function assignedElsewhere(array $request)
    {
        $owner = DiagnosticRequestModel::assignedToOther($request, PaymentModel::currentStaffId());
        if ($owner === null) {
            return null;
        }
        return redirect()->to(base_url('medtech/request/view/' . (int) $request['id']))
                        ->with('error', 'This request is assigned to ' . $owner . '. Only they can work on it.');
    }

    private function departmentStatuses(): array
    {
        return [
            DiagnosticRequestModel::STATUS_IN_PROGRESS,
            DiagnosticRequestModel::STATUS_DRAFT,
            DiagnosticRequestModel::STATUS_COMPLETED,
            DiagnosticRequestModel::STATUS_RELEASED,
        ];
    }

    /**
     * ------------------------------------------------------------------
     * Payment precondition helper.
     *
     * The receptionist's "Start" button is the only entry point that
     * writes a payments row. Every department-side writer must check
     * this first, otherwise the diagnostic request can advance past
     * `pending` without any money being recorded — exactly the bug
     * that created the historical orphan rows.
     * ------------------------------------------------------------------
     */
    private function requestIsPaid(int $id, string $type = DiagnosticRequestModel::TYPE_LAB): bool
    {
        return DiagnosticRequestModel::isPaid($id, $type);
    }

    // =============================================
    // DASHBOARD
    // =============================================
    public function dashboard()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labRequestModel = new DiagnosticRequestModel();
        $labResultModel  = new LabResultModel();
        $type            = DiagnosticRequestModel::TYPE_LAB;

        // pending = paid but no med tech has saved anything on it yet
        $data['counts'] = $labRequestModel->getDepartmentCounts($type);

        $perPage = 5;
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $offset  = ($page - 1) * $perPage;

        $departmentStatuses = $this->departmentStatuses();

        $labRequestModel->resetQuery();
        $data['allRequests'] = $labRequestModel
            ->where('type', $type)
            ->whereIn('status', $departmentStatuses)
            ->orderBy('created_at', 'DESC')
            ->limit($perPage, $offset)
            ->findAll();
        $data['allRequests'] = DiagnosticRequestModel::withDepartmentStatus($data['allRequests']);

        $labRequestModel->resetQuery();
        $data['totalRequests'] = $labRequestModel
            ->where('type', $type)
            ->whereIn('status', $departmentStatuses)
            ->countAllResults();

        $data['currentPage'] = (int) $page;
        $data['perPage']     = $perPage;
        $data['totalPages']  = ceil($data['totalRequests'] / $perPage);

        $labRequestModel->resetQuery();
        $data['pendingRequests'] = $labRequestModel
            ->where('type', $type)
            ->whereIn('status', [
                DiagnosticRequestModel::STATUS_IN_PROGRESS,
                DiagnosticRequestModel::STATUS_DRAFT,
            ])
            ->orderBy('request_date', 'ASC')
            ->orderBy('created_at', 'ASC')
            ->findAll();
        $data['pendingRequests'] = DiagnosticRequestModel::withDepartmentStatus($data['pendingRequests']);

        $labRequestModel->resetQuery();
        $data['recentRequests'] = $labRequestModel
            ->where('type', $type)
            ->whereIn('status', $departmentStatuses)
            ->orderBy('created_at', 'DESC')
            ->limit(10)
            ->findAll();
        $data['recentRequests'] = DiagnosticRequestModel::withDepartmentStatus($data['recentRequests']);

        $labRequestModel->resetQuery();
        $data['todayCompleted'] = $labRequestModel
            ->where('type', $type)
            ->where('DATE(updated_at)', date('Y-m-d'))
            ->where('status', DiagnosticRequestModel::STATUS_COMPLETED)
            ->countAllResults();

        $data['intakeData']      = $this->getHourlyIntake($labRequestModel);
        $data['intakeMonthData'] = $this->getDailyIntakeMonth($labRequestModel);
        $data['sectionData']     = $this->getSectionBreakdown($labRequestModel);
        $data['turnaroundData']  = $this->getTurnaroundTimes($labRequestModel, $labResultModel);
        $data['serviceCatalog']  = $this->getAvailableServices();

        $data['kpiTrends'] = $this->getKpiTrends(14, (int) ($data['counts']['total'] ?? 0));

        return view('MedTech/dashboard', $data);
    }

    private function getKpiTrends(int $days, int $totalRequests): array
    {
        $db    = db_connect();
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $end   = date('Y-m-d');
        $type  = DiagnosticRequestModel::TYPE_LAB;

        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = date('Y-m-d', strtotime($start . ' +' . $i . ' days'));
        }

        $series = function (string $dateExpr, string $valueExpr, array $where = [], array $whereIn = []) use ($db, $dates, $start, $end, $type) {
            $b = $db->table('diagnostic_requests')
                ->select("$dateExpr AS d, $valueExpr AS v", false)
                ->where('type', $type)
                ->where("$dateExpr >=", $start)
                ->where("$dateExpr <=", $end);
            foreach ($where as $col => $val) {
                // a null value means $col is a raw SQL condition
                $val === null ? $b->where($col, null, false) : $b->where($col, $val);
            }
            foreach ($whereIn as $col => $vals) {
                $b->whereIn($col, $vals);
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
        $running  = $totalRequests - array_sum($newTotal);
        foreach ($newTotal as $n) {
            $running += $n;
            $total[]  = $running;
        }

        $pending     = $series('DATE(created_at)', 'COUNT(*)', [DiagnosticRequestModel::untouchedSql($type) => null]);
        $inProgress  = $series('DATE(created_at)', 'COUNT(*)', ['status' => 'in_progress', 'NOT ' . DiagnosticRequestModel::untouchedSql($type) => null]);
        $draft       = $series('DATE(created_at)', 'COUNT(*)', ['status' => 'draft']);
        $completed   = $series('DATE(updated_at)', 'COUNT(*)', ['status' => 'completed']);
        $released    = $series('DATE(released_at)', 'COUNT(*)', ['status' => 'released']);

        $inQueue = [];
        for ($i = 0; $i < $days; $i++) {
            $inQueue[] = ($pending[$i] ?? 0) + ($inProgress[$i] ?? 0) + ($draft[$i] ?? 0);
            $inProgress[$i] = ($inProgress[$i] ?? 0) + ($draft[$i] ?? 0);   // drafts are in progress too
        }

        return [
            'dates'       => $dates,
            'total'       => $total,
            'pending'     => $pending,
            'in_progress' => $inProgress,
            'draft'       => $draft,
            'completed'   => $completed,
            'released'    => $released,
            'in_queue'    => $inQueue,
        ];
    }

    /** Today's lab intake per hour (00:00..23:00), one query. */
    private function getHourlyIntake($labRequestModel)
    {
        $today = date('Y-m-d');

        $rows = db_connect()->table('diagnostic_requests')
            ->select('HOUR(created_at) AS h, COUNT(*) AS n', false)
            ->where('type', DiagnosticRequestModel::TYPE_LAB)
            ->where('created_at >=', $today . ' 00:00:00')
            ->where('created_at <=', $today . ' 23:59:59')
            ->groupBy('h')
            ->get()->getResultArray();
        $byHour = array_column($rows, 'n', 'h');

        $hours  = [];
        $counts = [];
        for ($h = 0; $h <= 23; $h++) {
            $hours[]  = str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':00';
            $counts[] = (int) ($byHour[$h] ?? 0);
        }

        return [
            'labels' => $hours,
            'data'   => $counts,
        ];
    }

    /** This month's lab intake per day, one query. */
    private function getDailyIntakeMonth($labRequestModel)
    {
        $days = (int) date('t');

        $rows = db_connect()->table('diagnostic_requests')
            ->select('DAY(created_at) AS d, COUNT(*) AS n', false)
            ->where('type', DiagnosticRequestModel::TYPE_LAB)
            ->where('created_at >=', date('Y-m-01 00:00:00'))
            ->where('created_at <=', date('Y-m-t 23:59:59'))
            ->groupBy('d')
            ->get()->getResultArray();
        $byDay = array_column($rows, 'n', 'd');

        $labels = [];
        $counts = [];
        for ($day = 1; $day <= $days; $day++) {
            $labels[] = (string) $day;
            $counts[] = (int) ($byDay[$day] ?? 0);
        }

        return [
            'labels' => $labels,
            'data'   => $counts,
        ];
    }

    private function getAvailableServices()
    {
        $serviceModel = new ServiceModel();

        $labServices  = $serviceModel->getLaboratoryServices();
        $xrayServices = $serviceModel->getXrayServices();
        $counts       = $serviceModel->getCountByCategory();

        return [
            'lab'        => $labServices,
            'xray'       => $xrayServices,
            'labCount'   => $counts['laboratory'],
            'xrayCount'  => $counts['xray'],
            'otherCount' => $counts['other'],
            'total'      => $counts['total'],
        ];
    }

    /** Tests requested today per laboratory section (DiagnosticRequestModel::LAB_SECTIONS). */
    private function getSectionBreakdown($labRequestModel)
    {
        $labRequestModel->resetQuery();
        $requests = $labRequestModel
            ->select('services')
            ->where('type', DiagnosticRequestModel::TYPE_LAB)
            ->where('DATE(created_at)', date('Y-m-d'))
            ->findAll();

        $sectionCounts = [];
        foreach ($requests as $request) {
            foreach (array_filter(array_map('trim', explode(',', (string) ($request['services'] ?? '')))) as $test) {
                $section = DiagnosticRequestModel::labSection($test);
                $sectionCounts[$section] = ($sectionCounts[$section] ?? 0) + 1;
            }
        }
        arsort($sectionCounts);

        return [
            'labels' => array_keys($sectionCounts),
            'data'   => array_values($sectionCounts),
        ];
    }

    /**
     * Average request-to-release time per laboratory section over the last
     * $days days. Tests are grouped with DiagnosticRequestModel::labSection(),
     * the same whole-word map as "Volume by section", so both charts agree.
     * A request with tests in two sections counts once toward each.
     * Sections requested in the window but not yet released come back with avg 0.
     */
    private function getTurnaroundTimes($labRequestModel, $labResultModel, int $days = 30)
    {
        /* Target minutes per section (routine, non-STAT) */
        $targets = [
            'Hematology'   => 60,
            'Urinalysis'   => 60,
            'Microscopy'   => 60,
            'Coagulation'  => 90,
            'Chemistry'    => 120,
            'Serology'     => 120,
            'Thyroid'      => 240,
            'Microbiology' => 1440,
            'Other'        => 120,
        ];

        $since = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
        $rows  = db_connect()->table('diagnostic_requests')
            ->select('services, status, created_at, released_at')
            ->where('type', DiagnosticRequestModel::TYPE_LAB)
            ->where('created_at >=', $since)
            ->get()->getResultArray();

        $minutes = [];   // section => [minutes, ...]
        $seen    = [];   // section => true
        foreach ($rows as $row) {
            $sections = [];
            foreach (array_filter(array_map('trim', explode(',', (string) ($row['services'] ?? '')))) as $test) {
                $sections[DiagnosticRequestModel::labSection($test)] = true;
            }

            $released = ($row['status'] ?? '') === DiagnosticRequestModel::STATUS_RELEASED && !empty($row['released_at'])
                ? strtotime($row['released_at']) - strtotime((string) $row['created_at'])
                : null;

            foreach (array_keys($sections) as $section) {
                $seen[$section] = true;
                if ($released !== null && $released > 0) {
                    $minutes[$section][] = $released / 60;
                }
            }
        }

        $result = [];
        foreach (array_keys($seen) as $section) {
            $list = $minutes[$section] ?? [];
            $result[] = [
                'name'   => $section,
                'avg'    => $list ? (int) round(array_sum($list) / count($list)) : 0,
                'count'  => count($list),
                'target' => $targets[$section] ?? 120,
            ];
        }

        return $result;
    }

    // =============================================
    // LABORATORY REQUESTS LIST
    // =============================================
    public function requests()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labRequestModel = new DiagnosticRequestModel();
        $status          = $this->request->getGet('status');
        $type            = DiagnosticRequestModel::TYPE_LAB;

        $departmentStatuses = $this->departmentStatuses();

        $labRequestModel->resetQuery();
        $data['requests'] = DiagnosticRequestModel::withDepartmentStatus(
            $labRequestModel
                ->where('type', $type)
                ->whereIn('status', $departmentStatuses)
                ->orderBy('request_date', 'DESC')
                ->orderBy('created_at', 'DESC')
                ->findAll(),
            true
        );

        // ?status= filters on the department view (pending = untouched)
        $allowed = array_merge(['pending'], $departmentStatuses);
        if ($status !== null && $status !== '' && in_array($status, $allowed, true)) {
            $data['requests'] = array_values(array_filter(
                $data['requests'],
                static fn ($r) => in_array($status, DiagnosticRequestModel::statusTags($r['status']), true)
            ));
        }
        $data['requests']      = \App\Libraries\ResetaUpload::attachCounts($data['requests']);
        $data['currentStatus'] = $status;
        $data['counts']        = $labRequestModel->getDepartmentCounts($type);
        $data['transfer']      = $this->transferPanelData();

        return view('MedTech/requests', $data);
    }

    /** GET medtech/request/prescription/{id}/{n}: the patient's prescription photo for a lab request. */
    public function prescription($id, $n = 1)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        return \App\Libraries\ResetaUpload::respondForRequest((int) $id, DiagnosticRequestModel::TYPE_LAB, (int) $n);
    }

    // =============================================
    // VIEW LAB REQUEST
    // =============================================
    public function viewRequest($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labRequestModel  = new DiagnosticRequestModel();
        $labResultModel   = new LabResultModel();
        $appointmentModel = new AppointmentModel();

        $request = $this->findLab($id);
        if (!$request) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'Laboratory request not found');
        }

        $savedResults = $labResultModel->getByRequest($id);

        $rows = $labResultModel->mergeTemplateWithSaved(
            $request['lab_services'] ?? '',
            $savedResults
        );

        [$data['request']]   = DiagnosticRequestModel::withDepartmentStatus([$request], true);
        // find(null) would return every appointment, so walk-ins get null.
        $data['appointment'] = !empty($request['appointment_id']) ? $appointmentModel->find($request['appointment_id']) : null;
        $data['results']     = $rows;

        // What the patient was ordered, each with its lab section (Chemistry, Hematology…)
        $data['orderedServices'] = array_map(
            static fn (string $s) => ['name' => $s, 'section' => $labResultModel->sectionFor($s)],
            array_values(array_filter(array_map('trim', explode(',', (string) ($request['lab_services'] ?? ''))), 'strlen'))
        );
        $data['statusClass'] = [
            'pending'     => 'warning',
            'in_progress' => 'primary',
            'draft'       => 'secondary',
            'completed'   => 'success',
            'released'    => 'info',
        ];

        // Pass a flag so the view can disable inputs when the request
        // is not yet paid. This is the same invariant the controller
        // enforces, surfaced at the UI level so the tech never wastes
        // time typing results they cannot save.
        $data['isPaid'] = !empty($request['is_paid']);

        // Patient booked without choosing tests: the med tech adds them,
        // which raises the invoice the front desk collects.
        $data['billState']      = $request['bill_state'] ?? null;
        $data['invoice']        = $request['invoice'] ?? null;
        $data['serviceCatalog'] = $data['billState'] === DiagnosticRequestModel::STATE_NEEDS_SERVICES
            ? $this->departmentCatalog() : [];

        // Set when another med tech has this request; saving is refused.
        $data['assignedTo'] = DiagnosticRequestModel::assignedToOther($request, PaymentModel::currentStaffId());

        // Earlier lab results for this patient, for the Compare button.
        $data['pastCount'] = count($labRequestModel->patientHistory($request, DiagnosticRequestModel::TYPE_LAB));

        return view('MedTech/view_request', $data);
    }

    // =============================================
    // GET TEST TEMPLATE (AJAX)
    // =============================================
    public function getTemplate($template)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labResultModel = new LabResultModel();
        $templates      = $labResultModel->getTestTemplates();

        $data = $templates[$template] ?? [];

        return $this->response->setJSON($data);
    }

    // =============================================
    // SAVE RESULTS (draft / in_progress)
    // =============================================
    public function saveResults($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labRequestModel = new DiagnosticRequestModel();
        $labResultModel  = new LabResultModel();

        $request = $this->findLab($id);
        if (!$request) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'Laboratory request not found');
        }

        // Payment precondition: a request that has not been paid must
        // never leave `pending`. The receptionist's Start button is the
        // only writer of payments rows.
        if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_LAB)) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'This request has not been paid yet. '
                                . 'The receptionist must click Start before results can be entered.');
        }

        if ($blocked = $this->assignedElsewhere($request)) return $blocked;

        $testNames = $this->request->getPost('test_name') ?? [];
        $results   = $this->request->getPost('result') ?? [];
        $units     = $this->request->getPost('unit') ?? [];
        $ranges    = $this->request->getPost('reference_range') ?? [];
        $flags     = $this->request->getPost('flag') ?? [];

        $resultData = [];
        foreach ($testNames as $index => $testName) {
            if (!empty($testName)) {
                $resultData[] = [
                    'test_name'       => $testName,
                    'result'          => $results[$index] ?? '',
                    'unit'            => $units[$index] ?? '',
                    'reference_range' => $ranges[$index] ?? '',
                    'flag'            => $flags[$index] ?? 'normal',
                ];
            }
        }

        $labResultModel->saveResults($id, $resultData, false);

        // Only advance a `pending` request to `in_progress`. Never
        // overwrite a later status (completed, released, draft).
        $update = $request['status'] === DiagnosticRequestModel::STATUS_PENDING
            ? ['status' => DiagnosticRequestModel::STATUS_IN_PROGRESS]
            : [];
        $update = $this->stampTechnologist($request, $update);
        if ($update !== []) {
            $labRequestModel->update($id, $update);
        }

        return redirect()->to(base_url('medtech/request/view/' . $id))
                        ->with('success', 'Results saved');
    }

    // =============================================
    // SAVE FINDINGS & REMARKS
    // =============================================
    public function saveFindings($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labRequestModel = new DiagnosticRequestModel();
        $request         = $this->findLab($id);

        if (!$request) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'Laboratory request not found');
        }

        // Payment precondition.
        if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_LAB)) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'This request has not been paid yet. '
                                . 'The receptionist must click Start before findings can be saved.');
        }

        if ($blocked = $this->assignedElsewhere($request)) return $blocked;

        $findings = $this->request->getPost('findings');
        $remarks  = $this->request->getPost('remarks');
        $action   = $this->request->getPost('action') ?? 'save';

        $status = DiagnosticRequestModel::STATUS_DRAFT;
        if ($action === 'complete') {
            $status = DiagnosticRequestModel::STATUS_COMPLETED;
        }

        $labRequestModel->update($id, $this->stampTechnologist($request, [
            'findings' => $findings,
            'remarks'  => $remarks,
            'status'   => $status,
        ]));

        $message = $action === 'complete'
            ? 'Findings completed'
            : 'Draft saved';

        return redirect()->to(base_url('medtech/request/view/' . $id))
                        ->with('success', $message);
    }

    // =============================================
    // RELEASE RESULT (simple path)
    // =============================================
    public function releaseResult($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labRequestModel = new DiagnosticRequestModel();
        $labResultModel  = new LabResultModel();

        $request = $this->findLab($id);
        if (!$request) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'Laboratory request not found');
        }

        // Payment precondition.
        if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_LAB)) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'This request has not been paid yet.');
        }

        if ($blocked = $this->assignedElsewhere($request)) return $blocked;

        $results = $labResultModel->getByRequest($id);
        if (empty($results)) {
            return redirect()->back()->with('error', 'Please enter test results first');
        }

        $labRequestModel->update($id, $this->stampTechnologist($request, [
            'status'      => DiagnosticRequestModel::STATUS_RELEASED,
            'released_at' => date('Y-m-d H:i:s'),
        ]));

        NotificationModel::notify(
            'lab',
            'Laboratory Result Released',
            'Laboratory result released for patient ' . $request['patient_name'],
            $id,
            'medtech/request/view/' . $id
        );

        return redirect()->to(base_url('medtech/request/view/' . $id))
                        ->with('success', 'Result released');
    }

    // =============================================
    // RELEASE DIRECTLY (the main form handler)
    // =============================================
    public function releaseDirectly($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $labRequestModel = new DiagnosticRequestModel();
        $labResultModel  = new LabResultModel();

        $request = $this->findLab($id);
        if (!$request) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'Laboratory request not found');
        }

        // Payment precondition.
        if (!$this->requestIsPaid((int) $id, DiagnosticRequestModel::TYPE_LAB)) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'This request has not been paid yet. '
                                . 'The receptionist must click Start before results can be released.');
        }

        if ($blocked = $this->assignedElsewhere($request)) return $blocked;

        $action = (string) ($this->request->getPost('submit_action') ?? 'save');
        if (!in_array($action, ['save', 'complete', 'release'], true)) {
            $action = 'save';
        }

        $testNames = $this->request->getPost('test_name') ?? [];
        $results   = $this->request->getPost('result') ?? [];
        $units     = $this->request->getPost('unit') ?? [];
        $ranges    = $this->request->getPost('reference_range') ?? [];
        $flags     = $this->request->getPost('flag') ?? [];
        $findings  = $this->request->getPost('findings');
        $remarks   = $this->request->getPost('remarks');

        $resultData = [];
        foreach ($testNames as $index => $testName) {
            if (!empty($testName)) {
                $resultData[] = [
                    'test_name'       => $testName,
                    'result'          => $results[$index] ?? '',
                    'unit'            => $units[$index] ?? '',
                    'reference_range' => $ranges[$index] ?? '',
                    'flag'            => $flags[$index] ?? 'normal',
                ];
            }
        }

        if ($action === 'release') {
            $errors  = [];
            $hasData = false;

            foreach ($testNames as $index => $testName) {
                if (!empty($testName)) {
                    $hasData = true;
                    if (empty($results[$index]) && $results[$index] !== '0') {
                        $errors[] = "Result for '{$testName}' is required";
                    }
                    // unit and reference range stay optional: qualitative tests (blood type, urinalysis colour…) have neither
                }
            }

            if (!$hasData) {
                $errors[] = 'Please enter at least one test result';
            }

            if (!empty($errors)) {
                return redirect()->back()
                                ->withInput()
                                ->with('validation_errors', $errors)
                                ->with('error', 'Please fill in all required fields before releasing');
            }
        }

        $replaceAll = ($action === 'release');
        $labResultModel->saveResults($id, $resultData, $replaceAll);

        $status = DiagnosticRequestModel::STATUS_DRAFT;
        // The result form no longer has Findings / Remarks fields; only
        // write them when a form actually sends them, so old notes survive.
        $update = array_filter(
            ['findings' => $findings, 'remarks' => $remarks],
            static fn ($v) => $v !== null
        );

        if ($action === 'complete') {
            $status = DiagnosticRequestModel::STATUS_COMPLETED;
        } elseif ($action === 'release') {
            $status = DiagnosticRequestModel::STATUS_RELEASED;
            $update['released_at'] = date('Y-m-d H:i:s');
        } else {
            // "save" — preserve the current status if it's already
            // something more advanced than draft.
            if (in_array($request['status'], [
                DiagnosticRequestModel::STATUS_COMPLETED,
                DiagnosticRequestModel::STATUS_RELEASED,
            ], true)) {
                $status = $request['status'];
            } elseif ($request['status'] === DiagnosticRequestModel::STATUS_IN_PROGRESS) {
                $status = DiagnosticRequestModel::STATUS_DRAFT;
            }
        }

        $update['status'] = $status;
        $labRequestModel->update($id, $this->stampTechnologist($request, $update));

        if ($action === 'release') {
            NotificationModel::notify(
                'lab',
                'Laboratory Result Released',
                'Laboratory result released for patient ' . $request['patient_name'],
                $id,
                'medtech/request/view/' . $id
            );

            return redirect()->to(base_url('medtech/request/view/' . $id))
                            ->with('success', 'Result released');
        }

        if ($action === 'complete') {
            return redirect()->to(base_url('medtech/request/view/' . $id))
                            ->with('success', 'Findings completed');
        }

        return redirect()->to(base_url('medtech/request/view/' . $id))
                        ->with('success', 'Draft saved');
    }

    // =============================================
    // PRINT RESULT
    // =============================================
    public function printResult($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $data['request'] = $this->findLab($id);
        if (!$data['request']) {
            return redirect()->to(base_url('medtech/requests'))
                            ->with('error', 'Laboratory request not found');
        }

        $userModel = new UserModel();

        $data['appointment'] = !empty($data['request']['appointment_id'])
            ? (new AppointmentModel())->find($data['request']['appointment_id'])
            : null;
        $data['results']     = (new LabResultModel())->getForPrint(
            (int) $id,
            (string) ($data['request']['lab_services'] ?? $data['request']['services'] ?? '')
        );

        // Sign with the technologist who processed the request; fall back
        // to the one printing it for requests saved before this was tracked.
        $signer = null;
        $name   = trim((string) ($data['request']['med_tech_name'] ?? ''));
        if ($name !== '') {
            $signer = $userModel->where('full_name', $name)->whereIn('role', ['med_tech', 'technologist'])->first();
        }
        $data['technologistUser'] = $signer ?: $userModel->find((int) session()->get('user_id'));
        $data['pathologistUser']  = null;

        return view('MedTech/print_result', $data);
    }

    /* ============================================================
       LABORATORY REPORT — workload / turnaround for the lab.
       Logic lives in HandlesDepartmentReports; this is the config.
       GET: range, from, to, medtech, export=csv (page), annex=0 (paper)
       ============================================================ */
    protected function reportDepartment(): array
    {
        return [
            'type'         => DiagnosticRequestModel::TYPE_LAB,
            'base'         => 'medtech',
            'view'         => 'MedTech/reports',
            'staffParam'   => 'medtech',
            'tat'          => ['stat' => 1, 'urgent' => 4, 'routine' => 24],   // hours, by priority
            'name'         => 'Laboratory',
            'unitName'     => 'Clinical Laboratory',
            'title'        => 'Laboratory Workload & Turnaround Report',
            'paperTitle'   => 'Laboratory Report',
            'prefix'       => 'LB',
            'case'         => ['request', 'requests'],
            'item'         => ['test', 'tests'],
            'staff'        => ['Medical Technologist', 'medical technologists'],
            'status'       => [
                'pending' => 'Awaiting processing', 'in_progress' => 'Processing', 'draft' => 'Draft saved',
                'completed' => 'Awaiting release', 'released' => 'Released',
            ],
            'revenueLabel' => 'Lab revenue',
            'worklist'     => 'medtech/requests',
            'open'         => 'medtech/request/view/',
            'print'        => 'medtech/request/print/',
            'images'       => false,
            'sections'     => true,
            'signs'        => [['Prepared by', 'Medical Technologist'], ['Reviewed by', 'Chief Medical Technologist'], ['Noted by', 'Pathologist']],
        ];
    }

    public function reports()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        return $this->departmentReportPage();
    }

    /** Printable A4 laboratory report for the same filters as reports(). */
    public function reportPaper()
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        return $this->departmentReportPaper();
    }
}
