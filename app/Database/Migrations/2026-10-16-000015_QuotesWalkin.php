<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Walk-in quotes: the customer can be typed in instead of picked from Clients,
 * so quotes.client_id becomes optional and the walk-in details live on the quote.
 */
class QuotesWalkin extends Migration
{
    public function up()
    {
        if ($this->db->DBDriver === 'SQLite3') {
            // SQLite cannot change a column's NOT NULL: rebuild the table (keeping every row).
            $this->db->simpleQuery('PRAGMA foreign_keys = OFF');
            $this->db->query('CREATE TABLE quotes_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                po_number VARCHAR(40) NOT NULL,
                client_id INTEGER NULL,
                walkin_name VARCHAR(120) NULL,
                walkin_company VARCHAR(120) NULL,
                walkin_phone VARCHAR(40) NULL,
                walkin_email VARCHAR(190) NULL,
                walkin_address VARCHAR(255) NULL,
                status VARCHAR(20) NOT NULL DEFAULT \'draft\',
                quote_date DATE NOT NULL,
                valid_until DATE NULL,
                project_name VARCHAR(150) NULL,
                job_address VARCHAR(255) NULL,
                terms TEXT NULL,
                notes TEXT NULL,
                subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
                discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
                discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
                tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                total DECIMAL(12,2) NOT NULL DEFAULT 0,
                created_by INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE RESTRICT ON UPDATE RESTRICT
            )');
            $cols = 'id, po_number, client_id, status, quote_date, valid_until, project_name, job_address, terms, notes, subtotal, discount_percent, discount_amount, tax_percent, tax_amount, total, created_by, created_at, updated_at';
            $this->db->query("INSERT INTO quotes_new ({$cols}) SELECT {$cols} FROM quotes");
            $this->db->query('DROP TABLE quotes');
            $this->db->query('ALTER TABLE quotes_new RENAME TO quotes');
            $this->db->query('CREATE UNIQUE INDEX quotes_po_unique ON quotes (po_number)');
            $this->db->simpleQuery('PRAGMA foreign_keys = ON');

            return;
        }

        $this->forge->modifyColumn('quotes', ['client_id' => ['type' => 'INTEGER', 'unsigned' => true, 'null' => true]]);
        $this->forge->addColumn('quotes', [
            'walkin_name'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'walkin_company' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'walkin_phone'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'walkin_email'   => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'walkin_address' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);
    }

    public function down()
    {
        // Walk-in quotes cannot be represented without the new columns; keep the table as is.
    }
}
