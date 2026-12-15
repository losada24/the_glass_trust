<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * PO tracking (System Log → PO tracking): every change of a PO, from the quote to the delivery.
 *
 * po_states: the last known state of each PO (JSON), compared after every action to find what changed.
 * po_events: one row per change found: who, when, what (field), the value before and after, and the action (system_logs row).
 */
class CreatePoTracking extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'quote_id'   => ['type' => 'INTEGER'],
            'po_number'  => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'hash'       => ['type' => 'VARCHAR', 'constraint' => 32],
            'state'      => ['type' => 'MEDIUMTEXT', 'null' => true],
            'active'     => ['type' => 'INTEGER', 'default' => 1],   // 0 = finished long ago: not compared on every action
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('quote_id', true);
        $this->forge->createTable('po_states', true);

        $this->forge->addField([
            'id'           => ['type' => 'INTEGER', 'auto_increment' => true],
            'created_at'   => ['type' => 'DATETIME'],
            'quote_id'     => ['type' => 'INTEGER'],
            'po_number'    => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'order_number' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'kind'         => ['type' => 'VARCHAR', 'constraint' => 20],    // created, quote, signature, order, status, process, cut, rack, delivery, line, deleted, tracking
            'uid'          => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],  // glass ID (GL-000123) when the change is on one piece
            'field'        => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'old_value'    => ['type' => 'TEXT', 'null' => true],
            'new_value'    => ['type' => 'TEXT', 'null' => true],
            'message'      => ['type' => 'TEXT', 'null' => true],
            'user_id'      => ['type' => 'INTEGER', 'null' => true],
            'user_name'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'user_role'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'log_id'       => ['type' => 'INTEGER', 'null' => true],       // system_logs row of the action
            'action'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true], // "POST /factory-point/glass/12/cut"
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['quote_id', 'id']);
        $this->forge->addKey('created_at');
        $this->forge->addKey('uid');
        $this->forge->createTable('po_events', true);
    }

    public function down()
    {
        $this->forge->dropTable('po_events', true);
        $this->forge->dropTable('po_states', true);
    }
}
