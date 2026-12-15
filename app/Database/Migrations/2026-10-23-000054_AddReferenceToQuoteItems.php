<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** A free-text reference on each quote / order line; empty by default. */
class AddReferenceToQuoteItems extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quote_items', [
            'reference' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quote_items', 'reference');
    }
}
