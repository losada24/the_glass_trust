<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** The reference on each quote / order line goes from 60 to 180 characters. Running it again changes nothing. */
class WidenQuoteItemReference extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('quote_items', [
            'reference' => ['name' => 'reference', 'type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
        ]);
    }

    public function down()
    {
        // Longer references are cut to 60 first so going back does not fail in strict mode.
        $this->db->query('UPDATE quote_items SET reference = LEFT(reference, 60) WHERE CHAR_LENGTH(reference) > 60');
        $this->forge->modifyColumn('quote_items', [
            'reference' => ['name' => 'reference', 'type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
        ]);
    }
}
