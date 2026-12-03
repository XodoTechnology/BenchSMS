<?php

namespace App\Models;

use CodeIgniter\Model;

class WebhookModel extends Model
{
    protected $table = 'webhooks';
    protected $primaryKey = 'id';
    protected $allowedFields = ['name', 'url', 'event', 'enabled', 'secret', 'created_at'];
    protected $useTimestamps = false;
    protected $dateFormat = 'datetime';

    public function forEvent(string $event): array
    {
        return $this->where('enabled', 1)
            ->groupStart()->where('event', $event)->orWhere('event', 'all')->groupEnd()
            ->findAll();
    }
}
