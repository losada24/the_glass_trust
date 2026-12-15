<?php

namespace App\Database\Migrations;

use App\Models\GlassModel;
use CodeIgniter\Database\Migration;

class AddDescriptionToGlass extends Migration
{
    public function up()
    {
        $this->forge->addColumn('glass', [
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);

        // Backfill existing rows with the default description.
        foreach ($this->db->table('glass')->get()->getResultArray() as $row) {
            $this->db->table('glass')->where('id', $row['id'])->update([
                'description' => GlassModel::defaultDescription($row['thickness'], $row['laminate'], $row['interior_glass'], $row['exterior_tint']),
            ]);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('glass', 'description');
    }
}
