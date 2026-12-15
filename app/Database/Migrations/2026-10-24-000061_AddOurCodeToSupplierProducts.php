<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * "Our code" on supplier products: the Glass Trust code (a Product Code or Glass Sheet Code) the supplier's own code
 * stands for, so several suppliers can sell the same item under different codes. Purchase order lines copy it, and
 * receiving an order adds stock by it (falling back to the supplier code when it is empty).
 */
class AddOurCodeToSupplierProducts extends Migration
{
    public function up()
    {
        $this->forge->addColumn('supplier_products', [
            'our_code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true, 'after' => 'sku'],
        ]);
        $this->forge->addColumn('supplier_order_items', [
            'our_code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true, 'after' => 'sku'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('supplier_order_items', 'our_code');
        $this->forge->dropColumn('supplier_products', 'our_code');
    }
}
