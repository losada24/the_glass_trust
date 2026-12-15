<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A client's own Super Rush price per glass. Empty (NULL) means the client pays the glass's Super Rush price,
 * so it keeps following that price until someone sets a different one for the client.
 */
class AddSuperRushToClientPrices extends Migration
{
    public function up()
    {
        $this->forge->addColumn('client_prices', [
            'price_super_rush_sqft' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true, 'after' => 'price_sqft'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('client_prices', 'price_super_rush_sqft');
    }
}
