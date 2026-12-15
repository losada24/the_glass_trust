<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** A quote marked Super Rush is priced with each glass's super rush price per square foot. */
class AddSuperRushToQuotes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
            'super_rush' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quotes', 'super_rush');
    }
}
