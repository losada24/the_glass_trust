<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Racks can be marked B/O (back order): a B/O rack is left out of Organize Deliveries. */
class AddBackOrderToRacks extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('is_bo', 'racks')) {
            $this->forge->addColumn('racks', [
                'is_bo' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('is_bo', 'racks')) {
            $this->forge->dropColumn('racks', 'is_bo');
        }
    }
}
