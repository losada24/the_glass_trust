<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Glass categories are now Laminated and Monolithic: Partition glass becomes Monolithic (Shower is no longer offered). */
class PartitionToMonolithic extends Migration
{
    public function up()
    {
        $this->db->table('glass')->where('category', 'Partition')->update(['category' => 'Monolithic']);
    }

    public function down()
    {
        $this->db->table('glass')->where('category', 'Monolithic')->update(['category' => 'Partition']);
    }
}
