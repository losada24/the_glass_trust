<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Priority glass of a production box (Process Orders → "Priority glass"): always kept in the optimization and never
 * moved to another box by the yield filter. Running it again changes nothing.
 */
class AddOptPriorityToQuoteItems extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('opt_priority', 'quote_items')) {
            $this->forge->addColumn('quote_items', [
                'opt_priority' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('opt_priority', 'quote_items')) {
            $this->forge->dropColumn('quote_items', 'opt_priority');
        }
    }
}
