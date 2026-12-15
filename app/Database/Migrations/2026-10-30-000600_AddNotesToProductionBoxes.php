<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A note on each production box (Process Orders → box → Note), shown with an info icon on the box.
 * Running it again changes nothing.
 */
class AddNotesToProductionBoxes extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('notes', 'production_boxes')) {
            $this->forge->addColumn('production_boxes', ['notes' => ['type' => 'TEXT', 'null' => true]]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('notes', 'production_boxes')) {
            $this->forge->dropColumn('production_boxes', 'notes');
        }
    }
}
