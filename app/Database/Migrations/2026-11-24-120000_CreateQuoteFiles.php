<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Files attached to a quote when it is passed to order (drawings, customer PO, photos...). They show on the quote
 * and on the order. quotes.via_api marks the quotes that came in through the API (those take no attachments).
 * Running it again changes nothing.
 */
class CreateQuoteFiles extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('quote_files')) {
            $this->forge->addField([
                'id'          => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
                'quote_id'    => ['type' => 'INTEGER', 'unsigned' => true],
                'name'        => ['type' => 'VARCHAR', 'constraint' => 200],   // original file name
                'stored_name' => ['type' => 'VARCHAR', 'constraint' => 80],    // under writable/uploads/quote-files/
                'mime'        => ['type' => 'VARCHAR', 'constraint' => 120],
                'size'        => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 0],
                'uploaded_by' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('quote_id');
            $this->forge->createTable('quote_files');
        }

        if (! $this->db->fieldExists('via_api', 'quotes')) {
            $this->forge->addColumn('quotes', [
                'via_api' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            ]);
            // Quotes the API already created: sent to production the same moment they were created, without a signature.
            $this->db->query("UPDATE quotes SET via_api = 1 WHERE prod_requested_at IS NOT NULL AND sign_status <> 'signed' AND ABS(TIMESTAMPDIFF(SECOND, created_at, prod_requested_at)) <= 5");
        }
    }

    public function down()
    {
        $this->forge->dropTable('quote_files', true);
        if ($this->db->fieldExists('via_api', 'quotes')) {
            $this->forge->dropColumn('quotes', 'via_api');
        }
    }
}
