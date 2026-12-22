<?php

namespace App\Models;

use CodeIgniter\Model;

class PairingCodeModel extends Model
{
    protected $table = 'pairing_codes';
    protected $primaryKey = 'id';
    protected $allowedFields = ['code', 'expires_at', 'used', 'created_at'];
    protected $useTimestamps = false;
    protected $dateFormat = 'datetime';

    public function generate(int $ttlMinutes = 10): string
    {
        // Codes are tiny and accumulate forever otherwise -- sweep expired ones.
        $this->db->table('pairing_codes')
            ->where('expires_at <', date('Y-m-d H:i:s'))->delete();

        $code = (string) random_int(100000, 999999);
        $this->insert([
            'code'       => $code,
            'expires_at' => date('Y-m-d H:i:s', time() + $ttlMinutes * 60),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return $code;
    }

    /**
     * Atomically mark a live code used. Two simultaneous pair calls can't
     * both win: the second UPDATE matches 0 rows.
     */
    public function consume(string $code): bool
    {
        $this->db->table('pairing_codes')
            ->where('code', $code)->where('used', 0)
            ->where('expires_at >=', date('Y-m-d H:i:s'))
            ->update(['used' => 1]);
        return $this->db->affectedRows() > 0;
    }
}
