<?php

namespace App\Models;

use CodeIgniter\Model;

class MessageAttachmentModel extends Model
{
    protected $table = 'message_attachments';
    protected $primaryKey = 'id';
    protected $allowedFields = ['message_id', 'mime', 'filename', 'size', 'path', 'created_at'];
    protected $useTimestamps = false;
    protected $dateFormat = 'datetime';

    public function forMessage(int $messageId): array
    {
        return $this->where('message_id', $messageId)->findAll();
    }
}
