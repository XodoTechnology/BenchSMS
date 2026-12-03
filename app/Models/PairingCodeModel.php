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
        $code = (string) random_int(100000, 999999);
        $this->insert([
            'code'       => $code,
            'expires_at' => date('Y-m-d H:i:s', time() + $ttlMinutes * 60),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return $code;
    }

    public function consume(string $code): bool
    {
        $row = $this->where('code', $code)->where('used', 0)
            ->where('expires_at >=', date('Y-m-d H:i:s'))->first();
        if (!$row) return false;
        $this->update($row['id'], ['used' => 1]);
        return true;
    }
}
