<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Production boxes: glass of the same kind, from any order, grouped to be cut together.
 * Each line that goes to production lands in the open box for its glass.
 */
class CreateProductionBoxes extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'box_number'  => ['type' => 'VARCHAR', 'constraint' => 20],
            'glass_id'    => ['type' => 'INTEGER', 'constraint' => 11, 'unsigned' => true],
            'glass_label' => ['type' => 'VARCHAR', 'constraint' => 190],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'open'],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'closed_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('box_number');
        $this->forge->createTable('production_boxes');

        $this->forge->addColumn('quote_items', [
            'box_id' => ['type' => 'INTEGER', 'constraint' => 11, 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quote_items', 'box_id');
        $this->forge->dropTable('production_boxes');
    }
}
