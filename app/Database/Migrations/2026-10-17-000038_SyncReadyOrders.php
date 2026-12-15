<?php

namespace App\Database\Migrations;

use App\Models\OrderModel;
use CodeIgniter\Database\Migration;

/** Orders already fully cut become "Ready for delivery" (from now on this happens on each Mark as cut). */
class SyncReadyOrders extends Migration
{
    public function up()
    {
        $orders = new OrderModel();
        foreach ($orders->whereIn('status', ['new', 'in_production'])->findAll() as $o) {
            $orders->syncReady((int) $o['quote_id']);
        }
    }

    public function down()
    {
    }
}
