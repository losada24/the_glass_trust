<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Which sidebar sections each user may open (JSON list of menu slugs; NULL = all of them). Admins always see everything. */
class AddMenuAccessToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'menu_access' => ['type' => 'TEXT', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('users', 'menu_access');
    }
}
