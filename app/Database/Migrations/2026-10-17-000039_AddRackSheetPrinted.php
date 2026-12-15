<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Organize Deliveries: when the racks sheet of a ready order was marked as printed, and by whom. */
class AddRackSheetPrinted extends Migration
{
    public function up()
    {
        $this->forge->addColumn('orders', [
            'racks_printed_at' => ['type' => 'DATETIME', 'null' => true],
            'racks_printed_by' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('orders', ['racks_printed_at', 'racks_printed_by']);
    }
}
