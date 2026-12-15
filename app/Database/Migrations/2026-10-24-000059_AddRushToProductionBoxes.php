<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** A box made only for Super Rush glass: it is processed on its own and normal pieces never go into it. */
class AddRushToProductionBoxes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('production_boxes', [
            'is_rush' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('production_boxes', 'is_rush');
    }
}
