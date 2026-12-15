<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** sheets_html could hold only 64 KB (TEXT): a box with many sheets was saved cut off. MEDIUMTEXT holds 16 MB. */
class SheetsHtmlMediumtext extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('production_boxes', ['sheets_html' => ['name' => 'sheets_html', 'type' => 'MEDIUMTEXT', 'null' => true]]);
    }

    public function down()
    {
        $this->forge->modifyColumn('production_boxes', ['sheets_html' => ['name' => 'sheets_html', 'type' => 'TEXT', 'null' => true]]);
    }
}
