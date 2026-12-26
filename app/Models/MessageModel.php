<?php

namespace App\Models;

use CodeIgniter\Model;

class MessageModel extends Model
{
    protected $table = 'messages';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'device_id', 'sid', 'direction', 'type', 'to_addr', 'from_addr',
        'body', 'subject', 'status', 'error', 'media_count', 'num_segments',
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
     * re-claimed by any device so they get another shot.
     *
     * Each row is claimed with a conditional UPDATE and affectedRows() is
     * checked, so two devices polling at once can't both receive the same
     * message: the loser's UPDATE matches 0 rows and the row is excluded.
     */
    public function claimOutbox(int $deviceId, int $limit = 10): array
    {
        $staleBefore = date('Y-m-d H:i:s', time() - 300);
        $now = date('Y-m-d H:i:s');
        $db = $this->db;
        $db->transStart();

        // Expire anything queued longer than 24h -- a phone offline that long
        // shouldn't deliver a stale "your repair is ready" tomorrow.
        $db->table('messages')
            ->where('status', 'queued')->where('direction', 'out')
            ->where('created_at <', date('Y-m-d H:i:s', time() - 86400))
            ->update(['status' => 'failed', 'error' => 'expired: phone offline >24h',
                      'updated_at' => $now]);

        $rows = $this->claimableQuery($db, $deviceId, $staleBefore)
            ->orderBy('id', 'ASC')->limit($limit)->get()->getResultArray();

        $claimed = [];
        foreach ($rows as $r) {
            $this->claimableQuery($db, $deviceId, $staleBefore)
                ->where('id', $r['id'])
                ->update(['device_id' => $deviceId, 'status' => 'sending', 'updated_at' => $now]);
            if ($db->affectedRows() > 0) {
                $r['status'] = 'sending';
                $r['device_id'] = $deviceId;
                $claimed[] = $r;
            }
        }
        $db->transComplete();
        return $claimed;
    }

    /**
     * Rows a device may claim: unassigned/own 'queued', or 'sending' stale
     * enough that the phone that took them is presumed dead.
     */
    private function claimableQuery($db, int $deviceId, string $staleBefore)
    {
        return $db->table('messages')
            ->where('direction', 'out')
            ->groupStart()
                ->groupStart()
                    ->where('status', 'queued')
                    ->groupStart()->where('device_id', null)->orWhere('device_id', $deviceId)->groupEnd()
                ->groupEnd()
                ->orGroupStart()
                    ->where('status', 'sending')
                    ->where('updated_at <', $staleBefore)
                ->groupEnd()
            ->groupEnd();
    }

    public function recent(int $limit = 100, ?string $direction = null): array
    {
        $b = $this->orderBy('id', 'DESC')->limit($limit);
        if ($direction) $b->where('direction', $direction);
        return $b->findAll();
    }

    /**
     * Admin message browser -- direction/type filters plus free-text
     * search. Each whitespace-separated term must match somewhere across
     * body, addresses or subject (AND across terms, OR across fields).
     */
    public function browse(?string $direction, ?string $type, string $q, int $limit = 300): array
    {
        $b = $this->orderBy('id', 'DESC')->limit($limit);
        if (in_array($direction, ['in', 'out'], true)) $b->where('direction', $direction);
        if (in_array($type, ['sms', 'mms', 'call'], true)) $b->where('type', $type);
        foreach (preg_split('/\s+/', trim($q)) ?: [] as $t) {
            if ($t === '') continue;
            $b->groupStart()
                ->like('body', $t)
                ->orLike('from_addr', $t)
                ->orLike('to_addr', $t)
                ->orLike('subject', $t)
                ->groupEnd();
        }
        return $b->findAll();
    }
}
