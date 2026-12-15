<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Replacement glass: a line made again (broken, wrong size…) points to the line it replaces. */
class AddReplacementToQuoteItems extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quote_items', [
            'replaces_item_id' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'replace_reason'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'replaced_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quote_items', ['replaces_item_id', 'replace_reason', 'replaced_at']);
    }
}
