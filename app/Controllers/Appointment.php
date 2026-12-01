<?php

namespace App\Controllers;

use App\Libraries\PatientName;
use App\Libraries\ResetaUpload;
use App\Models\AppointmentModel;
use App\Models\ServiceModel;
use App\Models\NotificationModel;
use App\Models\PatientModel;
use App\Models\SettingsModel;
use App\Models\AvailabilityModel;
use App\Models\PatientAccountModel;

class Appointment extends BaseController
{
    public function index(): string
    {
        // Plain-language definitions (Admin > Services > Description),
        // keyed by service name, for the "What is this?" panels.
        // Price list dialog: active services by department, A–Z.
        $serviceInfo = [];
        $priceList   = ['lab' => [], 'xray' => []];
        foreach ((new ServiceModel())->getActiveServices() as $s) {
            $desc = trim((string) ($s['description'] ?? ''));
            if ($desc !== '') {
                $serviceInfo[(string) $s['service_name']] = $desc;
            }
            $dept = ['laboratory' => 'lab', 'xray' => 'xray'][$s['category'] ?? ''] ?? null;
            if ($dept !== null) {
                $priceList[$dept][] = ['name' => (string) $s['service_name'], 'charge' => (float) $s['charge']];
            }
        }

        return view('Appointment/index', [
            'serviceInfo' => $serviceInfo,
            'priceList'   => $priceList,
            'account'     => PatientAccount::current(),   // signed-in patient, or null
        ]);
    }

    public function book()
    {
        // Online booking needs a verified patient account (anti-spam).
        $account = PatientAccount::current();
        if (!$account) {
            return redirect()->to(base_url('appointment/account'))
                             ->with('info', 'Create an account or sign in to book an appointment.');
        }

        $serviceModel = new ServiceModel();
        $data['labServices']  = $serviceModel->getServicesByCategory('laboratory');
        $data['xrayServices'] = $serviceModel->getServicesByCategory('xray');

        // NEW: expose scheduling settings so the view can render its
        // own min/max hint without hardcoding 90 days.
        $settingsModel      = new SettingsModel();
        $data['scheduling'] = [
            'open'        => $settingsModel->openTime(),
            'close'       => $settingsModel->closeTime(),
            'interval'    => $settingsModel->slotInterval(),
            'lunch_start' => $settingsModel->lunchStart(),
            'lunch_end'   => $settingsModel->lunchEnd(),
            'horizon'     => $settingsModel->bookingHorizon(),
            'closed_days' => $settingsModel->closedWeekdays(),
            'holidays'    => $settingsModel->holidays(),
        ];

        $accounts             = new PatientAccountModel();
        $data['account']      = $account;
        $data['upcoming']     = $accounts->upcomingFor((int) $account['id']);
        $data['limitMessage'] = $accounts->bookingLimitError((int) $account['id']);

        // One appointment at a time: an account with an open appointment
        // sees its summary instead of the booking form.
        if ($data['limitMessage'] !== null) {
            return redirect()->to(base_url('appointment/my'));
        }

        return view('Appointment/book', $data);
    }

