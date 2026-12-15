<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A Super Rush price per client + glass, next to the client's regular price. It starts at the glass's
 * super rush price; 0 means "use the glass's super rush price".
 */
class AddSuperRushToClientPrices extends Migration
{
    public function up()
    {
        $this->forge->addColumn('client_prices', [
            'price_super_rush_sqft' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
        ]);
        $this->db->query('UPDATE client_prices SET price_super_rush_sqft = (SELECT g.price_super_rush_sqft FROM glass g WHERE g.id = client_prices.glass_id)');
    }

    public function down()
    {
        $this->forge->dropColumn('client_prices', 'price_super_rush_sqft');
    }
}
