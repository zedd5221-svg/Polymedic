<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The radiologist records which prior study a report was compared with
 * ("Chest PA dated Feb 15, 2026", or "None available"). It prints above
 * the Impression, as a real radiology report does.
 */
class AddComparisonToDiagnosticRequests extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('diagnostic_requests')) {
            return;
        }

        if (!$this->db->fieldExists('comparison', 'diagnostic_requests')) {
            $this->forge->addColumn('diagnostic_requests', [
                'comparison' => [
                    'type'  => 'TEXT',
                    'null'  => true,
                    'after' => 'interpretation',
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('diagnostic_requests') && $this->db->fieldExists('comparison', 'diagnostic_requests')) {
            $this->forge->dropColumn('diagnostic_requests', 'comparison');
        }
    }
}
