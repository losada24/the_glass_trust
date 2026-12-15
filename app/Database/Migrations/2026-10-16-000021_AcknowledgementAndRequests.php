<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * "Pass to order", part 2:
 *  - ack_*: the order acknowledgement PDF emailed to the customer.
 *  - prod_requested_*: a dealer signed and asked to send the quote to production.
 *  - notifications: in-app alerts for admins and users (bell in the top bar).
 */
class AcknowledgementAndRequests extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
            'ack_sent_at'       => ['type' => 'DATETIME', 'null' => true],
            'ack_sent_to'       => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'prod_requested_at' => ['type' => 'DATETIME', 'null' => true],
            'prod_requested_by' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
        ]);

        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INTEGER', 'unsigned' => true],   // recipient
            'type'       => ['type' => 'VARCHAR', 'constraint' => 30],
            'title'      => ['type' => 'VARCHAR', 'constraint' => 190],
            'body'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'url'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'quote_id'   => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'read_at'    => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'read_at']);
        $this->forge->createTable('notifications');
    }

    public function down()
    {
        $this->forge->dropTable('notifications');
        foreach (['ack_sent_at', 'ack_sent_to', 'prod_requested_at', 'prod_requested_by'] as $c) {
            $this->forge->dropColumn('quotes', $c);
        }
    }
}
