<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RenameStaffRole extends Migration
{
    public function up()
    {
        // Roles are now: admin, user, dealer ("staff" became "user").
        $this->db->table('users')->where('role', 'staff')->update(['role' => 'user']);
    }

    public function down()
    {
        $this->db->table('users')->where('role', 'user')->update(['role' => 'staff']);
    }
}
