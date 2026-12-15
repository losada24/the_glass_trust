<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Loading a rack for delivery no longer empties it (that is done by hand in Factory Point → Racks):
 * pieces already loaded go back to their rack, unless the rack now holds another customer's glass.
 */
class RestoreLoadedRackPieces extends Migration
{
    public function up()
    {
        $this->db->query("INSERT INTO rack_pieces (rack_id, item_id, unit, client_key, client_name, placed_at, placed_by)
            SELECT d.rack_id, d.item_id, d.unit, d.client_key, d.client_name, d.placed_at, d.placed_by FROM delivered_pieces d
            WHERE d.rack_id IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM rack_pieces p WHERE p.item_id = d.item_id AND p.unit = d.unit)
              AND NOT EXISTS (SELECT 1 FROM rack_pieces p WHERE p.rack_id = d.rack_id AND p.client_key != d.client_key)");
    }

    public function down()
    {
    }
}
