<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddWalkinTaxExempt extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
            'walkin_tax_exempt' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'walkin_tax_id'     => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quotes', ['walkin_tax_exempt', 'walkin_tax_id']);
    }
}
