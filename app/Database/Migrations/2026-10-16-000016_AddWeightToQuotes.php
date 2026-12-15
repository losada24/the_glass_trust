<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddWeightToQuotes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quote_items', [
            'weight_lb' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
        ]);
        $this->forge->addColumn('quotes', [
            'total_weight' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
        ]);

        // Backfill quotes saved before weights existed.
        $perSqft = ['5/16"' => 0.312, '7/16"' => 0.437, '9/16"' => 0.562];
        $items   = $this->db->query('SELECT qi.id, qi.quote_id, qi.area_sqft, qi.quantity, g.thickness FROM quote_items qi JOIN glass g ON g.id = qi.glass_id')->getResultArray();
        foreach ($items as $it) {
            $w = round((float) $it['area_sqft'] * (int) $it['quantity'] * ($perSqft[$it['thickness']] ?? 0) * 13.0, 2);
            $this->db->query('UPDATE quote_items SET weight_lb = ? WHERE id = ?', [$w, $it['id']]);
        }
        $this->db->query('UPDATE quotes SET total_weight = COALESCE((SELECT SUM(weight_lb) FROM quote_items WHERE quote_id = quotes.id), 0)');
    }

    public function down()
    {
        $this->forge->dropColumn('quote_items', 'weight_lb');
        $this->forge->dropColumn('quotes', 'total_weight');
    }
}