    public function submit()
    {
        $account = PatientAccount::current();
        if (!$account) {
            return redirect()->to(base_url('appointment/account'))
                             ->with('error', 'Your session ended. Sign in again to book.');
        }

        // Per-network limit on booking attempts.
        if (!service('throttler')->check('patient_book_' . md5($this->request->getIPAddress()), 10, 3600)) {
            return redirect()->back()->withInput()
                             ->with('error', 'Too many booking attempts from your network. Please try again later.');
        }

        // Per-account caps (upcoming appointments, bookings per day).
        if ($limit = (new PatientAccountModel())->bookingLimitError((int) $account['id'])) {
            return redirect()->back()->withInput()->with('error', $limit);
        }

        // The booking email is always the verified account email.
        $this->request->setGlobal('post', array_merge($this->request->getPost(), ['email' => $account['email']]));

        $rules = [
            'appointment_date' => 'required|valid_date[Y-m-d]',
            'appointment_time' => 'required|regex_match[/^\d{2}:\d{2}$/]',
            'email'            => 'required|valid_email|max_length[100]',
            'phone'            => 'required|min_length[10]|max_length[20]',
            'age'              => 'required|is_natural_no_zero|less_than_equal_to[130]',
            'gender'           => 'required|in_list[Male,Female,Other]',
            'other_requests'   => 'permit_empty|max_length[1000]',
            'visit_reason'     => 'permit_empty|max_length[500]',
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // Last, First, M.I., Suffix → one name, the same way every time,
        // so the patient's visits can be matched later.
        [$fullName, $nameError] = PatientName::fromRequest($this->request, 'full_name');
        if ($nameError !== null) {
            return redirect()->back()->withInput()->with('errors', ['full_name' => $nameError]);
        }

        // "Not sure which test" books a visit with no services; staff
        // choose the tests on the day.
        $unsure      = $this->request->getPost('unsure') === '1';
        $visitReason = $unsure ? trim((string) $this->request->getPost('visit_reason')) : '';
        $unsureDept  = (string) $this->request->getPost('unsure_dept');

        if ($unsure && !in_array($unsureDept, ['laboratory', 'xray', 'both'], true)) {
            return redirect()->back()->withInput()
                ->with('error', 'Choose which department you need: Laboratory, X-ray or Both.');
        }

        $labServices  = $unsure ? [] : $this->cleanServices($this->request->getPost('lab_services'));
        $xrayServices = $unsure ? [] : $this->cleanServices($this->request->getPost('xray_services'));

        if (!$unsure && $labServices === [] && $xrayServices === []) {
            return redirect()->back()->withInput()
                ->with('error', 'Please select at least one laboratory or X-ray service, or choose "I\'m not sure".');
        }

        // The slot capacity is per department, so the type must follow
        // what was actually selected (the form does not post it).
        // Not sure of the test: the chosen department, with no services.
        $serviceType = $unsure ? $unsureDept : ($labServices !== [] && $xrayServices !== []
            ? 'both'
            : ($xrayServices !== [] ? 'xray' : 'laboratory'));

        // Optional photos of a request ("reseta") from another doctor.
        $resetaFiles = ResetaUpload::picked($this->request->getFileMultiple('reseta'));
        if ($resetaError = ResetaUpload::validate($resetaFiles)) {
            return redirect()->back()->withInput()
                ->with('error', $resetaError . ' Please attach your photos again.');
        }

        $date = (string) $this->request->getPost('appointment_date');
        $time = (string) $this->request->getPost('appointment_time');

        $availability = new AvailabilityModel();

        // Cheap pre-check outside the transaction.
        if (!$availability->isBookable($date, $time, $serviceType)) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Sorry, that time slot just became unavailable. Please choose another.');
        }

        $db = db_connect();
        $db->transStart();

        $resetaNames = [];

        try {
            // Row-level lock per (date,time) so two simultaneous submits
            // cannot both pass the count check.
            $db->query(
                'SELECT id FROM appointments
                 WHERE appointment_date = ? AND appointment_time = ?
                 FOR UPDATE',
                [$date, $time]
            );

            // Re-check INSIDE the lock.
            if (!$availability->isBookable($date, $time, $serviceType)) {
                $db->transRollback();
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Sorry, that time slot just became unavailable. Please choose another.');
            }

            $reference = 'APPT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

            $resetaNames = $resetaFiles !== [] ? ResetaUpload::store($resetaFiles, $reference) : [];

            $appointmentData = [
                'reference_number' => $reference,
                'appointment_date' => $date,
                'appointment_time' => $time,
                'full_name'        => $fullName,
                'age'              => (int) $this->request->getPost('age'),
                'gender'           => (string) $this->request->getPost('gender'),
                'email'            => $account['email'],
                'phone'            => trim((string) $this->request->getPost('phone')),
                'service_type'     => $serviceType,
                'lab_services'     => $labServices !== [] ? json_encode($labServices) : null,
                'xray_services'    => $xrayServices !== [] ? json_encode($xrayServices) : null,
                'other_requests'   => trim((string) $this->request->getPost('other_requests')) ?: null,
                'visit_reason'     => $visitReason !== '' ? $visitReason : null,
                'reseta_images'    => $resetaNames !== [] ? json_encode($resetaNames) : null,
                'status'           => 'pending',
                'is_override'      => 0,
                'patient_account_id' => (int) $account['id'],
            ];


            $appointmentModel = new AppointmentModel();
            $appointmentId    = $appointmentModel->insert($appointmentData);

            if (!$appointmentId) {
                $db->transRollback();
                ResetaUpload::delete($resetaNames);
                log_message('error', 'Failed to save appointment for: ' . $appointmentData['full_name']);
                return redirect()->back()
                    ->with('error', 'Failed to save appointment. Please try again.')
                    ->withInput();
            }

            $patientModel = new PatientModel();
            $patient      = $patientModel->findOrCreateFromAppointment($appointmentData);

            if ($patient) {
                log_message('info', 'Patient created/found from online booking: '
                    . $appointmentData['full_name'] . ' (Code: ' . $patient['patient_code'] . ')');
            } else {
                log_message('error', 'Failed to create/find patient from online booking: ' . $appointmentData['full_name']);
            }

            $db->transComplete();

            if ($db->transStatus() === false) {
                ResetaUpload::delete($resetaNames);
                return redirect()->back()
                    ->with('error', 'Failed to save appointment. Please try again.')
                    ->withInput();
            }

        } catch (\Throwable $e) {
            $db->transRollback();
            ResetaUpload::delete($resetaNames);
            log_message('error', 'Appointment submit error: ' . $e->getMessage());
            return redirect()->back()
                ->with('error', 'Failed to save appointment. Please try again.')
                ->withInput();
        }

        // ============================================================
        // SINGLE dispatch call - NotificationModel::AUDIENCE already
        // fans out to both 'admin' and 'receptionist' with the correct
        // can_open flag per role.
        // ============================================================
        NotificationModel::dispatch(
            'appointment',
            'New Appointment Request: ' . $reference,
            'New appointment request from ' . $appointmentData['full_name']
                . ' for ' . date('M d, Y', strtotime($appointmentData['appointment_date'])),
            $appointmentId,
            null,
            true,
            $appointmentData['gender']
        );

        session()->set('appointment_data', $appointmentData);

        return redirect()->to(base_url('appointment/success/' . $reference))
                         ->with('message', 'Appointment booked successfully!');
    }

