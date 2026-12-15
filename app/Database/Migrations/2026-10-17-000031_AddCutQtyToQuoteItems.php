<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Pieces of a line already cut (Factory Point marks one piece at a time); the line is "Cut" when all are. */
class AddCutQtyToQuoteItems extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quote_items', [
            'cut_qty' => ['type' => 'INTEGER', 'null' => false, 'default' => 0],
        ]);
        $this->db->query("UPDATE quote_items SET cut_qty = quantity WHERE status = 'cut'");
    }

    public function down()
    {
        $this->forge->dropColumn('quote_items', 'cut_qty');
    }
}
