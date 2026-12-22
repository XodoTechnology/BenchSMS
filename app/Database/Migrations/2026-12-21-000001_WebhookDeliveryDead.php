<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class WebhookDeliveryDead extends Migration
{
    public function up()
    {
        $this->forge->addColumn('webhook_deliveries', [
            'dead_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'delivered_at'],
        ]);

        // Rows that already exhausted their retries before dead_at existed
        // would sit "pending" forever -- mark them dead now.
        $this->db->table('webhook_deliveries')
            ->where('delivered_at', null)
            ->where('attempts >=', 8)
            ->update(['dead_at' => date('Y-m-d H:i:s')]);
    }

    public function down()
    {
        $this->forge->dropColumn('webhook_deliveries', 'dead_at');
    }
}
