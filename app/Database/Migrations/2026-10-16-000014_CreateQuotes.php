<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateQuotes extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'               => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'po_number'        => ['type' => 'VARCHAR', 'constraint' => 40],
            'client_id'        => ['type' => 'INTEGER', 'unsigned' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'draft'],
            'quote_date'       => ['type' => 'DATE'],
            'valid_until'      => ['type' => 'DATE', 'null' => true],
            'project_name'     => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'job_address'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'terms'            => ['type' => 'TEXT', 'null' => true],
            'notes'            => ['type' => 'TEXT', 'null' => true],
            'subtotal'         => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'discount_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'discount_amount'  => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'tax_percent'      => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'tax_amount'       => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'total'            => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'created_by'       => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('client_id', 'clients', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('quotes');

        // The PO number can only be used once.
        $this->db->query('CREATE UNIQUE INDEX quotes_po_unique ON quotes (po_number)');

        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'quote_id'    => ['type' => 'INTEGER', 'unsigned' => true],
            'position'    => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 0],
            'mark'        => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => ''],
            'glass_id'    => ['type' => 'INTEGER', 'unsigned' => true],
            'glass_label' => ['type' => 'VARCHAR', 'constraint' => 200],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'width'       => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'height'      => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'quantity'    => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 1],
            'price_sqft'  => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
            'area_sqft'   => ['type' => 'DECIMAL', 'constraint' => '12,4', 'default' => 0],
            'line_total'  => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('quote_id', 'quotes', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('glass_id', 'glass', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('quote_items');
    }

    public function down()
    {
        $this->forge->dropTable('quote_items');
        $this->forge->dropTable('quotes');
    }
}
