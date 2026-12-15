<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Factory Point Delivery: each piece loaded on the truck (scanning its rack). One load = one rack scanned,
 * kept so the last load can be undone and the pieces go back to their rack.
 */
class CreateDeliveredPieces extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'load_id'      => ['type' => 'VARCHAR', 'constraint' => 32],
            'item_id'      => ['type' => 'INTEGER', 'unsigned' => true],
            'unit'         => ['type' => 'INTEGER', 'unsigned' => true],
            'rack_id'      => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'rack_code'    => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'client_key'   => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'client_name'  => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'placed_at'    => ['type' => 'DATETIME', 'null' => true],
            'placed_by'    => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'delivered_at' => ['type' => 'DATETIME', 'null' => true],
            'delivered_by' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('load_id');
        $this->forge->addKey('item_id');
        $this->forge->createTable('delivered_pieces');
    }

    public function down()
    {
        $this->forge->dropTable('delivered_pieces');
    }
}
