<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class WebhookSecret extends Migration
{
    public function up()
    {
        $this->forge->addColumn('webhooks', [
            'secret' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true, 'after' => 'enabled'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('webhooks', 'secret');
    }
}
