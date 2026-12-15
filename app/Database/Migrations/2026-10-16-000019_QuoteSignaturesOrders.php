<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * "Pass to order": signature data on the quote and the orders table.
 *
 * sign_status: none | pending (link emailed to the customer) | signed
 */
class QuoteSignaturesOrders extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
            'sign_status'     => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'none'],
            'sign_token_hash' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'sign_sent_to'    => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'sign_sent_at'    => ['type' => 'DATETIME', 'null' => true],
            'sign_expires_at' => ['type' => 'DATETIME', 'null' => true],
            'signed_at'       => ['type' => 'DATETIME', 'null' => true],
            'signer_name'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'signed_via'      => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true],
            'signature_file'  => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'signer_ip'       => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
        ]);
        $this->db->query('CREATE UNIQUE INDEX quotes_sign_token_unique ON quotes (sign_token_hash)');

        $this->forge->addField([
            'id'              => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'order_number'    => ['type' => 'VARCHAR', 'constraint' => 20],
            'quote_id'        => ['type' => 'INTEGER', 'unsigned' => true],
            'signed'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'unsigned_by'     => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true], // user who passed it without a signature
            'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'new'],
            'created_by'      => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('quote_id', 'quotes', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('orders');

        // One order per quote, and order numbers are unique.
        $this->db->query('CREATE UNIQUE INDEX orders_quote_unique ON orders (quote_id)');
        $this->db->query('CREATE UNIQUE INDEX orders_number_unique ON orders (order_number)');
    }

    public function down()
    {
        $this->forge->dropTable('orders');
    }
}
