<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A patient who does not know which test they need can book a visit
 * without services (service_type = 'consultation') and describe why
 * they are coming in. Staff choose the tests on the day.
 */
class AddVisitReasonToAppointments extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('appointments')) {
            return;
        }

        if (!$this->db->fieldExists('visit_reason', 'appointments')) {
            $this->forge->addColumn('appointments', [
                'visit_reason' => [
                    'type'  => 'TEXT',
                    'null'  => true,
                    'after' => 'other_requests',
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('appointments') && $this->db->fieldExists('visit_reason', 'appointments')) {
            $this->forge->dropColumn('appointments', 'visit_reason');
        }
    }
}
