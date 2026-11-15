<?php

namespace App\Controllers\Concerns;

use App\Models\DiagnosticRequestModel;
use App\Models\InvoiceItemModel;
use App\Models\InvoiceModel;
use App\Models\NotificationModel;
use App\Models\PaymentModel;
use App\Models\ServiceModel;

/*
 * Choosing the tests for a patient who booked without them, shared by
 * the MedTech and Radiologist controllers (which also use
 * HandlesPatientTransfers for transferType()).
 *
 * The front desk starts such a request without charging. The med tech /
 * radiologist it was sent to picks the tests here; that saves them on
 * the request and raises an unpaid invoice for the front desk to
 * collect. DiagnosticRequestModel::isPaid() keeps the work locked until
 * the invoice is paid in full.
 */
trait HandlesRequestServices
{
    /** Where this department opens one request. */
    abstract protected function requestViewPath(int $id): string;

    /** Active services this department can add, A–Z. */
    protected function departmentCatalog(): array
    {
        $category = $this->transferType() === DiagnosticRequestModel::TYPE_XRAY ? 'xray' : 'laboratory';
        return (new ServiceModel())->getServicesByCategory($category);
    }

    public function addServices($id)
    {
        $redirect = $this->checkAuth();
        if ($redirect) return $redirect;

        $id   = (int) $id;
        $type = $this->transferType();
        $back = redirect()->to(base_url($this->requestViewPath($id)));

        $model = new DiagnosticRequestModel();
        $row   = $model->where('id', $id)->where('type', $type)->first();
        if (!$row) {
            return redirect()->to(base_url($this->transferHome()))->with('error', 'Request not found.');
        }
        if ($blocked = $this->assignedElsewhere($row)) {
            return $blocked;
        }
        if (!in_array($row['status'], DiagnosticRequestModel::ACTIVE_STATUSES, true)) {
            return $back->with('error', 'Tests can only be added once the front desk has sent the patient to you.');
        }
        if (trim((string) ($row['services'] ?? '')) !== '') {
            return $back->with('error', 'Tests were already added to this request. Ask the front desk to change the invoice.');
        }

        // Only this department's active services, at their current price.
        $catalog = [];
        foreach ($this->departmentCatalog() as $svc) {
            $catalog[strtolower(trim((string) $svc['service_name']))] = $svc;
        }

        $items = [];
        foreach ((array) ($this->request->getPost('services') ?? []) as $name) {
            $svc = $catalog[strtolower(trim((string) $name))] ?? null;
            if ($svc === null) {
                return $back->with('error', 'One of the chosen tests is not available. Refresh the page and try again.');
            }
            $items[$svc['service_name']] = [
                'service_name' => (string) $svc['service_name'],
                'category'     => (string) $svc['category'],
                'qty'          => 1,
                'unit_price'   => (float) $svc['charge'],
            ];
        }
        $items = array_values($items);
        if ($items === []) {
            return $back->with('error', 'Choose at least one test.');
        }

        $invoiceModel = new InvoiceModel();
        $money        = $invoiceModel->computeTotals($items, 'none', 0.0, 0.0);
        $invoiceNo    = $invoiceModel->generateInvoiceNo();
        $staff        = PaymentModel::currentCashierName();

        $db = db_connect();
        $db->transStart();

        // Compare-and-set: only fills the services while they are still empty.
        $db->table('diagnostic_requests')
           ->where('id', $id)
           ->groupStart()->where('services', null)->orWhere('services', '')->groupEnd()
           ->update([
               'services'   => implode(', ', array_column($items, 'service_name')),
               'updated_at' => date('Y-m-d H:i:s'),
           ]);
        if ($db->affectedRows() !== 1) {
            $db->transRollback();
            return $back->with('error', 'Tests were just added to this request by someone else.');
        }

        $invoiceModel->insert([
            'invoice_no'     => $invoiceNo,
            'patient_code'   => $row['patient_code'] ?: null,
            'patient_name'   => (string) $row['patient_name'],
            'appointment_id' => $row['appointment_id'] ?: null,
            'request_id'     => $id,
            'request_type'   => $type,
            'subtotal'       => $money['subtotal'],
            'discount_type'  => 'none',
            'discount_value' => '0.00',
            'tax'            => $money['tax'],
            'total'          => $money['total'],
            'amount_paid'    => '0.00',
            'balance'        => $money['total'],
            'status'         => InvoiceModel::STATUS_UNPAID,
            'notes'          => 'Tests chosen by ' . $staff . ' (patient was not sure which test they needed).',
            'created_by'     => $staff,
            'created_by_id'  => PaymentModel::currentStaffId(),
        ]);
        $invoiceId = (int) $invoiceModel->getInsertID();
        (new InvoiceItemModel())->replaceForInvoice($invoiceId, $items);

        $db->transComplete();
        if (!$db->transStatus() || $invoiceId === 0) {
            return $back->with('error', 'Could not save the tests. Please try again.');
        }

        $count  = count($items);
        $amount = '₱' . number_format((float) $money['total'], 2);
        NotificationModel::dispatch(
            'billing',
            'Payment to collect: ' . $invoiceNo,
            $staff . ' added ' . $count . ' ' . ($count === 1 ? 'test' : 'tests') . ' for ' . $row['patient_name']
                . '. Collect ' . $amount . ' before the ' . ($type === DiagnosticRequestModel::TYPE_XRAY ? 'exam' : 'tests') . ' can start.',
            $invoiceId
        );

        return $back->with('success', 'Tests added and invoice ' . $invoiceNo . ' (' . $amount . ') sent to the front desk. '
            . 'You can start once the patient has paid.');
    }
}
