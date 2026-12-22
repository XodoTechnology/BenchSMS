<?php

namespace App\Models;

use CodeIgniter\Model;

class WebhookDeliveryModel extends Model
{
    protected $table = 'webhook_deliveries';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'webhook_id', 'message_id', 'event', 'payload', 'attempts',
        'last_code', 'last_error', 'next_attempt_at', 'delivered_at',
        'dead_at', 'created_at',
    ];
    protected $useTimestamps = false;
    protected $dateFormat = 'datetime';

    public function due(int $limit = 50): array
    {
        return $this->where('delivered_at', null)
            ->where('dead_at', null)
            ->where('next_attempt_at <=', date('Y-m-d H:i:s'))
            ->where('attempts <', 8)
            ->orderBy('id', 'ASC')->limit($limit)->findAll();
    }
}
