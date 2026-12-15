<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Lines taken off a quote because no Glass Sheet is big enough to cut them (listed apart on the acknowledgement). */
class CreateQuoteRemovedItems extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'quote_id'    => ['type' => 'INTEGER', 'unsigned' => true],
            'uid'         => ['type' => 'VARCHAR', 'constraint' => 20],
            'position'    => ['type' => 'INTEGER', 'default' => 0],
            'mark'        => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'reference'   => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'glass_id'    => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'glass_label' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'description' => ['type' => 'TEXT', 'null' => true],
            'width'       => ['type' => 'DECIMAL', 'constraint' => '10,3'],
            'height'      => ['type' => 'DECIMAL', 'constraint' => '10,3'],
            'quantity'    => ['type' => 'INTEGER', 'default' => 1],
            'reason'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'removed_by'  => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'removed_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('quote_id');
        $this->forge->createTable('quote_removed_items');
    }

    public function down()
    {
        $this->forge->dropTable('quote_removed_items');
    }
}
