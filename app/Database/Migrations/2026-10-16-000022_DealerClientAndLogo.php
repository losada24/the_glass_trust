<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Dealers: linked to an existing client, with their own logo. (Also adds the "factory" role, which needs no column.) */
class DealerClientAndLogo extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'client_id' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'logo'      => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('users', 'client_id');
        $this->forge->dropColumn('users', 'logo');
    }
}