    public function success($reference = null)
    {
        $reference = (string) $reference;

        // Only the browser that made the booking sees the patient's
        // details; anyone else with the reference just sees the number.
        $own         = session()->get('appointment_data');
        $appointment = null;
        if (is_array($own) && ($own['reference_number'] ?? null) === $reference) {
            $appointment = (new AppointmentModel())->where('reference_number', $reference)->first();
            if ($appointment) {
                $appointment['lab_services']  = json_decode((string) $appointment['lab_services'], true) ?: [];
                $appointment['xray_services'] = json_decode((string) $appointment['xray_services'], true) ?: [];
            }
        }

        return view('Appointment/success', [
            'appointment' => $appointment,
            'reference'   => $reference,
        ]);
    }

    /** Selected service names from the form, de-duplicated and trimmed. */
    private function cleanServices($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $name) {
            $name = trim((string) $name);
            if ($name !== '' && strlen($name) <= 150) {
                $out[] = $name;
            }
        }
        return array_values(array_unique($out));
    }

    public function getServicePrices()
    {
        $serviceModel = new ServiceModel();
        $services     = $serviceModel->getActiveServices();

        $prices = [];
        foreach ($services as $service) {
            $prices[$service['service_name']] = (float) $service['charge'];
        }

        return $this->response->setJSON($prices);
    }

    /**
     * AJAX: slots for a date + service type.
     *
     * GET /appointment/slots?date=YYYY-MM-DD&type=laboratory|xray|both
     */
    public function slots()
    {
        $date = (string) $this->request->getGet('date');
        $type = (string) ($this->request->getGet('type') ?? 'laboratory');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->response
                ->setStatusCode(400)
                ->setJSON(['ok' => false, 'error' => 'Invalid date.']);
        }

        $availability = new AvailabilityModel();

        if (!$availability->isWithinHorizon($date)) {
            return $this->response->setJSON([
                'ok'      => false,
                'error'   => 'That date is outside the booking window.',
                'working' => false,
                'slots'   => [],
            ]);
        }

        if (!$availability->isWorkingDay($date)) {
            return $this->response->setJSON([
                'ok'      => true,
                'working' => false,
                'error'   => 'The clinic is closed on that date.',
                'slots'   => [],
            ]);
        }

        return $this->response->setJSON([
            'ok'      => true,
            'working' => true,
            'date'    => $date,
            'type'    => $type,
            'slots'   => $this->mergedSlots($availability, $date, $type),
        ]);
    }

    /**
     * Working days in a month with no bookable time left for this
     * service type, so the calendar can mark them before they are
     * opened. Uses the same slot logic as slots(), so the two agree.
     */
    public function fullDays()
    {
        $month = (string) $this->request->getGet('month');
        $type  = (string) ($this->request->getGet('type') ?? 'laboratory');

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return $this->response
                ->setStatusCode(400)
                ->setJSON(['ok' => false, 'error' => 'Invalid month.']);
        }

        $availability = new AvailabilityModel();
        $today        = date('Y-m-d');
        $full         = [];

        for ($day = 1, $days = (int) date('t', strtotime($month . '-01')); $day <= $days; $day++) {
            $date = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
            if ($date < $today || !$availability->isWithinHorizon($date) || !$availability->isWorkingDay($date)) {
                continue;
            }
            if (!in_array(true, array_column($this->mergedSlots($availability, $date, $type), 'available'), true)) {
                $full[] = $date;
            }
        }

        return $this->response->setJSON([
            'ok'    => true,
            'month' => $month,
            'type'  => $type,
            'full'  => $full,
        ]);
    }

    /**
     * One day's slots for a service type. A 'both' booking needs a lab
     * AND an x-ray slot, so a time is only available when every
     * department it uses has room.
     */
    private function mergedSlots(AvailabilityModel $availability, string $date, string $type): array
    {
        $depts = $availability->departmentsFor($type);

        $perDept = [];
        foreach ($depts as $d) {
            $perDept[$d] = $availability->slotsFor($date, $d);
        }

        $merged = [];
        foreach ($perDept[$depts[0]] as $i => $slot) {
            $available = $slot['available'];
            foreach ($depts as $d) {
                if (!$perDept[$d][$i]['available']) {
                    $available = false;
                    break;
                }
            }

            $bookedTotal = 0;
            foreach ($depts as $d) {
                $bookedTotal += $perDept[$d][$i]['booked'];
            }

            $merged[] = [
                'time'      => $slot['time'],
                'label'     => $slot['label'],
                'available' => $available,
                'blocked'   => $slot['blocked'],
                'reason'    => $slot['reason'],
                'booked'    => $bookedTotal,
            ];
        }

        return $merged;
    }
}