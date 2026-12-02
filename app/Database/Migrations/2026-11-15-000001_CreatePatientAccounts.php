<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/*
 * Patient accounts for online booking.
 *
 * A visitor must create an account (email + password) and prove the
 * email is theirs with a one-time code before they can book. This is
 * what stops fake patients and bots from flooding the appointment list.
 *
 * Unverified sign-ups are deleted after 24 hours (see PatientAccountModel).
 * Each online appointment records the account that booked it.
 */
class CreatePatientAccounts extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('patient_accounts')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'email'             => ['type' => 'VARCHAR', 'constraint' => 100],
                'password_hash'     => ['type' => 'VARCHAR', 'constraint' => 255],
                'is_verified'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'verified_at'       => ['type' => 'DATETIME', 'null' => true],

                // one-time email code (only its hash is stored)
                'code_hash'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'code_expires_at'   => ['type' => 'DATETIME', 'null' => true],
                'code_attempts'     => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
                'code_sent_at'      => ['type' => 'DATETIME', 'null' => true],
                'code_sends'        => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
                'code_window_start' => ['type' => 'DATETIME', 'null' => true],

                // sign-in protection
                'failed_logins'     => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
                'locked_until'      => ['type' => 'DATETIME', 'null' => true],
                'last_login_at'     => ['type' => 'DATETIME', 'null' => true],

                'created_ip'        => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('email');
            $this->forge->addKey(['is_verified', 'created_at']);
            $this->forge->createTable('patient_accounts');
        }

        if (! $this->db->fieldExists('patient_account_id', 'appointments')) {
            $this->forge->addColumn('appointments', [
                'patient_account_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'id'],
            ]);
            $this->db->query('ALTER TABLE `appointments` ADD INDEX `idx_appointments_patient_account` (`patient_account_id`)');
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('patient_account_id', 'appointments')) {
            $this->forge->dropColumn('appointments', 'patient_account_id');
        }
        $this->forge->dropTable('patient_accounts', true);
    }
}
