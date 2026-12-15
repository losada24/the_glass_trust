<?php

namespace App\Database\Migrations;

use App\Models\SettingModel;
use CodeIgniter\Database\Migration;

/** The optimizer's minimum leftover strip starts at 0 (off), like the piece margin and the spacing. */
class OptimizerZeroDefaults extends Migration
{
    public function up()
    {
        (new SettingModel())->put('optimizer_min_strip', '0');
    }

    public function down()
    {
    }
}
