<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Remnants created by themselves when a box's cutting file is downloaded remember that box. */
class AddBoxToRemnants extends Migration
{
    public function up()
    {
        $this->forge->addColumn('remnants', [
            'box_id'  => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'plan_no' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('remnants', ['box_id', 'plan_no']);
    }
}
