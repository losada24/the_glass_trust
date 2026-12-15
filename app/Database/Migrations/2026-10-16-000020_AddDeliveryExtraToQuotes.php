<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDeliveryExtraToQuotes extends Migration
{
    public function up()
    {
        // Delivery and one extra charge are added after tax; existing quotes get 0.
        $this->forge->addColumn('quotes', [
            'delivery_price' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'extra_label'    => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'extra_amount'   => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quotes', ['delivery_price', 'extra_label', 'extra_amount']);
    }
}
