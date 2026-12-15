<?php

namespace App\Database\Migrations;

use App\Models\GlassModel;
use CodeIgniter\Database\Migration;

/**
 * Descriptions carry the glass type on each lite: "1/8 Ann Clear + 0.090 Clear PVB + 1/8 Ann Clear".
 * Only descriptions still equal to the generated one change (glass and its quote lines); edited ones stay.
 */
class GlassTypeInDescription extends Migration
{
    public function up()
    {
        $this->swap(true);
    }

    public function down()
    {
        $this->swap(false);
    }

    private function swap(bool $withType): void
    {
        foreach ($this->db->table('glass')->get()->getResultArray() as $g) {
            $old = GlassModel::defaultDescription($g['thickness'], $g['laminate'], $g['interior_glass'], $g['exterior_tint']);
            $new = GlassModel::defaultDescription($g['thickness'], $g['laminate'], $g['interior_glass'], $g['exterior_tint'], $g['glass_type'] ?: 'Ann');
            [$from, $to] = $withType ? [$old, $new] : [$new, $old];
            $this->db->table('glass')->where('id', $g['id'])->where('description', $from)->update(['description' => $to]);
            $this->db->table('quote_items')->where('glass_id', $g['id'])->where('description', $from)->update(['description' => $to]);
        }
    }
}
