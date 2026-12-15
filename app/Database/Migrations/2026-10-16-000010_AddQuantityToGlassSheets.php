<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddQuantityToGlassSheets extends Migration
{
    public function up()
    {
        $this->forge->addColumn('glass_sheets', [
            'quantity' => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 1],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('glass_sheets', 'quantity');
    }
}
