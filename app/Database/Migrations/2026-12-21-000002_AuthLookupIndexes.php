<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AuthLookupIndexes extends Migration
{
    public function up()
    {
        // Token/key lookups run on every API request -- they must not scan.
        $this->forge->addUniqueKey('token_hash', 'devices_token_hash_unique');
        $this->forge->processIndexes('devices');

        $this->forge->addUniqueKey('key_hash', 'api_keys_key_hash_unique');
        $this->forge->processIndexes('api_keys');

        $this->forge->addKey('code', false, false, 'pairing_codes_code_index');
        $this->forge->processIndexes('pairing_codes');
    }

    public function down()
    {
        $this->forge->dropKey('devices', 'devices_token_hash_unique');
        $this->forge->dropKey('api_keys', 'api_keys_key_hash_unique');
        $this->forge->dropKey('pairing_codes', 'pairing_codes_code_index');
    }
}
