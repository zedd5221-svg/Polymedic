<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Patients booking online can attach photos of a request ("reseta")
 * from another doctor. The files live in writable/uploads/reseta
 * (not web-accessible); this column holds their file names as JSON.
 */
class AddResetaImagesToAppointments extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('appointments')) {
            return;
        }

        if (!$this->db->fieldExists('reseta_images', 'appointments')) {
            $this->forge->addColumn('appointments', [
                'reseta_images' => [
                    'type'  => 'TEXT',
                    'null'  => true,
                    'after' => 'visit_reason',
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('appointments') && $this->db->fieldExists('reseta_images', 'appointments')) {
            $this->forge->dropColumn('appointments', 'reseta_images');
        }
    }
}
