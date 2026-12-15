<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddMinAlertToGlassSheets extends Migration
{
    public function up()
    {
        // Low-stock threshold: alert when quantity <= min_alert.
        $this->forge->addColumn('glass_sheets', [
            'min_alert' => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 0],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('glass_sheets', 'min_alert');
    }
}
