<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateClients extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'               => ['type' => 'INTEGER', 'unsigned' => true, 'auto_increment' => true],
            'client_type'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'company'],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 120],
            'company'          => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
            'email'            => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'phone'            => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'mobile'           => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'address'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'city'             => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'state'            => ['type' => 'VARCHAR', 'constraint' => 2, 'null' => true],
            'zip'              => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => true],
            'tax_id'           => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'tax_exempt'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'payment_terms'    => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Due on receipt'],
            'discount_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'notes'            => ['type' => 'TEXT', 'null' => true],
            'is_active'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('clients');

        // Same contact + company can only be registered once.
        $this->db->query('CREATE UNIQUE INDEX clients_name_company_unique ON clients (name, company)');
    }

    public function down()
    {
        $this->forge->dropTable('clients');
    }
}
