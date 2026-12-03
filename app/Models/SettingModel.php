<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    protected $table = 'settings';
    protected $primaryKey = 'setting_key';
    protected $allowedFields = ['setting_key', 'setting_value'];
    protected $useTimestamps = false;
    protected $returnType = 'array';

    public function get(string $key, ?string $default = null): ?string
    {
        $row = $this->find($key);
        return $row ? $row['setting_value'] : $default;
    }

    public function put(string $key, string $value): void
    {
        $this->db->table('settings')->replace([
            'setting_key' => $key, 'setting_value' => $value,
        ]);
    }
}
