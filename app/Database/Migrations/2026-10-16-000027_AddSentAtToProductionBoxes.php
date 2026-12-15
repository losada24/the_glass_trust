<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** When a box's .dat was last sent to the optimizer folder. */
class AddSentAtToProductionBoxes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('production_boxes', [
            'sent_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('production_boxes', 'sent_at');
    }
}
