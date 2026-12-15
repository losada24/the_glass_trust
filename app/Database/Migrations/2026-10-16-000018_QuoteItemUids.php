<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Every glass line on a quote gets a permanent, globally unique ID (GL-000001, GL-000002…).
 * The counter only ever goes up, so an ID is never reused — not even after a line or a quote is deleted.
 */
class QuoteItemUids extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'name'  => ['type' => 'VARCHAR', 'constraint' => 40],
            'value' => ['type' => 'INTEGER', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('name', true);
        $this->forge->createTable('counters');

        $this->forge->addColumn('quote_items', [
            'uid' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
        ]);

        // Give the lines that already exist their IDs, oldest first.
        $n = 0;
        foreach ($this->db->query('SELECT id FROM quote_items ORDER BY id')->getResultArray() as $row) {
            $this->db->query('UPDATE quote_items SET uid = ? WHERE id = ?', [sprintf('GL-%06d', ++$n), $row['id']]);
        }
        $this->db->table('counters')->insert(['name' => 'quote_item', 'value' => $n]);

        $this->db->query('CREATE UNIQUE INDEX quote_items_uid_unique ON quote_items (uid)');
    }

    public function down()
    {
        $this->forge->dropKey('quote_items', 'quote_items_uid_unique', false);
        $this->forge->dropColumn('quote_items', 'uid');
        $this->forge->dropTable('counters');
    }
}
