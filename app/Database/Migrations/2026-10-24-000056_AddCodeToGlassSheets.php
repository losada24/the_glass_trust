<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** An optional code on each glass sheet (e.g. the supplier's item code); empty by default. */
class AddCodeToGlassSheets extends Migration
{
    public function up()
    {
        $this->forge->addColumn('glass_sheets', [
            'code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('glass_sheets', 'code');
    }
}
