<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** The company is Glass Trust (new logo): renames the app and the email sender name if they still say Glassthrow. */
class RenameToGlassTrust extends Migration
{
    public function up()
    {
        $this->db->table('app_settings')->whereIn('key', ['app_name', 'mail_from_name'])
            ->whereIn('value', ['Glassthrow', 'Glass Throw', 'GlassThrow'])
            ->update(['value' => 'Glass Trust', 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public function down()
    {
        $this->db->table('app_settings')->whereIn('key', ['app_name', 'mail_from_name'])->where('value', 'Glass Trust')
            ->update(['value' => 'Glassthrow', 'updated_at' => date('Y-m-d H:i:s')]);
    }
}
