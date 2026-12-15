<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * B/O (back order) checkbox of each quote / order line. Its only effect: the glass shows in blue with "B/O" in
 * Factory Point's list of a box. Running it again changes nothing.
 */
class AddBackOrderToQuoteItems extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('back_order', 'quote_items')) {
            $this->forge->addColumn('quote_items', [
                'back_order' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('back_order', 'quote_items')) {
            $this->forge->dropColumn('quote_items', 'back_order');
        }
    }
}
