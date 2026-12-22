<?php

namespace App\Models;

use CodeIgniter\Model;

class ApiKeyModel extends Model
{
    protected $table = 'api_keys';
    protected $primaryKey = 'id';
    protected $allowedFields = ['name', 'key_hash', 'key_hint', 'last_used_at', 'created_at'];
    protected $useTimestamps = false;
    protected $dateFormat = 'datetime';

    public function findByKey(string $key): ?array
    {
        $row = $this->where('key_hash', hash('sha256', $key))->first();
        // Throttled: a write on every request is wasted I/O on SQLite.
        if ($row && (!$row['last_used_at'] || strtotime($row['last_used_at']) < time() - 60)) {
            $this->update($row['id'], ['last_used_at' => date('Y-m-d H:i:s')]);
        }
        return $row;
    }
}
