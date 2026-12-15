<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Acceptance details filled in after the customer signs: printed on the quote's "Accepted by / PO reference / Date" lines. */
class AddAcceptanceToQuotes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
            'accept_name'      => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'accept_reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'accept_date'      => ['type' => 'DATE', 'null' => true],
        ]);
    }

    public function down()
    {
        foreach (['accept_name', 'accept_reference', 'accept_date'] as $c) {
            $this->forge->dropColumn('quotes', $c);
        }
    }
}
