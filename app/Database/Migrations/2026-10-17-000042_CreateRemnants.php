<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Remnants: leftover pieces of processed sheets kept to be used later. A remnant is a rectangle,
 * or an L shape (a rectangle with one corner cut out: notch width × height at notch_corner).
 */
class CreateRemnants extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'code'         => ['type' => 'VARCHAR', 'constraint' => 20],
            'glass_id'     => ['type' => 'INTEGER', 'unsigned' => true],
            'shape'        => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'rect'],
            'width'        => ['type' => 'DECIMAL', 'constraint' => '10,3'],
            'height'       => ['type' => 'DECIMAL', 'constraint' => '10,3'],
            'notch_width'  => ['type' => 'DECIMAL', 'constraint' => '10,3', 'default' => 0],
            'notch_height' => ['type' => 'DECIMAL', 'constraint' => '10,3', 'default' => 0],
            'notch_corner' => ['type' => 'VARCHAR', 'constraint' => 2, 'default' => 'tr'],
            'quantity'     => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 1],
            'location'     => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'source'       => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'notes'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'       => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'available'],
            'created_by'   => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->addKey('glass_id');
        $this->forge->createTable('remnants');
    }

    public function down()
    {
        $this->forge->dropTable('remnants');
    }
}
