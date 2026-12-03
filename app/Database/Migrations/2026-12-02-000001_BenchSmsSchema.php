<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class BenchSmsSchema extends Migration
{
    public function up()
    {
        // Phones paired to this gateway
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 100],
            'phone_number' => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'token_hash'   => ['type' => 'VARCHAR', 'constraint' => 64],
            'token_hint'   => ['type' => 'VARCHAR', 'constraint' => 16],
            'battery'      => ['type' => 'INT', 'null' => true],
            'signal'       => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'app_version'  => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'enabled'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'last_seen_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME'],
            'updated_at'   => ['type' => 'DATETIME'],
        ])->addKey('id', true)->createTable('devices', true);

        // API keys for client apps (TechBench etc.)
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 100],
            'key_hash'     => ['type' => 'VARCHAR', 'constraint' => 64],
            'key_hint'     => ['type' => 'VARCHAR', 'constraint' => 16],
            'last_used_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME'],
        ])->addKey('id', true)->createTable('api_keys', true);

        // Short-lived codes shown in the admin UI, exchanged for a device token
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 16],
            'expires_at' => ['type' => 'DATETIME'],
            'used'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'DATETIME'],
        ])->addKey('id', true)->createTable('pairing_codes', true);

        // Message log + outbound queue. sid mirrors Twilio's SMxxxx shape.
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'device_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'sid'           => ['type' => 'VARCHAR', 'constraint' => 40],
            'direction'     => ['type' => 'VARCHAR', 'constraint' => 4],   // in | out
            'type'          => ['type' => 'VARCHAR', 'constraint' => 8, 'default' => 'sms'], // sms | mms
            'to_addr'       => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'from_addr'     => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'body'          => ['type' => 'TEXT', 'null' => true],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 16],  // queued|sending|sent|delivered|failed|received
            'error'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'media_count'   => ['type' => 'SMALLINT', 'default' => 0],
            'num_segments'  => ['type' => 'SMALLINT', 'null' => true],
            'received_at'   => ['type' => 'DATETIME', 'null' => true],
            'sent_at'       => ['type' => 'DATETIME', 'null' => true],
            'created_at'    => ['type' => 'DATETIME'],
            'updated_at'    => ['type' => 'DATETIME'],
        ])->addKey('id', true)->addKey('sid')->addKey('status')->addKey('direction')
            ->createTable('messages', true);

        // MMS media -- files on disk under writable/uploads/mms/{message_id}/
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'message_id' => ['type' => 'INT', 'unsigned' => true],
            'mime'       => ['type' => 'VARCHAR', 'constraint' => 100],
            'filename'   => ['type' => 'VARCHAR', 'constraint' => 255],
            'size'       => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'path'       => ['type' => 'VARCHAR', 'constraint' => 500],
            'created_at' => ['type' => 'DATETIME'],
        ])->addKey('id', true)->addKey('message_id')->createTable('message_attachments', true);

        // Inbound/status forwarding targets (e.g. TechBench /api/webhooks/sms/{token})
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 100],
            'url'        => ['type' => 'VARCHAR', 'constraint' => 500],
            'event'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'inbound'], // inbound|status|all
            'enabled'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME'],
        ])->addKey('id', true)->createTable('webhooks', true);

        // Delivery attempts with retry
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'webhook_id'      => ['type' => 'INT', 'unsigned' => true],
            'message_id'      => ['type' => 'INT', 'unsigned' => true],
            'event'           => ['type' => 'VARCHAR', 'constraint' => 20],
            'payload'         => ['type' => 'TEXT'],
            'attempts'        => ['type' => 'SMALLINT', 'default' => 0],
            'last_code'       => ['type' => 'INT', 'null' => true],
            'last_error'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'next_attempt_at' => ['type' => 'DATETIME'],
            'delivered_at'    => ['type' => 'DATETIME', 'null' => true],
            'created_at'      => ['type' => 'DATETIME'],
        ])->addKey('id', true)->addKey(['delivered_at', 'next_attempt_at'])
            ->createTable('webhook_deliveries', true);

        // KV settings (admin password hash, media salt)
        $this->forge->addField([
            'setting_key'   => ['type' => 'VARCHAR', 'constraint' => 64],
            'setting_value' => ['type' => 'TEXT', 'null' => true],
        ])->addKey('setting_key', true)->createTable('settings', true);
    }

    public function down()
    {
        foreach (['webhook_deliveries', 'webhooks', 'message_attachments', 'messages',
                     'pairing_codes', 'api_keys', 'devices', 'settings'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
