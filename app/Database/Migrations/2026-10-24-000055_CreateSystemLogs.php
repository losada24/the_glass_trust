<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** System log: one row per action in the app (every save, delete, sign-in…) and per API call, with its result. */
class CreateSystemLogs extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'auto_increment' => true],
            'created_at' => ['type' => 'DATETIME'],
            'source'     => ['type' => 'VARCHAR', 'constraint' => 10],          // app, api, auth
            'method'     => ['type' => 'VARCHAR', 'constraint' => 10],
            'path'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'module'     => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'status'     => ['type' => 'INTEGER', 'default' => 200],          // HTTP status of the answer
            'ok'         => ['type' => 'INTEGER', 'default' => 1],            // 0 = failed / refused
            'user_id'    => ['type' => 'INTEGER', 'null' => true],
            'user_name'  => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'user_role'  => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'ip'         => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'message'    => ['type' => 'TEXT', 'null' => true],
            'details'    => ['type' => 'TEXT', 'null' => true],               // JSON: user agent, query, login tried…
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->addKey('user_id');
        $this->forge->createTable('system_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('system_logs', true);
    }
}
