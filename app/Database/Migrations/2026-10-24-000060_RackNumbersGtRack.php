<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Rack numbers are generated: GT-RACK- and a 7-digit consecutive (GT-RACK-0000001). The racks that exist get their
 * number in the order they were added; the last number used is kept so a number is never given twice.
 */
class RackNumbersGtRack extends Migration
{
    public function up()
    {
        $n = 0;
        foreach ($this->db->table('racks')->select('id, code')->orderBy('id')->get()->getResultArray() as $r) {
            $code = sprintf('GT-RACK-%07d', ++$n);
            $this->db->table('racks')->where('id', $r['id'])->update(['code' => $code]);
            // Deliveries already made show the rack's new number.
            $this->db->table('delivered_pieces')->where('rack_id', $r['id'])->update(['rack_code' => $code]);
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('app_settings')->where('key', 'rack_seq')->delete();
        $this->db->table('app_settings')->insert(['key' => 'rack_seq', 'value' => (string) $n, 'updated_at' => $now]);
    }

    public function down()
    {
        // The old numbers are not kept.
        $this->db->table('app_settings')->where('key', 'rack_seq')->delete();
    }
}
