<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUsernameToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'username' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true, 'after' => 'name'],
        ]);
        $this->db->query('CREATE UNIQUE INDEX users_username_unique ON users (username)');

        // Default user: admin / admin@2026
        $this->db->table('users')->where('email', 'admin@glassthrow.com')->update([
            'username' => 'admin',
            'password' => password_hash('admin@2026', PASSWORD_DEFAULT),
        ]);
    }

    public function down()
    {
        $this->forge->dropKey('users', 'users_username_unique', false);
        $this->forge->dropColumn('users', 'username');
    }
}
