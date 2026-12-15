<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateClientPrices extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'client_id'  => ['type' => 'INTEGER', 'unsigned' => true],
            'glass_id'   => ['type' => 'INTEGER', 'unsigned' => true],
            'price_sqft' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('client_id', 'clients', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('glass_id', 'glass', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('client_prices');

        // One price per client + glass.
        $this->db->query('CREATE UNIQUE INDEX client_prices_unique ON client_prices (client_id, glass_id)');

        // Backfill: every existing client gets every existing glass at its current base price.
        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'INSERT INTO client_prices (client_id, glass_id, price_sqft, created_at, updated_at)
             SELECT c.id, g.id, g.price_sqft, ?, ? FROM clients c CROSS JOIN glass g',
            [$now, $now]
        );
    }

    public function down()
    {
        $this->forge->dropTable('client_prices');
    }
}
