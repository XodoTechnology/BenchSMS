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
        $battery = is_scalar($json['battery'] ?? null) ? (int) $json['battery'] : $device['battery'];
        (new DeviceModel())->update($device['id'], [
            'battery'      => $battery === null ? null : max(0, min(100, (int) $battery)),
            'signal'       => is_scalar($json['signal'] ?? null) ? substr((string) $json['signal'], 0, 50) : $device['signal'],
            'app_version'  => is_scalar($json['app_version'] ?? null) ? substr((string) $json['app_version'], 0, 32) : $device['app_version'],
            'phone_number' => substr(trim(is_scalar($json['phone_number'] ?? null) ? (string) $json['phone_number'] : ''), 0, 32) ?: $device['phone_number'],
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

        // 'delivered' is terminal -- a late 'sent' report must not downgrade it.
        if ($msg['status'] === 'delivered' && $status === 'sent') {
            return $this->respond(['status' => 'ok']);
        }

        $messages->update($msg['id'], array_filter([
            'status'       => $status,
            'error'        => $status === 'failed'
                ? substr(is_scalar($json['error'] ?? null) ? (string) $json['error'] : 'send failed', 0, 255)
                : null,
            'sent_at'      => $status !== 'failed' ? date('Y-m-d H:i:s') : null,
            'num_segments' => is_numeric($json['segments'] ?? null) ? (int) $json['segments'] : null,
        ]));

        WebhookForwarder::fire((int) $msg['id'], 'status');
        return $this->respond(['status' => 'ok']);
    }

    // POST /api/v1/device/messages/{id}/requeue -- app "resend" button:
    // flips a finished outbound message back to queued for another attempt.
    public function requeue($id = null)
    {
        $device = $this->request->benchsmsDevice;
        $messages = new MessageModel();
        $msg = $messages->where('device_id', $device['id'])
            ->where('direction', 'out')->find((int) $id);
        if (!$msg) return $this->failNotFound('Message not found');
        if (!in_array($msg['status'], ['failed', 'sent', 'delivered'], true)) {
            return $this->respond(
                ['status' => 'error', 'message' => 'Message is not in a resendable state'], 409);
        }

        $messages->update($msg['id'], [
            'status'    => 'queued',
            'error'     => null,
            'sent_at'   => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        WebhookForwarder::fire((int) $msg['id'], 'status');
        return $this->respond(['status' => 'ok']);
    }

    // POST /api/v1/device/report-sent-sms {to, body} -- the phone fired an
    // SMS itself outside the outbox (e.g. call auto-reply); the radio send
    // already happened, so record it as sent rather than queueing a resend.
    public function reportSentSms()
    {
        $device = $this->request->benchsmsDevice;
        $json = $this->jsonBody();

        $to   = is_scalar($json['to'] ?? null) ? trim((string) $json['to']) : '';
        $body = is_scalar($json['body'] ?? null) ? mb_substr((string) $json['body'], 0, 1600) : '';
        if ($to === '' || mb_strlen($to) > 64) {
            return $this->failValidationErrors(['to' => 'required, max 64 chars']);
        }
        if ($body === '') {
            return $this->failValidationErrors(['body' => 'required']);
        }

        $messages = new MessageModel();
        $id = $messages->insert([
            'device_id'   => $device['id'],
            'sid'         => MessageModel::newSid(),
            'direction'   => 'out',
            'type'        => 'sms',
            'to_addr'     => $to,
            'from_addr'   => $device['phone_number'],
            'body'        => $body,
            'status'      => 'sent',
            'sent_at'     => date('Y-m-d H:i:s'),
            'num_segments' => 1,
        ]);
        return $this->respondCreated(['id' => $id, 'status' => 'sent']);
    }

    // POST /api/v1/device/call {number, sms_replied?} -- the phone reports an
    // incoming call attempt (answer+hangup and any auto-reply SMS already
    // happened on the device). Stored as a 'call' message row and pushed to
    // 'call' webhooks (e.g. TechBench missed-call alerts).
    public function call()
    {
        $device = $this->request->benchsmsDevice;
        $json = $this->jsonBody();

        if (!\App\Libraries\RateLimit::hits('device:' . $device['id'], 60, 60)) {
            return $this->respond(['status' => 'error', 'message' => 'Rate limit exceeded'], 429);
        }

        $from = is_scalar($json['number'] ?? null) ? trim((string) $json['number']) : '';
        if ($from === '' || mb_strlen($from) > 64) {
            return $this->failValidationErrors(['number' => 'required, max 64 chars']);
        }
        $replied = !empty($json['sms_replied']);

        $messages = new MessageModel();
        $id = $messages->insert([
            'device_id'   => $device['id'],
            'sid'         => MessageModel::newSid(),
            'direction'   => 'in',
            'type'        => 'call',
            'to_addr'     => $device['phone_number'],
            'from_addr'   => $from,
            'body'        => $replied
                ? 'Incoming call -- auto-reply SMS sent'
                : 'Incoming call',
            'status'      => 'received',
            'received_at' => date('Y-m-d H:i:s'),
        ]);

        WebhookForwarder::fire((int) $id, 'call');
        return $this->respondCreated(['id' => (int) $id]);
    }

    // POST /api/v1/device/inbound
    // {from, body?, type?: sms|mms, subject?, received_at?, attachments?: [{mime, filename, data}]}
    public function inbound()
    {
        $device = $this->request->benchsmsDevice;
        $json = $this->jsonBody();

        // Spam to the gateway phone becomes inbound posts -- cap the rate.
        // The app's retry queue absorbs 429s, so legit texts aren't lost.
        if (!\App\Libraries\RateLimit::hits('device:' . $device['id'], 60, 60)) {
            return $this->respond(['status' => 'error', 'message' => 'Rate limit exceeded'], 429);
        }

        $from = is_scalar($json['from'] ?? null) ? trim((string) $json['from']) : '';
        $body = is_scalar($json['body'] ?? null) ? mb_substr((string) $json['body'], 0, 16000) : '';
        $type = in_array($json['type'] ?? '', ['sms', 'mms'], true) ? $json['type'] : 'sms';
        $attachments = is_array($json['attachments'] ?? null) ? $json['attachments'] : [];
        if (mb_strlen($from) > 64 || $from === '') {
            return $this->failValidationErrors(['from' => 'required, max 64 chars']);
        }
        if ($body === '' && !$attachments) {
            return $this->failValidationErrors(['body' => 'required without attachments']);
        }

        $receivedAt = $json['received_at'] ?? null;
        if (!is_string($receivedAt)
            || !preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?/', $receivedAt)) {
            $receivedAt = null;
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
            'subject'     => is_scalar($json['subject'] ?? null) ? substr((string) $json['subject'], 0, 255) : null,
            'status'      => 'received',
            'received_at' => $receivedAt ?: date('Y-m-d H:i:s'),
        ]);

        $stored = 0;
        foreach (array_slice($attachments, 0, 10) as $a) {
            if (is_array($a) && !empty($a['data']) && is_scalar($a['data'])
                && \App\Libraries\MediaStore::putBase64(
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
