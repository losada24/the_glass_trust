<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Glass category: Laminated (two lites + interlayer) or a single sheet for Shower / Partition. */
class AddCategoryToGlass extends Migration
{
    public function up()
    {
        $this->forge->addColumn('glass', [
            'category' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Laminated'],
        ]);
        $this->db->query("UPDATE glass SET category = 'Laminated' WHERE category IS NULL OR category = ''");
        // The same thickness and color can now exist as laminated and as a single sheet.
        $this->forge->dropKey('glass', 'glass_combo_unique', false);
        $this->db->query('CREATE UNIQUE INDEX glass_combo_unique ON glass (category, thickness, laminate, interior_glass, exterior_tint, glass_type)');
    }

    public function down()
    {
        $this->forge->dropKey('glass', 'glass_combo_unique', false);
        $this->db->query('CREATE UNIQUE INDEX glass_combo_unique ON glass (thickness, laminate, interior_glass, exterior_tint, glass_type)');
        $this->forge->dropColumn('glass', 'category');
    }
}
