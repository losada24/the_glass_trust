<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Production requests now stay under the bell until the quote is an order: bring back the ones already opened. */
class ReopenProductionRequests extends Migration
{
    public function up()
    {
        $this->db->query("UPDATE notifications SET read_at = NULL
            WHERE type = 'production_request' AND read_at IS NOT NULL
              AND quote_id IN (SELECT id FROM quotes WHERE prod_requested_at IS NOT NULL)
              AND quote_id NOT IN (SELECT quote_id FROM orders)");
    }

    public function down()
    {
    }
}
