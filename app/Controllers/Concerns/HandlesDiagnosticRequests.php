<?php

namespace App\Controllers\Concerns;

use App\Models\AppointmentModel;
use App\Models\DiagnosticRequestModel;
use App\Models\InvoiceModel;
use App\Models\LabResultModel;
use App\Models\NotificationModel;
use App\Models\PatientModel;
use App\Models\PaymentModel;
use App\Models\ServiceModel;
use App\Models\UserModel;

/*
 * Front-desk workflow shared by the Admin and Receptionist controllers.
 *
 * Both roles approve appointments, start (and charge) diagnostic
 * requests, print slips/results and list patients. These used to be
 * two hand-maintained copies that had drifted apart; keep the single
 * implementation here.
 */
trait HandlesDiagnosticRequests
{
    /* ---------------------------------------------------------
       WALK-IN REQUESTS (New diagnostic request form)
       --------------------------------------------------------- */

    /** Request types a form "Type" choice stands for: lab, xray, or both. */
    protected function walkInTypes(?string $choice): array
    {
        return match ($choice) {
            DiagnosticRequestModel::TYPE_LAB, DiagnosticRequestModel::TYPE_XRAY => [$choice],
            'both'  => [DiagnosticRequestModel::TYPE_LAB, DiagnosticRequestModel::TYPE_XRAY],
            default => [],
        };
    }

    /**
     * Posted services grouped by request type, for the chosen types only.
     * The form posts services[lab][] / services[xray][]; a flat services[]
     * list (older form) belongs to the single chosen type.
     *
     * @return array<string, string[]>
     */
    protected function walkInServices($posted, array $types): array
    {
        $posted  = is_array($posted) ? $posted : [];
        $grouped = isset($posted[DiagnosticRequestModel::TYPE_LAB]) || isset($posted[DiagnosticRequestModel::TYPE_XRAY]);

        $out = [];
        foreach ($types as $type) {
            $list = $grouped ? ($posted[$type] ?? []) : (count($types) === 1 ? $posted : []);
            $list = array_map(static fn($s) => trim((string) $s), is_array($list) ? $list : []);
            $out[$type] = array_values(array_unique(array_filter($list, static fn($s) => $s !== '')));
        }
        return $out;
    }

    /**
     * Referring physician per request type. Lab + X-Ray posts one per
     * request (doctor_by_type[lab] / [xray]); otherwise the single
     * doctor_name field applies.
     *
     * @return array<string, string>
     */
    protected function walkInDoctors($single, $byType, array $types): array
    {
        $byType = is_array($byType) ? $byType : [];

        $out = [];
        foreach ($types as $type) {
            $name = array_key_exists($type, $byType) ? $byType[$type] : $single;
            $out[$type] = trim((string) $name);
        }
        return $out;
    }

    /** Validation messages for services missing from any chosen type. */
    protected function walkInServiceErrors(array $servicesByType): array
    {
        if ($servicesByType === []) {
            return [];
        }
        $labels = [DiagnosticRequestModel::TYPE_LAB => 'Laboratory', DiagnosticRequestModel::TYPE_XRAY => 'X-Ray'];

        $missing = array_keys(array_filter($servicesByType, static fn(array $list) => $list === []));
        if ($missing === []) {
            return [];
        }
        if (count($servicesByType) === 1) {
            return ['Select at least one service.'];
        }
        return array_map(static fn($t) => 'Select at least one ' . $labels[$t] . ' service, or change the request type.', $missing);
    }

