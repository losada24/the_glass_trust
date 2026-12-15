<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Proveedores: suppliers, the products bought from each one, and purchase orders sent to them by email
 * (numbered SPO-0001, SPO-0002… with their own counter, apart from the quotes' PO numbers).
 */
class CreateSuppliers extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 120],
            'contact_name' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'email'        => ['type' => 'VARCHAR', 'constraint' => 190],
            'cc_email'     => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'phone'        => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'address'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'notes'        => ['type' => 'TEXT', 'null' => true],
            'is_active'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('name');
        $this->forge->createTable('suppliers');

        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'supplier_id' => ['type' => 'INTEGER', 'unsigned' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 160],
            'sku'         => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],   // supplier's own code
            'unit'        => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'ea'],
            'price'       => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('supplier_id');
        $this->forge->createTable('supplier_products');

        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'po_number'   => ['type' => 'VARCHAR', 'constraint' => 20],
            'supplier_id' => ['type' => 'INTEGER', 'unsigned' => true],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'draft'],   // draft | sent
            'notes'       => ['type' => 'TEXT', 'null' => true],
            'total'       => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'sent_to'     => ['type' => 'VARCHAR', 'constraint' => 400, 'null' => true],
            'sent_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_by'  => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('po_number');
        $this->forge->addKey('supplier_id');
        $this->forge->createTable('supplier_orders');

        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'order_id'   => ['type' => 'INTEGER', 'unsigned' => true],
            'product_id' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 160],   // copied so the PO keeps it if the product changes
            'sku'        => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'unit'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'ea'],
            'quantity'   => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 1],
            'price'      => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('order_id');
        $this->forge->createTable('supplier_order_items');

        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'order_id'    => ['type' => 'INTEGER', 'unsigned' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 200],   // original file name
            'stored_name' => ['type' => 'VARCHAR', 'constraint' => 80],    // under writable/uploads/supplier-orders/
            'mime'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'size'        => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 0],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('order_id');
        $this->forge->createTable('supplier_order_files');

        $this->db->table('counters')->insert(['name' => 'supplier_order', 'value' => 0]);
    }

    public function down()
    {
        $this->db->table('counters')->where('name', 'supplier_order')->delete();
        foreach (['supplier_order_files', 'supplier_order_items', 'supplier_orders', 'supplier_products', 'suppliers'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
