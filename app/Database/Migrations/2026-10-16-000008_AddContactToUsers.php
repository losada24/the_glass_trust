<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddContactToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'phone'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'company' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'address' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('users', ['phone', 'company', 'address']);
    }
}
