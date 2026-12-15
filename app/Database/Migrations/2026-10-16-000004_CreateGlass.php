<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateGlass extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'             => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'thickness'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'laminate'       => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'interior_glass' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'exterior_tint'  => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'price_sqft'     => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
            'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('glass');
    }

    public function down()
    {
        $this->forge->dropTable('glass');
    }
}
