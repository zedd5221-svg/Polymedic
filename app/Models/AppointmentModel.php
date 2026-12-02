<?php

namespace App\Models;

use CodeIgniter\Model;

class AppointmentModel extends Model
{
    protected $table = 'appointments';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'reference_number',
        'appointment_date',
        'appointment_time',
        'full_name',
        'age',
        'gender',
        'email',
        'phone',
        'service_type',
        'lab_services',
        'xray_services',
        'other_requests',
        'visit_reason',
        'reseta_images',
        'status',
        'is_override',
        'patient_account_id',
        'override_reason',
        'override_by',
        'arrival_time'
    ];
    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
    
    // Status constants
    const STATUS_PENDING = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_LATE = 'late';
    const STATUS_EXPIRED = 'expired';

    /** Hours past the booked time after which an unattended appointment expires. */
    const EXPIRE_AFTER_HOURS = 12;

    public function getAppointmentsByStatus($status = null)
    {
        if ($status) {
            return $this->where('status', $status)->findAll();
        }
        return $this->findAll();
    }
    
    public function getTodaysAppointments()
    {
        return $this->where('appointment_date', date('Y-m-d'))
                    ->orderBy('appointment_time', 'ASC')
                    ->findAll();
    }
    
    public function updateStatus($id, $status)
    {
        return $this->update($id, ['status' => $status]);
    }
    
    /**
     * Pending or late appointments more than EXPIRE_AFTER_HOURS past their
     * booked time become 'expired' (the patient never came in). Approved
     * ones are untouched: approval means the patient arrived.
     * Returns how many were expired.
     */
    public static function expireOverdue(): int
    {
        $cutoff = time() - self::EXPIRE_AFTER_HOURS * 3600;
        $db     = db_connect();

        $rows = $db->table('appointments')
            ->select('id, appointment_date, appointment_time')
            ->whereIn('status', [self::STATUS_PENDING, self::STATUS_LATE])
            ->where('appointment_date <=', date('Y-m-d', $cutoff))
            ->get()->getResultArray();

        $ids = [];
        foreach ($rows as $r) {
            $when = strtotime($r['appointment_date'] . ' ' . $r['appointment_time']);
            if ($when !== false && $when <= $cutoff) {
                $ids[] = (int) $r['id'];
            }
        }

        if ($ids !== []) {
            $db->table('appointments')
                ->whereIn('id', $ids)
                ->whereIn('status', [self::STATUS_PENDING, self::STATUS_LATE])
                ->update(['status' => self::STATUS_EXPIRED, 'updated_at' => date('Y-m-d H:i:s')]);
        }

        return count($ids);
    }

    public function checkLateAppointments()
    {
        self::expireOverdue();

        $appointments = $this->where('status', self::STATUS_PENDING)
                            ->where('appointment_date', date('Y-m-d'))
                            ->findAll();
        
        $now = time();
        $updated = 0;
        
        foreach ($appointments as $appt) {
            $apptDateTime = strtotime($appt['appointment_date'] . ' ' . $appt['appointment_time']);
            
            if (($now - $apptDateTime) >= 3600) {
                $this->update($appt['id'], ['status' => self::STATUS_LATE]);
                $updated++;
            }
        }
        
        return $updated;
    }
    
    /**
     * Get formatted service names from JSON
     */
    public function getFormattedLabServices($appointment)
    {
        $services = json_decode($appointment['lab_services'], true) ?? [];
        return $this->formatServiceNames($services);
    }
    
    public function getFormattedXrayServices($appointment)
    {
        $services = json_decode($appointment['xray_services'], true) ?? [];
        return $this->formatServiceNames($services);
    }
    
    private function formatServiceNames($services)
    {
        if (empty($services)) {
            return [];
        }
        
        return array_map(function($service) {
            // Remove JSON escape characters
            $service = str_replace('\/', '/', $service);
            $service = str_replace('\\/', '/', $service);
            $service = stripslashes($service);
            return trim($service);
        }, $services);
    }
}