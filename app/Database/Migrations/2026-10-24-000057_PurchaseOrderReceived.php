<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Purchase orders are Open until they are marked as Received (when, by whom). Emailing one no longer
 * changes its status (sent_at / sent_to still record it). Existing draft / sent orders become Open.
 */
class PurchaseOrderReceived extends Migration
{
    public function up()
    {
        $this->forge->addColumn('supplier_orders', [
            'received_at' => ['type' => 'DATETIME', 'null' => true],
            'received_by' => ['type' => 'INTEGER', 'null' => true],
        ]);
        $this->db->table('supplier_orders')->whereIn('status', ['draft', 'sent'])->update(['status' => 'open']);
    }

    public function down()
    {
        $this->db->query("UPDATE supplier_orders SET status = CASE WHEN sent_at IS NULL THEN 'draft' ELSE 'sent' END");
        $this->forge->dropColumn('supplier_orders', ['received_at', 'received_by']);
    }
}
