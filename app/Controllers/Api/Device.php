<?php

namespace App\Controllers\Api;

use App\Libraries\WebhookForwarder;
use App\Models\DeviceModel;
use App\Models\MessageAttachmentModel;
use App\Models\MessageModel;
use App\Models\PairingCodeModel;
use CodeIgniter\RESTful\ResourceController;

/** Endpoints the Android app talks to. Bearer = device token (from /pair). */
class Device extends ResourceController
{
    protected $format = 'json';

    // POST /api/v1/device/pair {name, phone_number, code}
    public function pair()
    {
        $json = $this->jsonBody();
        $code   = trim($json['code'] ?? '');
        $name   = trim($json['name'] ?? 'Android phone');
        $number = trim($json['phone_number'] ?? '');

        if (!$code) return $this->failValidationErrors(['code' => 'required']);

        // Brute-force guard: 6-digit codes, so cap attempts per source IP.
        $ip = $this->request->getIPAddress();
        if (!\App\Libraries\RateLimit::hits("pair:$ip", 20, 600)) {
            return $this->respond(['status' => 'error', 'message' => 'Too many attempts -- try again later'], 429);
        }

        if (!(new PairingCodeModel())->consume($code)) {
            return $this->respond(['status' => 'error', 'message' => 'Invalid or expired pairing code'], 403);
        }

        $token = 'bsmd_' . bin2hex(random_bytes(20));
        $devices = new DeviceModel();
        $id = $devices->insert([
            'name'         => $name,
            'phone_number' => $number ?: null,
            'token_hash'   => hash('sha256', $token),
            'token_hint'   => substr($token, 0, 12),
            'last_seen_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->respondCreated([
            'device_id' => (int) $id,
            'token'     => $token,
        ]);
    }

    // POST /api/v1/device/heartbeat {battery?, signal?, app_version?}
    public function heartbeat()
    {
        $device = $this->request->benchsmsDevice;
        $json = $this->jsonBody();
        (new DeviceModel())->update($device['id'], [
            'battery'      => $json['battery'] ?? $device['battery'],
            'signal'       => $json['signal'] ?? $device['signal'],
            'app_version'  => $json['app_version'] ?? $device['app_version'],
            'phone_number' => trim($json['phone_number'] ?? '') ?: $device['phone_number'],
            'last_seen_at' => date('Y-m-d H:i:s'),
        ]);
        return $this->respond(['status' => 'ok']);
    }

    // GET /api/v1/device/outbox?limit=10 -- claims queued messages
    public function outbox()
    {
        $device = $this->request->benchsmsDevice;
        $limit = min((int) ($this->request->getGet('limit') ?? 10), 50);
        $rows = (new MessageModel())->claimOutbox((int) $device['id'], $limit);
        $attachments = new MessageAttachmentModel();

        $out = [];
        foreach ($rows as $r) {
            $media = [];
            foreach ($attachments->forMessage((int) $r['id']) as $a) {
                $media[] = [
                    'id'       => (int) $a['id'],
                    'mime'     => $a['mime'],
                    'filename' => $a['filename'],
                    'url'      => rtrim(base_url(), '/') . '/api/v1/device/attachment/' . $a['id'],
                ];
            }
            $out[] = [
                'id'    => (int) $r['id'],
                'sid'   => $r['sid'],
                'type'  => $r['type'],
                'to'    => $r['to_addr'],
                'from'  => $r['from_addr'],
                'body'  => $r['body'],
                'media' => $media,
            ];
        }
        return $this->respond(['messages' => $out]);
    }

    // POST /api/v1/device/messages/{id}/result {status: sent|delivered|failed, error?, segments?}
    public function result($id = null)
    {
        $device = $this->request->benchsmsDevice;
        $json = $this->jsonBody();
        $status = $json['status'] ?? '';
        if (!in_array($status, ['sent', 'delivered', 'failed'], true)) {
            return $this->failValidationErrors(['status' => 'sent|delivered|failed']);
        }

        $messages = new MessageModel();
        $msg = $messages->where('device_id', $device['id'])->find((int) $id);
        if (!$msg) return $this->failNotFound('Message not found');

        $messages->update($msg['id'], array_filter([
            'status'       => $status,
            'error'        => $status === 'failed' ? substr((string) ($json['error'] ?? 'send failed'), 0, 255) : null,
            'sent_at'      => $status !== 'failed' ? date('Y-m-d H:i:s') : null,
            'num_segments' => $json['segments'] ?? null,
        ]));

        WebhookForwarder::fire((int) $msg['id'], 'status');
        return $this->respond(['status' => 'ok']);
    }

    // POST /api/v1/device/inbound
    // {from, body?, type?: sms|mms, subject?, received_at?, attachments?: [{mime, filename, data}]}
    public function inbound()
    {
        $device = $this->request->benchsmsDevice;
        $json = $this->jsonBody();

        $from = trim($json['from'] ?? '');
        $body = (string) ($json['body'] ?? '');
        $type = in_array($json['type'] ?? '', ['sms', 'mms'], true) ? $json['type'] : 'sms';
        $attachments = is_array($json['attachments'] ?? null) ? $json['attachments'] : [];
        if (!$from) return $this->failValidationErrors(['from' => 'required']);
        if ($body === '' && !$attachments) {
            return $this->failValidationErrors(['body' => 'required without attachments']);
        }

        $messages = new MessageModel();
        $id = $messages->insert([
            'device_id'   => $device['id'],
            'sid'         => MessageModel::newSid(),
            'direction'   => 'in',
            'type'        => $attachments ? 'mms' : $type,
            'to_addr'     => $device['phone_number'],
            'from_addr'   => $from,
            'body'        => $body,
            'status'      => 'received',
            'received_at' => $json['received_at'] ?? date('Y-m-d H:i:s'),
        ]);

        $stored = 0;
        foreach (array_slice($attachments, 0, 10) as $a) {
            if (!empty($a['data']) && \App\Libraries\MediaStore::putBase64(
                (int) $id, (string) $a['data'],
                substr((string) ($a['mime'] ?? 'application/octet-stream'), 0, 100),
                (string) ($a['filename'] ?? 'media')
            )) $stored++;
        }
        if ($stored) $messages->update($id, ['media_count' => $stored, 'type' => 'mms']);

        WebhookForwarder::fire((int) $id, 'inbound');
        return $this->respondCreated(['id' => (int) $id]);
    }

    // GET /api/v1/device/attachment/{id} -- outbound media for the phone to send
    public function attachment($id = null)
    {
        $a = (new MessageAttachmentModel())->find((int) $id);
        $full = $a ? WRITEPATH . $a['path'] : null;
        if (!$a || !is_file($full)) return $this->failNotFound();

        // Only the device that owns the message may pull its media.
        $device = $this->request->benchsmsDevice;
        $msg = (new MessageModel())->find((int) $a['message_id']);
        if (!$msg || (int) $msg['device_id'] !== (int) $device['id']) {
            return $this->failNotFound();
        }

        return \App\Libraries\MediaStore::safeHeaders(
            $this->response->setBody(file_get_contents($full)),
            $a['mime'], $a['filename']
        );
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
}
