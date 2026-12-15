<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The sheets of a box's cutting plan, saved on Download file: which Glass Sheet each one uses and
 * which pieces (glass code + unit) it holds. When all its pieces are cut, one sheet leaves the stock.
 */
class CreateBoxSheets extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'box_id'     => ['type' => 'INTEGER', 'unsigned' => true],
            'sheet_id'   => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'plan_no'    => ['type' => 'INTEGER', 'unsigned' => true],
            'width'      => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'height'     => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'pieces'     => ['type' => 'TEXT'],
            'deducted'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'cut_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('box_id');
        $this->forge->createTable('box_sheets');
    }

    public function down()
    {
        $this->forge->dropTable('box_sheets');
    }
}
