<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** A box is "in production" (green) once its file is downloaded; sheets_html keeps the printed sheets for a reprint. */
class AddProductionToBoxes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('production_boxes', [
            'produced_at' => ['type' => 'DATETIME', 'null' => true],
            'sheets_html' => ['type' => 'TEXT', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('production_boxes', ['produced_at', 'sheets_html']);
    }
}
