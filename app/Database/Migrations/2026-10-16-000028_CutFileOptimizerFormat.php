<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** The cutting file now uses the optimizer's own format by default: 25 x 36 x 1 x GL-000001. */
class CutFileOptimizerFormat extends Migration
{
    public function up()
    {
        $this->db->table('app_settings')->where('key', 'cut_file_separator')->delete();
        $this->db->table('app_settings')->insert(['key' => 'cut_file_separator', 'value' => 'xspaced', 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public function down()
    {
        $this->db->table('app_settings')->where('key', 'cut_file_separator')->update(['value' => 'comma']);
    }
}
