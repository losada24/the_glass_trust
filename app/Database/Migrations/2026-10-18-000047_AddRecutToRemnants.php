<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A remnant cut in a box keeps its code: it takes the size of the leftover (or becomes "used" when nothing usable
 * is left). The box and what it was before are kept so "Back from production" can put it back as it was.
 */
class AddRecutToRemnants extends Migration
{
    public function up()
    {
        $this->forge->addColumn('remnants', [
            'recut_box_id'  => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'recut_plan_no' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'recut_from'    => ['type' => 'TEXT', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('remnants', ['recut_box_id', 'recut_plan_no', 'recut_from']);
    }
}
