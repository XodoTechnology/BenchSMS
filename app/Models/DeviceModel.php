<?php

namespace App\Models;

use CodeIgniter\Model;

class DeviceModel extends Model
{
    protected $table = 'devices';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'name', 'phone_number', 'token_hash', 'token_hint',
        'battery', 'signal', 'app_version', 'enabled', 'last_seen_at',
    ];
    protected $useTimestamps = true;
    protected $dateFormat = 'datetime';

    public function findByToken(string $token): ?array
    {
        return $this->where('token_hash', hash('sha256', $token))
            ->where('enabled', 1)->first();
    }
}
