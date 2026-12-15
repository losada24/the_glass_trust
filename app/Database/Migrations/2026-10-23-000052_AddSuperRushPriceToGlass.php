<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** A second price per square foot for super rush orders, kept next to the regular price of each glass. */
class AddSuperRushPriceToGlass extends Migration
{
    public function up()
    {
        $this->forge->addColumn('glass', [
            'price_super_rush_sqft' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('glass', 'price_super_rush_sqft');
    }
}
