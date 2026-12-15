<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Products: the supplier items used every day (screws, silicone, spacers…), with their stock. Their Code matches purchase order lines. */
class CreateProducts extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'        => ['type' => 'VARCHAR', 'constraint' => 60],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 150],
            'description' => ['type' => 'TEXT', 'null' => true],
            'unit'        => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'ea'],
            'quantity'    => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'min_alert'   => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'supplier_id' => ['type' => 'INTEGER', 'null' => true],
            'is_active'   => ['type' => 'INTEGER', 'default' => 1],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->addKey('supplier_id');
        $this->forge->createTable('products', true);
    }

    public function down()
    {
        $this->forge->dropTable('products', true);
    }
}
