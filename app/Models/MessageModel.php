<?php

namespace App\Models;

use CodeIgniter\Model;

class MessageModel extends Model
{
    protected $table = 'messages';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'device_id', 'sid', 'direction', 'type', 'to_addr', 'from_addr',
        'body', 'status', 'error', 'media_count', 'num_segments',
        'received_at', 'sent_at',
    ];
    protected $useTimestamps = true;
    protected $dateFormat = 'datetime';

    public static function newSid(): string
    {
        return 'SM' . bin2hex(random_bytes(16));
    }

    public function findBySid(string $sid): ?array
    {
        return $this->where('sid', $sid)->first();
    }

    /**
     * Claim queued messages for a device -- flips queued→sending atomically.
     * Messages stuck in 'sending' for 5+ min (phone died mid-send) are
     * re-claimed so they get another shot.
     */
    public function claimOutbox(int $deviceId, int $limit = 10): array
    {
        $staleBefore = date('Y-m-d H:i:s', time() - 300);
        $db = $this->db;
        $db->transStart();

        // Expire anything queued longer than 24h -- a phone offline that long
        // shouldn't deliver a stale "your repair is ready" tomorrow.
        $db->table('messages')
            ->where('status', 'queued')->where('direction', 'out')
            ->where('created_at <', date('Y-m-d H:i:s', time() - 86400))
            ->update(['status' => 'failed', 'error' => 'expired: phone offline >24h',
                      'updated_at' => date('Y-m-d H:i:s')]);

        $rows = $db->table('messages')
            ->where('direction', 'out')
            ->groupStart()
                ->where('status', 'queued')
                ->orGroupStart()
                    ->where('status', 'sending')
                    ->where('updated_at <', $staleBefore)
                ->groupEnd()
            ->groupEnd()
            ->groupStart()->where('device_id', null)->orWhere('device_id', $deviceId)->groupEnd()
            ->orderBy('id', 'ASC')->limit($limit)->get()->getResultArray();
        foreach ($rows as $r) {
            $db->table('messages')->where('id', $r['id'])
                ->whereIn('status', ['queued', 'sending'])
                ->update(['device_id' => $deviceId, 'status' => 'sending', 'updated_at' => date('Y-m-d H:i:s')]);
        }
        $db->transComplete();
        return $rows;
    }

    public function recent(int $limit = 100, ?string $direction = null): array
    {
        $b = $this->orderBy('id', 'DESC')->limit($limit);
        if ($direction) $b->where('direction', $direction);
        return $b->findAll();
    }
}
