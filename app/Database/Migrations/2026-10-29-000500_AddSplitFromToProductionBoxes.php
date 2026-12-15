<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Boxes made with "Move to a new box" (Process Orders → Priority glass): the box their glass came out of and the
 * optional reason, shown on the box. Running it again changes nothing.
 */
class AddSplitFromToProductionBoxes extends Migration
{
    public function up()
    {
        $fields = [];
        if (! $this->db->fieldExists('split_from', 'production_boxes')) {
            $fields['split_from'] = ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true];
        }
        if (! $this->db->fieldExists('split_reason', 'production_boxes')) {
            $fields['split_reason'] = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true];
        }
        if ($fields) {
            $this->forge->addColumn('production_boxes', $fields);
        }
    }

    public function down()
    {
        foreach (['split_reason', 'split_from'] as $f) {
            if ($this->db->fieldExists($f, 'production_boxes')) {
                $this->forge->dropColumn('production_boxes', $f);
            }
        }
    }
}
