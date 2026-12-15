<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Glass type: Ann (annealed), HS (heat strengthened) or SGP. Existing glass starts as Ann. */
class AddGlassTypeToGlass extends Migration
{
    public function up()
    {
        $this->forge->addColumn('glass', [
            'glass_type' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'Ann'],
        ]);
        $this->db->query("UPDATE glass SET glass_type = 'Ann' WHERE glass_type IS NULL OR glass_type = ''");
        // The same build-up can now exist as Ann, HS and SGP.
        $this->forge->dropKey('glass', 'glass_combo_unique', false);
        $this->db->query('CREATE UNIQUE INDEX glass_combo_unique ON glass (thickness, laminate, interior_glass, exterior_tint, glass_type)');
    }

    public function down()
    {
        $this->forge->dropKey('glass', 'glass_combo_unique', false);
        $this->forge->dropColumn('glass', 'glass_type');
        $this->db->query('CREATE UNIQUE INDEX glass_combo_unique ON glass (thickness, laminate, interior_glass, exterior_tint)');
    }
}
