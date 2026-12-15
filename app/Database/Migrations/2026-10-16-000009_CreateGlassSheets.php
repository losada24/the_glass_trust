<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateGlassSheets extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'glass_id'   => ['type' => 'INTEGER', 'unsigned' => true],
            'width'      => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'height'     => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'price'      => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
            'supplier'   => ['type' => 'VARCHAR', 'constraint' => 120],
            'is_active'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('glass_id', 'glass', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('glass_sheets');

        // A sheet is unique by glass + size + supplier.
        $this->db->query('CREATE UNIQUE INDEX glass_sheets_unique ON glass_sheets (glass_id, width, height, supplier)');
    }

    public function down()
    {
        $this->forge->dropTable('glass_sheets');
    }
}
