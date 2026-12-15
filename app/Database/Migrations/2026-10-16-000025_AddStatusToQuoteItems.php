<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Production status of each line once its quote is an order (NULL while it is only a quote). */
class AddStatusToQuoteItems extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quote_items', [
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
        ]);
        // Lines of quotes that are already orders start as "ordered".
        $this->db->query("UPDATE quote_items SET status = 'ordered' WHERE quote_id IN (SELECT quote_id FROM orders)");
    }

    public function down()
    {
        $this->forge->dropColumn('quote_items', 'status');
    }
}
