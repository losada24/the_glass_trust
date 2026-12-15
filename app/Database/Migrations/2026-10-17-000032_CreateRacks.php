<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Racks where cut glass waits for delivery. rack_pieces holds one row per piece placed in a rack;
 * a rack only takes pieces of one customer (client_key) and is free again when it is empty.
 */
class CreateRacks extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 40],
            'is_active'  => ['type' => 'INTEGER', 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('racks', true);

        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'auto_increment' => true],
            'rack_id'     => ['type' => 'INTEGER'],
            'item_id'     => ['type' => 'INTEGER'],
            'client_key'  => ['type' => 'VARCHAR', 'constraint' => 190],
            'client_name' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'placed_at'   => ['type' => 'DATETIME', 'null' => true],
            'placed_by'   => ['type' => 'INTEGER', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('rack_id');
        $this->forge->addKey('item_id');
        $this->forge->createTable('rack_pieces', true);

        $now = date('Y-m-d H:i:s');
        for ($i = 1; $i <= 10; $i++) {
            $this->db->table('racks')->insert(['code' => sprintf('RACK-%02d', $i), 'is_active' => 1, 'created_at' => $now]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('rack_pieces', true);
        $this->forge->dropTable('racks', true);
    }
}
