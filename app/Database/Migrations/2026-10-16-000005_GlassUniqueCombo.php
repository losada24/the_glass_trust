<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class GlassUniqueCombo extends Migration
{
    public function up()
    {
        $this->db->query('CREATE UNIQUE INDEX glass_combo_unique ON glass (thickness, laminate, interior_glass, exterior_tint)');
    }

    public function down()
    {
        $this->forge->dropKey('glass', 'glass_combo_unique', false);
    }
}
