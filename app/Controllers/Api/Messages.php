<?php

namespace App\Controllers\Api;

use App\Models\MessageAttachmentModel;
use App\Models\MessageModel;
use CodeIgniter\RESTful\ResourceController;

/**
 * Client-facing send/status API. Speaks both shapes at once:
 *   generic: POST {to, from?, body, media?[]}
 *   twilio:  form To/From/Body/MediaUrlN + GET .../Messages.json/{sid}
 */
class Messages extends ResourceController
{
    protected $format = 'json';

    // POST /api/v1/messages  (also POST /2010-04-01/Accounts/{x}/Messages.json)
    public function create()
    {
        $json = $this->jsonBody();

        $to   = trim($json['to']   ?? $this->request->getPost('To')   ?? $this->request->getPost('to')   ?? '');
        $body = $json['body'] ?? $this->request->getPost('Body') ?? $this->request->getPost('body') ?? '';
        $from = trim($json['from'] ?? $this->request->getPost('From') ?? $this->request->getPost('from') ?? '');

        // Media: JSON array "media"/"media_urls", or Twilio MediaUrl / MediaUrl0..N
        $media = $json['media'] ?? $json['media_urls'] ?? [];
        if (is_string($media)) $media = [$media];
        foreach (['MediaUrl', 'MediaUrl0'] as $k) {
            if ($u = $this->request->getPost($k)) $media[] = $u;
        }
        for ($i = 1; $i < 10; $i++) {
            if ($u = $this->request->getPost('MediaUrl' . $i)) $media[] = $u;
        }
        $media = array_values(array_filter(array_map('trim', $media)));

        if (!$to)  return $this->failValidation('To is required');
        if (trim((string) $body) === '' && !$media) {
            return $this->failValidation('Body or media required');
        }
        if (count($media) > 10) return $this->failValidation('Max 10 media per message');

        $type = $media ? 'mms' : 'sms';
        $messages = new MessageModel();
        $id = $messages->insert([
            'sid'         => MessageModel::newSid(),
            'direction'   => 'out',
            'type'        => $type,
            'to_addr'     => $to,
            'from_addr'   => $from ?: null,
            'body'        => (string) $body,
            'status'      => 'queued',
            'media_count' => 0,
        ]);

        // Fetch outbound media now so the phone never needs to reach the source.
        $stored = 0;
        foreach ($media as $url) {
            if (\App\Libraries\MediaStore::fetchRemote((int) $id, $url)) $stored++;
        }
        if ($stored) {
            $messages->update($id, ['media_count' => $stored, 'type' => 'mms']);
        } elseif ($media) {
            // Caller asked for MMS but nothing fetched -- still queue as SMS
            // with the URLs inline so the text isn't lost.
            $messages->update($id, [
                'body' => trim($body . "\n" . implode("\n", $media)),
            ]);
        }

        $msg = $messages->find($id);
        return $this->respondCreated($this->out($msg));
    }

    // GET /api/v1/messages
    public function index()
    {
        $messages = new MessageModel();
        $dir = $this->request->getGet('direction');
        $limit = min((int) ($this->request->getGet('limit') ?? 50), 200);
        $rows = $messages->recent($limit, in_array($dir, ['in', 'out']) ? $dir : null);
        return $this->respond(['data' => array_map([$this, 'out'], $rows)]);
    }

    // GET /api/v1/messages/{id|sid}
    public function show($ref = null)
    {
        $messages = new MessageModel();
        $msg = is_numeric($ref) ? $messages->find((int) $ref) : $messages->findBySid((string) $ref);
        if (!$msg) return $this->failNotFound('Message not found');
        return $this->respond($this->out($msg));
    }

    // GET /api/v1/status -- device health for dashboards
    public function status()
    {
        $device = (new \App\Models\DeviceModel())->orderBy('id', 'DESC')->first();
        return $this->respond([
            'device' => $device ? [
                'name'         => $device['name'],
                'phone_number' => $device['phone_number'],
                'online'       => $device['last_seen_at']
                    && strtotime($device['last_seen_at']) > time() - 120,
                'last_seen_at' => $device['last_seen_at'],
                'battery'      => $device['battery'],
                'signal'       => $device['signal'],
            ] : null,
            'queued' => (new MessageModel())->where('status', 'queued')->countAllResults(),
        ]);
    }

    /** Twilio-flavoured response -- id + sid both present for either reader. */
    protected function out(array $m): array
    {
        return [
            'id'           => (int) $m['id'],
            'sid'          => $m['sid'],
            'status'       => $m['status'],
            'direction'    => $m['direction'],
            'type'         => $m['type'],
            'to'           => $m['to_addr'],
            'from'         => $m['from_addr'],
            'body'         => $m['body'],
            'error'        => $m['error'],
            'num_media'    => (int) $m['media_count'],
            'date_created' => $m['created_at'],
            'date_sent'    => $m['sent_at'],
        ];
    }

    /** Body parsed as JSON only when it actually is -- getJSON() throws otherwise. */
    protected function jsonBody(): array
    {
        if (!str_contains($this->request->getHeaderLine('Content-Type'), 'json')) return [];
        try {
            return $this->request->getJSON(true) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    protected function failValidation(string $msg)
    {
        return $this->respond(['status' => 'error', 'message' => $msg], 400);
    }
}
