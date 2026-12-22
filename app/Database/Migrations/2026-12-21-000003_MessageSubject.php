<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class MessageSubject extends Migration
{
    public function up()
    {
        $this->forge->addColumn('messages', [
            'subject' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'body'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('messages', 'subject');
    }
}
