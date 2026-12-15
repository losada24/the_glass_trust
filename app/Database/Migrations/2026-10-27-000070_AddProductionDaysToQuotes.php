<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Production time of a quote / order in days, set by admins and users. Empty (NULL) = the lead time of Settings. */
class AddProductionDaysToQuotes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
            'production_days' => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true, 'null' => true, 'after' => 'super_rush'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quotes', 'production_days');
    }
}
