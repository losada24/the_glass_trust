<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Racks get their own menu: a name (unique, optional) and a photo of where the rack is. */
class AddNamePhotoToRacks extends Migration
{
    public function up()
    {
        $this->forge->addColumn('racks', [
            'name'  => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'photo' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('racks', ['name', 'photo']);
    }
}
