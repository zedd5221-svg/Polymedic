<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/*
 * Temporary -> regular patient accounts.
 *
 *  full_name, contact_number  collected at sign-up (no birthday)
 *  email_canonical            the address with Gmail dots / +tags removed,
 *                             unique, so look-alike Gmail addresses can't
 *                             open a second account
 *  status                     temporary (new) | regular (approved at the visit)
 *  patient_id, approved_at    set when staff approve the first appointment:
 *                             the account is linked to the official patient record
 */
class AddStatusToPatientAccounts extends Migration
{
    public function up()
    {
        $fields = [
            'full_name'       => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'after' => 'id'],
            'contact_number'  => ['type' => 'VARCHAR', 'constraint' => 20,  'null' => true, 'after' => 'full_name'],
            'email_canonical' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'email'],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'temporary', 'after' => 'is_verified'],
            'patient_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'status'],
            'approved_at'     => ['type' => 'DATETIME', 'null' => true, 'after' => 'patient_id'],
        ];
        $add = [];
        foreach ($fields as $name => $def) {
            if (! $this->db->fieldExists($name, 'patient_accounts')) {
                $add[$name] = $def;
            }
        }
        if ($add !== []) {
            $this->forge->addColumn('patient_accounts', $add);
        }

        // Backfill the canonical email for any existing rows.
        foreach ($this->db->table('patient_accounts')->select('id, email')->get()->getResultArray() as $row) {
            $this->db->table('patient_accounts')->where('id', $row['id'])
                     ->update(['email_canonical' => \App\Models\PatientAccountModel::canonicalEmail($row['email'])]);
        }

        if (! $this->db->query("SHOW INDEX FROM patient_accounts WHERE Key_name = 'uq_patient_accounts_canonical'")->getRow()) {
            $this->db->query('ALTER TABLE patient_accounts ADD UNIQUE INDEX uq_patient_accounts_canonical (email_canonical)');
        }
        if (! $this->db->query("SHOW INDEX FROM patient_accounts WHERE Key_name = 'idx_patient_accounts_status'")->getRow()) {
            $this->db->query('ALTER TABLE patient_accounts ADD INDEX idx_patient_accounts_status (status)');
        }
    }

    public function down()
    {
        foreach (['full_name', 'contact_number', 'email_canonical', 'status', 'patient_id', 'approved_at'] as $name) {
            if ($this->db->fieldExists($name, 'patient_accounts')) {
                $this->forge->dropColumn('patient_accounts', $name);
            }
        }
    }
}