    /**
     * Insert one pending request per type for a walk-in patient — all or
     * nothing, so a Lab + X-Ray order never ends up half-created.
     *
     * @param array<string, string[]> $servicesByType
     * @param array{name: string, code: string, age: int|string, gender: string, email: string, phone: string} $patient
     * @param array<string, string> $doctors Referring physician per type
     * @return array<string, array{id: int, reference: string}>
     */
    protected function insertWalkInRequests(array $servicesByType, array $patient, array $doctors, string $priority): array
    {
        $model   = new DiagnosticRequestModel();
        $db      = db_connect();
        $created = [];

        $db->transBegin();
        try {
            foreach ($servicesByType as $type => $services) {
                $isXray    = $type === DiagnosticRequestModel::TYPE_XRAY;
                $reference = ($isXray ? 'XR' : 'LAB') . '-' . date('y') . '-' . strtoupper(bin2hex(random_bytes(3)));

                $ok = $model->insert([
                    'reference_number' => $reference,
                    'type'             => $type,
                    'appointment_id'   => null,
                    'patient_name'     => $patient['name'],
                    'patient_code'     => $patient['code'],
                    'age'              => $patient['age'],
                    'gender'           => $patient['gender'],
                    'email'            => $patient['email'] !== '' ? $patient['email'] : null,
                    'phone'            => $patient['phone'] !== '' ? $patient['phone'] : null,
                    'services'         => implode(', ', $services),
                    'request_date'     => date('Y-m-d'),
                    'doctor_name'      => $doctors[$type] ?? '',
                    // X-ray rows store the label, lab rows the key (existing convention).
                    'priority'         => $isXray ? ($priority === 'stat' ? 'STAT' : 'Routine') : $priority,
                    'status'           => DiagnosticRequestModel::STATUS_PENDING,
                ]);

                if (!$ok) {
                    throw new \RuntimeException('Insert failed for ' . $type . ' request: ' . implode('; ', $model->errors()));
                }
                $created[$type] = ['id' => (int) $model->getInsertID(), 'reference' => $reference];
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return $created;
    }

    /* ---------------------------------------------------------
       APPROVAL -> DIAGNOSTIC REQUESTS
       --------------------------------------------------------- */

    /**
     * Create the lab / x-ray request rows for an approved appointment.
     * Idempotent: an existing row of the same type is left alone.
     *
     * @return string[] Human-readable notes for the flash message
     */
    /**
     * Departments an appointment needs a request in: those it booked tests
     * for, or, when the patient was not sure of the test, the department
     * they chose (the med tech / radiologist then chooses and bills the tests).
     *
     * @return string[] DiagnosticRequestModel::TYPE_* values
     */
    protected function requestTypesFor(array $appointment): array
    {
        $types = [];
        if ($this->cleanServiceList($appointment['lab_services'] ?? null) !== []) {
            $types[] = DiagnosticRequestModel::TYPE_LAB;
        }
        if ($this->cleanServiceList($appointment['xray_services'] ?? null) !== []) {
            $types[] = DiagnosticRequestModel::TYPE_XRAY;
        }
        if ($types !== []) {
            return $types;
        }

        return [
            'laboratory' => [DiagnosticRequestModel::TYPE_LAB],
            'lab'        => [DiagnosticRequestModel::TYPE_LAB],
            'xray'       => [DiagnosticRequestModel::TYPE_XRAY],
            'both'       => [DiagnosticRequestModel::TYPE_LAB, DiagnosticRequestModel::TYPE_XRAY],
            // Older "not sure" bookings had no department; they took a lab slot.
            'consultation' => [DiagnosticRequestModel::TYPE_LAB],
        ][strtolower((string) ($appointment['service_type'] ?? ''))] ?? [];
    }

    /**
     * An approved appointment missing a department request it needs (e.g.
     * approved before "not sure" bookings were sent to a department).
     * The detail page then offers "Send to department", which re-runs approval.
     */
    protected function appointmentMissingRequests(array $appointment): bool
    {
        if (($appointment['status'] ?? '') !== 'approved' || empty($appointment['id'])) {
            return false;
        }
        $have = array_column(
            db_connect()->table('diagnostic_requests')->select('type')
                ->where('appointment_id', (int) $appointment['id'])->get()->getResultArray(),
            'type'
        );
        return array_diff($this->requestTypesFor($appointment), $have) !== [];
    }

    protected function createRequestsFromAppointment(array $appointment, ?string $patientCode): array
    {
        $model = new DiagnosticRequestModel();
        $notes = [];

        $departments = [
            DiagnosticRequestModel::TYPE_LAB  => ['column' => 'lab_services',  'label' => 'Lab',   'prefix' => 'LAB', 'priority' => 'routine'],
            DiagnosticRequestModel::TYPE_XRAY => ['column' => 'xray_services', 'label' => 'X-Ray', 'prefix' => 'XR',  'priority' => 'Routine'],
        ];

        $wanted = $this->requestTypesFor($appointment);

        foreach ($departments as $type => $cfg) {
            $services = $this->cleanServiceList($appointment[$cfg['column']] ?? null);
            if (!in_array($type, $wanted, true)) {
                continue;
            }

            $existing = $model->where('appointment_id', (int) $appointment['id'])
                              ->where('type', $type)
                              ->first();
            if ($existing) {
                $notes[] = $cfg['label'] . ' request already exists.';
                continue;
            }

            $model->insert([
                'reference_number' => $cfg['prefix'] . '-' . date('y') . '-' . strtoupper(bin2hex(random_bytes(3))),
                'type'             => $type,
                'appointment_id'   => (int) $appointment['id'],
                'patient_name'     => $appointment['full_name'],
                'patient_code'     => $patientCode,
                'age'              => $appointment['age'],
                'gender'           => $appointment['gender'],
                'email'            => $appointment['email'] ?? null,
                'phone'            => $appointment['phone'] ?? null,
                'services'         => $services !== [] ? implode(', ', $services) : null,
                'request_date'     => $appointment['appointment_date'] ?: date('Y-m-d'),
                'priority'         => $cfg['priority'],
                'status'           => DiagnosticRequestModel::STATUS_PENDING,
            ]);

            // The department links open /request/view/{id}, so the
            // reference must be the new request id, not the appointment id.
            NotificationModel::dispatch(
                $type,
                'New ' . $cfg['label'] . ' Request (' . (empty($appointment['is_override']) ? 'Online Booking' : 'Front Desk') . ')',
                'New ' . strtolower($cfg['label']) . ' request for ' . $appointment['full_name']
                    . ($services === [] ? ' (tests to be chosen by the department)' : ''),
                (int) $model->getInsertID(),
                null,
                true,
                $appointment['gender'] ?? null
            );

            $notes[] = $cfg['label'] . ' request created' . ($services === [] ? ' (the ' . strtolower($cfg['label']) . ' will choose the tests)' : '') . '.';
        }

        return $notes;
    }

    /** Decode a JSON service list from the appointments table into clean names. */
    protected function cleanServiceList($raw): array
    {
        $list = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?? []);
        if (! is_array($list)) {
            return [];
        }

        $out = [];
        foreach ($list as $service) {
            $service = trim(stripslashes(str_replace('\/', '/', (string) $service)));
            if ($service !== '') {
                $out[] = $service;
            }
        }
        return array_values(array_unique($out));
    }

    /* ---------------------------------------------------------
       STATUS CHANGES (the "Start" button records the payment)
       --------------------------------------------------------- */

    /**
     * Apply a status change requested from the diagnostic-requests page.
     * Returns the JSON payload for the AJAX caller. Starting a request
     * (in_progress) needs the user it is assigned to.
     */
    protected function changeDiagnosticStatus(int $id, string $type, string $status, ?int $assigneeId = null): array
    {
        $type   = strtolower($type);
        $status = strtolower($status);

        if (! in_array($type, [DiagnosticRequestModel::TYPE_LAB, DiagnosticRequestModel::TYPE_XRAY], true)) {
            return ['success' => false, 'message' => 'Unknown request type.'];
        }
        if (! in_array($status, ['pending', 'in_progress', 'completed', 'released', 'cancelled'], true)) {
            return ['success' => false, 'message' => 'Unknown status.'];
        }

        $model = new DiagnosticRequestModel();
        $row   = $model->where('id', $id)->where('type', $type)->first();

        if (! $row) {
            return ['success' => false, 'message' => 'Request not found.'];
        }

        if ($status === DiagnosticRequestModel::STATUS_IN_PROGRESS) {
            if (! $assigneeId) {
                return ['success' => false, 'message' => 'Choose who will handle this request before starting it.'];
            }
            return $this->startProcessing($row, $type, $assigneeId);
        }

        $update = ['status' => $status];
        if ($status === DiagnosticRequestModel::STATUS_RELEASED) {
            $update['released_at'] = date('Y-m-d H:i:s');
        }
        if ($status === DiagnosticRequestModel::STATUS_PENDING) {
            // Restored requests are assigned afresh when started again.
            $update += ['assigned_to_id' => null, 'assigned_to_name' => null, 'assigned_at' => null];
        }
        $model->update($id, $update);

        return ['success' => true, 'message' => 'Status updated.', 'payment_recorded' => false];
    }

    /* ---------------------------------------------------------
       ASSIGNMENT (the Start modal)
       ---------------------------------------------------------
       Start assigns a request to one available med tech / radiologist.
       A patient is handled by one user at a time, across lab and x-ray:
       while one of their requests is active, the others stay locked.
       The modal's list is only a convenience; startProcessing() checks
       everything again on the server under a per-patient lock.
       --------------------------------------------------------- */

    /**
     * What the Start modal shows for a request: the users it can be
     * assigned to with their active workload, or why it is locked.
     */
    protected function assignmentOptionsFor(int $id, string $type): array
    {
        $type = strtolower($type);
        if (! isset(DiagnosticRequestModel::ASSIGNABLE_ROLES[$type])) {
            return ['success' => false, 'message' => 'Unknown request type.'];
        }

        $model = new DiagnosticRequestModel();
        $row   = $model->where('id', $id)->where('type', $type)->first();
        if (! $row) {
            return ['success' => false, 'message' => 'Request not found.'];
        }

        $lock = $this->startLock($model, $row);
        if ($lock !== null) {
            return ['success' => true, 'locked' => true, 'message' => $lock];
        }

        $staff = $this->assignableStaff($type);
        $load  = $model->activeWorkload(array_column($staff, 'id'));
        foreach ($staff as &$user) {
            $user['workload'] = $load[$user['id']] ?? 0;
        }
        unset($user);

        // Least busy first, so the obvious choice is at the top.
        usort($staff, static fn ($a, $b) => [$a['workload'], $a['name']] <=> [$b['workload'], $b['name']]);

        return [
            'success' => true,
            'locked'  => false,
            'role'    => $type === DiagnosticRequestModel::TYPE_XRAY ? 'radiologist' : 'med tech',
            'staff'   => $staff,
        ];
    }

    /**
     * Pending requests whose Start is locked because the same patient is
     * already with someone on another request: id => message. Works on
     * the rows already loaded for the page, so it costs no queries.
     *
     * @return array<int, string>
     */
    protected function startLocks(array $rows): array
    {
        $busy = [];
        foreach ($rows as $r) {
            if (in_array($r['status'] ?? '', DiagnosticRequestModel::ACTIVE_STATUSES, true)) {
                foreach (DiagnosticRequestModel::patientKeys($r) as $key) {
                    $busy[$key] ??= $r;
                }
            }
        }

        $locks = [];
        foreach ($rows as $r) {
            if (! in_array($r['status'] ?? '', DiagnosticRequestModel::STARTABLE_STATUSES, true)) {
                continue;
            }
            foreach (DiagnosticRequestModel::patientKeys($r) as $key) {
                if (isset($busy[$key]) && (int) $busy[$key]['id'] !== (int) $r['id']) {
                    $locks[(int) $r['id']] = $this->handledByMessage($busy[$key]);
                    break;
                }
            }
        }
        return $locks;
    }

    /** Why a request can't be started right now, or null when it can. */
    private function startLock(DiagnosticRequestModel $model, array $row): ?string
    {
        $status = (string) ($row['status'] ?? '');

        if (! in_array($status, DiagnosticRequestModel::STARTABLE_STATUSES, true)) {
            return in_array($status, DiagnosticRequestModel::ACTIVE_STATUSES, true)
                ? $this->handledByMessage($row)
                : 'This request is already ' . str_replace('_', ' ', $status) . '.';
        }

        $other = $model->activeRequestForPatient($row);
        return $other ? $this->handledByMessage($other) : null;
    }

    private function handledByMessage(array $row): string
    {
        $who = DiagnosticRequestModel::handlerName($row);
        if ($who === '') {
            $who = ($row['type'] ?? '') === DiagnosticRequestModel::TYPE_XRAY ? 'the X-ray department' : 'the laboratory';
        }
        $ref = trim((string) ($row['reference_number'] ?? ''));

        return 'This patient is already being handled by ' . $who . ($ref !== '' ? ' (' . $ref . ')' : '') . '.';
    }

    /**
     * Active users of the role that reads this request type.
     *
     * @return list<array{id: int, name: string, role_label: string}>
     */
    private function assignableStaff(string $type, ?int $onlyId = null): array
    {
        $users = (new UserModel())
            ->select('id, full_name, role')
            ->whereIn('role', DiagnosticRequestModel::ASSIGNABLE_ROLES[$type])
            ->where('status', 'active')
            ->where('full_name IS NOT NULL')
            ->where('full_name <>', '');
        if ($onlyId !== null) {
            $users->where('id', $onlyId);
        }

        return array_map(static fn (array $u): array => [
            'id'         => (int) $u['id'],
            'name'       => trim((string) $u['full_name']),
            'role_label' => UserModel::roleLabel($u['role'] === 'technologist' ? 'med_tech' : $u['role']),
        ], $users->orderBy('full_name', 'ASC')->findAll());
    }

    /**
     * Assign a request and move it to in_progress, recording its payment.
     * The payment is the gate MedTech/Radiologist check before any
     * result can be entered, so the status never advances without it.
     *
     * Two front-desk users pressing Start for the same patient are
     * serialised by a per-patient lock; the second one re-checks and
     * gets a conflict. The claim itself is a compare-and-set update, so
     * a request can never end up assigned twice.
     */
    private function startProcessing(array $row, string $type, int $assigneeId): array
    {
        $db   = db_connect();
        $lock = DiagnosticRequestModel::patientLockName($row);

        if ((int) ($db->query('SELECT GET_LOCK(?, 5) AS ok', [$lock])->getRow()->ok ?? 0) !== 1) {
            return ['success' => false, 'conflict' => true, 'message' => 'Someone else is starting a request for this patient. Please try again.'];
        }

        try {
            $result = $this->assignAndStart((int) $row['id'], $type, $assigneeId);
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }

        // Start records the cash payment: the patient has now visited
        // PolyMedic. An online-booked temporary account becomes regular.
        if (!empty($result['success'])) {
            \App\Models\PatientAccountModel::visitedFromRequest($row);
        }

        return $result;
    }

    private function assignAndStart(int $id, string $type, int $assigneeId): array
    {
        $model        = new DiagnosticRequestModel();
        $paymentModel = new PaymentModel();
        $db           = db_connect();

        // Re-read under the lock: what the modal showed may be stale.
        $row = $model->where('id', $id)->where('type', $type)->first();
        if (! $row) {
            return ['success' => false, 'message' => 'Request not found.'];
        }

        $lock = $this->startLock($model, $row);
        if ($lock !== null) {
            return ['success' => false, 'conflict' => true, 'message' => $lock];
        }

        $assignee = $this->assignableStaff($type, $assigneeId)[0] ?? null;
        if ($assignee === null) {
            return ['success' => false, 'conflict' => true, 'message' => 'The selected staff member is no longer available. Please choose someone else.'];
        }

        $current = (string) $row['status'];
        $now     = date('Y-m-d H:i:s');

        $db->transBegin();
        try {
            $db->table('diagnostic_requests')
               ->where('id', $id)
               ->whereIn('status', DiagnosticRequestModel::STARTABLE_STATUSES)
               ->update([
                   'status'           => DiagnosticRequestModel::STATUS_IN_PROGRESS,
                   'assigned_to_id'   => $assignee['id'],
                   'assigned_to_name' => $assignee['name'],
                   'assigned_at'      => $now,
                   'updated_at'       => $now,
               ]);

            if ($db->affectedRows() !== 1) {
                $db->transRollback();
                $fresh = $model->find($id) ?? $row;
                return ['success' => false, 'conflict' => true, 'message' => $this->handledByMessage($fresh)];
            }

            // No tests chosen yet (patient was not sure): send them to the
            // department without charging. The department adds the tests,
            // which raises the invoice; work stays locked until it is paid.
            if (trim((string) ($row['services'] ?? '')) === '') {
                $db->transCommit();
                return [
                    'success'          => true,
                    'message'          => 'Sent to ' . $assignee['name'] . '. They will choose the tests; the patient pays the invoice at the counter before the '
                                        . ($type === DiagnosticRequestModel::TYPE_XRAY ? 'exam starts.' : 'tests start.'),
                    'assigned_to'      => $assignee['name'],
                    'payment_recorded' => false,
                ];
            }

            $payment = $paymentModel->getByRequest($id, $type);
            if ($payment) {
                $db->transCommit();
                $this->invoicePayment((int) $payment['id']);
                return [
                    'success'          => true,
                    'message'          => 'Assigned to ' . $assignee['name'] . '. Payment already recorded.',
                    'assigned_to'      => $assignee['name'],
                    'payment_recorded' => true,
                    'payment_id'       => $payment['id'],
                    'amount'           => (float) $payment['total_amount'],
                ];
            }

            [$servicesList, $totalAmount] = $this->priceServices((string) ($row['services'] ?? ''), $id, $type);
            $patientCode = $this->resolvePatientCode($row);

            $paymentId = $paymentModel->recordPayment([
                'request_id'     => $id,
                'request_type'   => $type,
                'patient_name'   => (string) $row['patient_name'],
                'patient_code'   => $patientCode,
                'appointment_id' => $row['appointment_id'] ?? null,
                'services'       => json_encode($servicesList),
                'total_amount'   => $totalAmount,
                'amount_paid'    => $totalAmount,
                'payment_method' => PaymentModel::METHOD_CASH,
                'notes'          => 'Payment recorded when starting processing',
            ]);

            if (! $paymentId) {
                $db->transRollback();
                log_message('error', "Failed to record payment for diagnostic request #{$id} ({$type}). Status left at {$current}.");
                return [
                    'success' => false,
                    'message' => 'Could not record the payment. The request was not started. Please try again or record the payment manually.',
                ];
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $this->invoicePayment((int) $paymentId);

        return [
            'success'          => true,
            'message'          => 'Assigned to ' . $assignee['name'] . '. Payment recorded: ₱' . number_format($totalAmount, 2),
            'assigned_to'      => $assignee['name'],
            'payment_recorded' => true,
            'payment_id'       => $paymentId,
            'amount'           => $totalAmount,
            'patient_code'     => $patientCode,
        ];
    }

    /**
     * Bill the request: every payment taken at Start gets an invoice, with the
     * tests as line items at the prices just charged (frozen on the invoice).
     * Reuses the request's invoice if one already exists. Runs after the
     * payment is committed, and never blocks Start: a failure is logged and
     * `php spark invoices:backfill` creates the invoice later.
     */
    private function invoicePayment(int $paymentId): void
    {
        if ($paymentId <= 0) {
            return;
        }
        try {
            if (! (new InvoiceModel())->syncFromDiagnosticPayment($paymentId)) {
                log_message('error', "Start: no invoice could be created for payment #{$paymentId}.");
            }
        } catch (\Throwable $e) {
            log_message('error', "Start: invoicing payment #{$paymentId} failed: " . $e->getMessage());
        }
    }

    /** @return array{0: array<int,array{name:string,charge:float}>, 1: float} */
    private function priceServices(string $services, int $id, string $type): array
    {
        $catalogue = [];
        foreach ((new ServiceModel())->select('service_name, charge')->where('is_active', 1)->findAll() as $svc) {
            $key = strtolower(trim((string) $svc['service_name']));
            if ($key !== '') {
                $catalogue[$key] = ['name' => (string) $svc['service_name'], 'charge' => (float) $svc['charge']];
            }
        }

        $list  = [];
        $total = 0.0;
        foreach (array_filter(array_map('trim', explode(',', $services)), 'strlen') as $name) {
            $hit = $catalogue[strtolower($name)] ?? null;
            if ($hit === null) {
                log_message('warning', "Diagnostic payment: service \"{$name}\" on request #{$id} ({$type}) has no active price in the services table.");
            }
            $list[]  = ['name' => $hit['name'] ?? $name, 'charge' => $hit['charge'] ?? 0.0];
            $total  += $hit['charge'] ?? 0.0;
        }

        if ($list === []) {
            $list  = [['name' => 'Consultation Fee', 'charge' => 500.00]];
            $total = 500.00;
        }

        return [$list, $total];
    }

    private function resolvePatientCode(array $row): string
    {
        if (! empty($row['patient_code'])) {
            return (string) $row['patient_code'];
        }

        // Name must match: a shared email (family inbox) or a bare common name is not the same person
        $patient = (new PatientModel())->findSamePerson(
            (string) ($row['patient_name'] ?? ''),
            $row['age'] ?? null,
            (string) ($row['gender'] ?? ''),
            trim((string) ($row['email'] ?? '')),
            trim((string) ($row['phone'] ?? ''))
        );

        return $patient['patient_code'] ?? 'N/A';
    }

    /* ---------------------------------------------------------
       PRINTING
       --------------------------------------------------------- */

    /**
     * Released requests print as the department's final report;
     * anything else prints as a request slip.
     */
    protected function renderPrintable(array $row, string $type)
    {
        $row['type'] = $type;

        // "Back" on the printout returns to this role's own request list,
        // not the lab / radiology pages admins and receptionists can't open.
        $back = [
            'backUrl'   => base_url((session()->get('role') === 'admin' ? 'admin' : 'receptionist') . '/diagnostic-requests'),
            'backLabel' => 'Back to diagnostic requests',
        ];

        if (($row['status'] ?? '') !== DiagnosticRequestModel::STATUS_RELEASED) {
            return view('Receptionist/print_request', [
                'request' => $row,
                'type'    => $type,
                'clinic'  => config('Clinic')->toArray(),
            ] + $back);
        }

        return $type === DiagnosticRequestModel::TYPE_XRAY
            ? $this->printXrayResult($row, $back)
            : $this->printLabResult($row, $back);
    }

    private function printXrayResult(array $examination, array $back = [])
    {
        $examination['exam_type'] = $examination['exam_type'] ?? $examination['services'] ?? 'X-Ray Examination';
        $examination['exam_date'] = $examination['exam_date'] ?? $examination['request_date'] ?? ($examination['created_at'] ?? date('Y-m-d'));

        $license = '';
        $name    = trim((string) ($examination['radiologist_name'] ?? ''));
        if ($name !== '') {
            $user    = (new UserModel())->where('full_name', $name)->where('role', 'radiologist')->first();
            $license = trim((string) ($user['prc_license'] ?? ''));
        }

        return view('Radiologist/print_result', [
            'examination'         => $examination,
            'radiologist_license' => $license,
            'appointment'         => ! empty($examination['appointment_id']) ? (new AppointmentModel())->find($examination['appointment_id']) : null,
        ] + $back);
    }

    private function printLabResult(array $request, array $back = [])
    {
        $results = (new LabResultModel())->getForPrint(
            (int) $request['id'],
            (string) ($request['lab_services'] ?? $request['services'] ?? '')
        );

        return view('MedTech/print_result', [
            'request'          => $request,
            'results'          => $results,
            'appointment'      => ! empty($request['appointment_id']) ? (new AppointmentModel())->find($request['appointment_id']) : null,
            'technologistUser' => $this->resolveLabTechnologist($request),
            'pathologistUser'  => null,
        ] + $back);
    }

    /**
     * The Medical Technologist who signs a lab report: the one recorded
     * on the request (med_tech_name), else the first active med tech.
     * Never the admin or receptionist doing the reprint.
     */
    private function resolveLabTechnologist(array $request): ?array
    {
        $users = new UserModel();
        $name  = trim((string) ($request['med_tech_name'] ?? ''));

        if ($name !== '') {
            $user = $users->where('full_name', $name)->whereIn('role', ['med_tech', 'technologist'])->first();
            if ($user) {
                return $user;
            }
        }

        return $users->whereIn('role', ['med_tech', 'technologist'])
                     ->where('status', 'active')
                     ->orderBy('id', 'ASC')
                     ->first() ?: null;
    }

    /* ---------------------------------------------------------
       PATIENT LIST
       --------------------------------------------------------- */

    /**
     * Every patient known to the system: the patients table first, then
     * anyone who only appears on appointments or diagnostic requests.
     * De-duplicated on name + age + gender, newest visit first.
     */
    protected function collectPatients(): array
    {
        $db       = db_connect();
        $patients = [];
        $seen     = [];
        $idByName = []; // "name|age" => patients.id, replaces a lookup per row

        $add = static function (array $row, string $source) use (&$patients, &$seen, &$idByName): void {
            $name = strtolower(trim((string) ($row['full_name'] ?? '')));
            $key  = $name . '|' . ($row['age'] ?? '') . '|' . ($row['gender'] ?? '');
            // The patient code is the stronger match: age changes between
            // visits, so the same person would otherwise be listed per age.
            $code = strtoupper(trim((string) ($row['patient_code'] ?? '')));
            $code = ($code !== '' && $code !== 'N/A') ? 'code:' . $code : null;
            if ($name === '' || isset($seen[$key]) || ($code !== null && isset($seen[$code]))) {
                return;
            }
            $seen[$key] = true;
            if ($code !== null) {
                $seen[$code] = true;
            }

            $patients[] = [
                'id'           => (int) ($row['id'] ?? ($idByName[$name . '|' . ($row['age'] ?? '')] ?? $idByName[$name . '|'] ?? 0)),
                'patient_code' => $row['patient_code'] ?? 'N/A',
                'full_name'    => $row['full_name'],
                'email'        => $row['email'] ?? '',
                'phone'        => $row['phone'] ?? '',
                'age'          => $row['age'] ?? '',
                'gender'       => $row['gender'] ?? '',
                'source'       => $source !== '' ? $source : ucfirst((string) ($row['source'] ?? 'Unknown')),
                'last_visit'   => $row['last_visit'] ?? null,
                'created_at'   => $row['created_at'] ?? null,
                'status'       => 'active',
            ];
        };

        try {
            $rows = $db->table('patients')
                ->select('id, patient_code, full_name, email, phone, age, gender, source, created_at, created_at AS last_visit')
                ->orderBy('created_at', 'DESC')
                ->get()->getResultArray();

            foreach ($rows as $row) {
                $name = strtolower(trim((string) $row['full_name']));
                $idByName[$name . '|' . $row['age']] ??= (int) $row['id'];
                $idByName[$name . '|']               ??= (int) $row['id'];
            }
            foreach ($rows as $row) {
                $add($row, '');
            }
        } catch (\Throwable $e) {
            log_message('error', 'collectPatients (patients): ' . $e->getMessage());
        }

        try {
            $rows = $db->table('appointments')
                ->select('full_name, MAX(email) AS email, MAX(phone) AS phone, age, gender, MAX(appointment_date) AS last_visit, MIN(created_at) AS created_at')
                ->whereIn('status', ['approved', 'completed'])
                ->groupBy(['full_name', 'age', 'gender'])
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $add($row, 'Online');
            }
        } catch (\Throwable $e) {
            log_message('error', 'collectPatients (appointments): ' . $e->getMessage());
        }

        try {
            $rows = $db->table('diagnostic_requests')
                ->select('patient_name AS full_name, MAX(patient_code) AS patient_code, age, gender, type, MAX(request_date) AS last_visit, MIN(created_at) AS created_at')
                ->whereIn('status', ['pending', 'in_progress', 'draft', 'completed', 'released'])
                ->groupBy(['patient_name', 'age', 'gender', 'type'])
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $add($row, $row['type'] === DiagnosticRequestModel::TYPE_XRAY ? 'Walk-in (X-Ray)' : 'Walk-in (Lab)');
            }
        } catch (\Throwable $e) {
            log_message('error', 'collectPatients (diagnostic_requests): ' . $e->getMessage());
        }

        $patients = $this->attachVisitMonths($patients);

        usort($patients, static fn ($a, $b) => strtotime($b['last_visit'] ?? '0') <=> strtotime($a['last_visit'] ?? '0'));

        return $patients;
    }

    /**
     * Every month ("2026-11") each patient was seen in: lab / X-ray
     * requests and approved appointments, matched on name + sex (age
     * changes between visits). A patient with no visit yet counts in
     * the month they were registered. Feeds the Patients month filter.
     */
    private function attachVisitMonths(array $patients): array
    {
        $db     = db_connect();
        $months = [];
        $note   = static function (array $r) use (&$months): void {
            $ts = !empty($r['d']) ? strtotime($r['d']) : false;
            if ($ts) {
                $key = mb_strtolower(trim((string) $r['n'])) . '|' . mb_strtolower(trim((string) ($r['g'] ?? '')));
                $months[$key][date('Y-m', $ts)] = true;
            }
        };

        try {
            foreach ($db->table('diagnostic_requests')
                ->select('DISTINCT patient_name AS n, gender AS g, DATE_FORMAT(request_date, "%Y-%m-01") AS d', false)
                ->where('status !=', DiagnosticRequestModel::STATUS_CANCELLED)
                ->get()->getResultArray() as $r) {
                $note($r);
            }
            foreach ($db->table('appointments')
                ->select('DISTINCT full_name AS n, gender AS g, DATE_FORMAT(appointment_date, "%Y-%m-01") AS d', false)
                ->whereIn('status', ['approved', 'completed'])
                ->get()->getResultArray() as $r) {
                $note($r);
            }
        } catch (\Throwable $e) {
            log_message('error', 'attachVisitMonths: ' . $e->getMessage());
        }

        foreach ($patients as &$p) {
            $key   = mb_strtolower(trim((string) $p['full_name'])) . '|' . mb_strtolower(trim((string) ($p['gender'] ?? '')));
            $found = array_keys($months[$key] ?? []);
            if ($found === [] && !empty($p['created_at'])) {
                $found = [date('Y-m', strtotime($p['created_at']))];
            }
            rsort($found);
            $p['visit_months'] = $found;
        }
        unset($p);

        return $patients;
    }

    /* ---------------------------------------------------------
       PAYMENTS / APPOINTMENT HELPERS
       --------------------------------------------------------- */

    /** Sum of money actually collected (amount_paid) between two dates. */
    protected function collectedBetween(string $from, string $to): float
    {
        $row = db_connect()->table('payments')
            ->selectSum('amount_paid', 'total')
            ->where('payment_status', PaymentModel::STATUS_PAID)
            ->where('payment_date >=', $from . ' 00:00:00')
            ->where('payment_date <=', $to . ' 23:59:59')
            ->get()->getRow();

        return (float) ($row->total ?? 0);
    }

    /** Add each payment's patient gender (for the avatar) in one query. */
    /**
     * Each payment's bill: invoice number, status, total and balance, so
     * the Payments list can tell a fully settled bill from a partial one.
     * One query.
     */
    protected function attachInvoiceState(array &$payments): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_column($payments, 'invoice_id')))));
        $byId = [];
        if ($ids !== []) {
            foreach (db_connect()->table('invoices')
                         ->select('id, invoice_no, status, total, balance')
                         ->whereIn('id', $ids)
                         ->get()->getResultArray() as $inv) {
                $byId[(int) $inv['id']] = $inv;
            }
        }

        foreach ($payments as &$p) {
            $inv = $byId[(int) ($p['invoice_id'] ?? 0)] ?? null;
            $p['invoice_no']      = $inv['invoice_no'] ?? null;
            $p['invoice_status']  = $inv['status'] ?? null;
            $p['invoice_total']   = $inv !== null ? (float) $inv['total'] : null;
            $p['invoice_balance'] = $inv !== null ? (float) $inv['balance'] : null;
        }
        unset($p);
    }

    /**
     * Bills with nothing paid yet (invoice status "unpaid"), newest first,
     * with their service names. Shown on the Payments list as "Unpaid".
     */
    protected function openUnpaidBills(): array
    {
        $rows = db_connect()->table('invoices i')
            ->select("i.id, i.invoice_no, i.patient_name, i.patient_code, i.total, i.balance, i.created_at, i.created_by,
                      GROUP_CONCAT(ii.service_name ORDER BY ii.id SEPARATOR '\n') AS service_list", false)
            ->join('invoice_items ii', 'ii.invoice_id = i.id', 'left')
            ->where('i.status', 'unpaid')
            ->where('i.balance >', 0)
            ->groupBy('i.id')
            ->orderBy('i.created_at', 'DESC')
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $r['services'] = array_values(array_filter(explode("\n", (string) ($r['service_list'] ?? ''))));
            unset($r['service_list']);
        }
        unset($r);

        return $rows;
    }

    protected function attachPatientGender(array &$payments): void
    {
        $codes = [];
        foreach ($payments as $p) {
            $code = trim((string) ($p['patient_code'] ?? ''));
            if ($code !== '' && strtoupper($code) !== 'N/A') {
                $codes[$code] = true;
            }
        }

        $genderByCode = [];
        if ($codes !== []) {
            $rows = (new PatientModel())
                ->select('patient_code, gender')
                ->whereIn('patient_code', array_keys($codes))
                ->findAll();
            $genderByCode = array_column($rows, 'gender', 'patient_code');
        }

        foreach ($payments as &$p) {
            $p['gender'] = $genderByCode[trim((string) ($p['patient_code'] ?? ''))] ?? null;
        }
        unset($p);
    }

    /**
     * Diagnostic-request tab counts from each row's monitoring stage
     * (row['monitor']['tags']). A draft is counted under both
     * "in_progress" and "draft"; "total" counts every row once.
     */
    protected function monitoringCounts(array $requests): array
    {
        $counts = array_fill_keys(['pending', 'queued', 'in_progress', 'draft', 'completed', 'released', 'cancelled'], 0);
        foreach ($requests as $r) {
            foreach ($r['monitor']['tags'] ?? [$r['status'] ?? 'pending'] as $tag) {
                if (isset($counts[$tag])) {
                    $counts[$tag]++;
                }
            }
        }
        $counts['total']      = count($requests);
        $counts['processing'] = $counts['in_progress'];   // legacy key
        return $counts;
    }

    /* ---------------------------------------------------------
       REFUNDS (Payments page + notifications)
       --------------------------------------------------------- */

    /**
     * The refund forms send confirmed=1 only when the "I confirm" box is
     * ticked. Checked here too, so the rule holds without the browser.
     */
    protected function refundConfirmed(): bool
    {
        return $this->request->getPost('confirmed') === '1';
    }

    /** JSON for the Payments page, or redirect-with-flash for plain forms. */
    protected function refundResponse(array $result, string $fallbackUrl)
    {
        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'success' => (bool) $result['ok'],
                'message' => $result['message'],
            ]);
        }

        $back = previous_url() ?: $fallbackUrl;
        return redirect()->to($back)->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    protected function refundNotConfirmed(): array
    {
        return ['ok' => false, 'message' => 'Tick the confirmation box before continuing.', 'payment' => null];
    }

    /**
     * GET {role}/appointment/reseta/{id}/{n}: the n-th (1-based) photo of a
     * doctor's request the patient attached when booking online.
     */
    public function appointmentReseta($id, $n = 1)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $appointment = (new AppointmentModel())->find((int) $id);
        if (!$appointment) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        }

        return \App\Libraries\ResetaUpload::respond($appointment, max(0, (int) $n - 1));
    }

    /** Appointment totals per status in one grouped query. */
    protected function appointmentStatusCounts(): array
    {
        $rows   = db_connect()->table('appointments')->select('status, COUNT(*) AS n')->groupBy('status')->get()->getResultArray();
        $counts = array_map('intval', array_column($rows, 'n', 'status'));

        return [
            'total'     => array_sum($counts),
            'pending'   => $counts['pending']   ?? 0,
            'approved'  => $counts['approved']  ?? 0,
            'cancelled' => $counts['cancelled'] ?? 0,
            'late'      => $counts['late']      ?? 0,
            'expired'   => $counts['expired']   ?? 0,
        ];
    }

    /* ---------------------------------------------------------
       PATIENT DETAIL PAGE
       --------------------------------------------------------- */

    /**
     * The patient record behind an appointment, found the same way booking
     * matches patients (findSamePerson: name must match). Read-only: never
     * creates a record. Appointments do not store a patient id.
     */
    protected function patientForAppointment(array $appointment): ?array
    {
        return (new PatientModel())->findSamePerson(
            trim((string) ($appointment['full_name'] ?? '')),
            $appointment['age'] ?? null,
            (string) ($appointment['gender'] ?? ''),
            trim((string) ($appointment['email'] ?? '')),
            trim((string) ($appointment['phone'] ?? ''))
        );
    }

    /**
     * Data for the patient detail page, shaped like an appointment so
     * the existing appointment_view template can render it.
     */
    protected function patientViewData(array $patient): array
    {
        $source = strtolower((string) ($patient['source'] ?? ''));

        $appointment = [
            'id'               => $patient['id'] ?? null,
            'reference_number' => $patient['patient_code'] ?? '—',
            'full_name'        => $patient['full_name'] ?? '',
            'gender'           => $patient['gender'] ?? '',
            'age'              => $patient['age'] ?? '',
            'email'            => $patient['email'] ?? '',
            'phone'            => $patient['phone'] ?? '',
            'appointment_date' => $patient['created_at'] ?? null,
            'appointment_time' => null,
            'arrival_time'     => null,
            'created_at'       => $patient['created_at'] ?? null,
            'updated_at'       => $patient['updated_at'] ?? null,
            'status'           => 'approved',
            'service_type'     => strpos($source, 'walk') !== false ? 'Walk-in' : 'Online',
            'other_requests'   => '',
        ];

        $lab  = [];
        $xray = [];
        try {
            $rows = (new DiagnosticRequestModel())
                ->select('type, services')
                ->where('patient_name', $appointment['full_name'])
                ->orderBy('created_at', 'DESC')
                ->findAll(20);

            foreach ($rows as $row) {
                $services = array_filter(array_map('trim', explode(',', (string) ($row['services'] ?? ''))));
                if (($row['type'] ?? '') === DiagnosticRequestModel::TYPE_XRAY) {
                    $xray = array_merge($xray, $services);
                } else {
                    $lab = array_merge($lab, $services);
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'patientViewData history: ' . $e->getMessage());
        }

        return [
            'appointment'   => $appointment,
            'lab_services'  => array_values(array_unique($lab)),
            'xray_services' => array_values(array_unique($xray)),
            'viewMode'      => 'patient',
        ];
    }
}
