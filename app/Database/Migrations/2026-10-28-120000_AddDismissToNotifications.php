<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Deleting notifications from the bell. dismissed_at = the user deleted it (read_at is set too); due_at = the deadline a
 * Super Rush / overdue notice was about, so a deleted one is not sent again to that user unless the deadline changes.
 */
class AddDismissToNotifications extends Migration
{
    public function up()
    {
        // Only the columns that are missing (a server where one was already added by hand does not fail).
        $this->db->resetDataCache();
        $add = [];
        if (! $this->db->fieldExists('dismissed_at', 'notifications')) {
            $add['dismissed_at'] = ['type' => 'DATETIME', 'null' => true, 'after' => 'read_at'];
        }
        if (! $this->db->fieldExists('due_at', 'notifications')) {
            $add['due_at'] = ['type' => 'DATETIME', 'null' => true, 'after' => 'quote_id'];
        }
        if ($add) {
            $this->forge->addColumn('notifications', $add);
        }
    }

    public function down()
    {
        $this->db->resetDataCache();
        foreach (['dismissed_at', 'due_at'] as $col) {
            if ($this->db->fieldExists($col, 'notifications')) {
                $this->forge->dropColumn('notifications', $col);
            }
        }
    }
}
