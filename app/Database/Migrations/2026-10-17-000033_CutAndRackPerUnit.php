<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Cut and rack per piece: quote_items.cut_units lists the cut pieces of a line (JSON, e.g. [1,3]) and
 * rack_pieces.unit says which piece of the line is in the rack, so each piece can be undone on its own.
 */
class CutAndRackPerUnit extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quote_items', ['cut_units' => ['type' => 'TEXT', 'null' => true]]);
        $this->forge->addColumn('rack_pieces', ['unit' => ['type' => 'INTEGER', 'null' => true]]);

        foreach ($this->db->table('quote_items')->where('cut_qty >', 0)->orWhere('status', 'cut')->get()->getResultArray() as $l) {
            $n = $l['status'] === 'cut' ? (int) $l['quantity'] : (int) $l['cut_qty'];
            $this->db->table('quote_items')->where('id', $l['id'])->update(['cut_units' => json_encode(range(1, max(1, $n))), 'cut_qty' => $n]);
        }
        $seen = [];
        foreach ($this->db->table('rack_pieces')->orderBy('id')->get()->getResultArray() as $p) {
            $seen[$p['item_id']] = ($seen[$p['item_id']] ?? 0) + 1;
            $this->db->table('rack_pieces')->where('id', $p['id'])->update(['unit' => $seen[$p['item_id']]]);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('quote_items', 'cut_units');
        $this->forge->dropColumn('rack_pieces', 'unit');
    }
}
