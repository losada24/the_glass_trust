<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * QuickBooks Online: what was sent from Glass Trust (clients as Customers, orders as Invoices),
 * with the QuickBooks id, the invoice number and the result of the last send.
 */
class CreateQboLinks extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'entity'     => ['type' => 'VARCHAR', 'constraint' => 12],   // client | order
            'local_id'   => ['type' => 'INTEGER', 'unsigned' => true],
            'realm_id'   => ['type' => 'VARCHAR', 'constraint' => 40],   // QuickBooks company it was sent to
            'qbo_id'     => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'doc_number' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'status'     => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'sent'],   // sent | error
            'error'      => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'sent_by'    => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['entity', 'local_id', 'realm_id']);
        $this->forge->createTable('qbo_links');
    }

    public function down()
    {
        $this->forge->dropTable('qbo_links');
    }
}
