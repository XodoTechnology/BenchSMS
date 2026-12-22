<?php

namespace App\Libraries;

use App\Models\DeviceModel;
use App\Models\MessageAttachmentModel;
use App\Models\MessageModel;
use App\Models\SettingModel;
use App\Models\WebhookDeliveryModel;
use App\Models\WebhookModel;

/**
 * Queues + delivers webhook POSTs for message events.
 *
 * Payload is Twilio-style form fields so receivers built for Twilio
 * (e.g. TechBench's /api/webhooks/sms/{token}) work untouched:
 *   From, To, Body, MessageSid, NumMedia, MediaUrl0..N
 */
class WebhookForwarder
{
    const MAX_ATTEMPTS = 8;

    /**
     * Queue deliveries for an event. Rows are flushed by the
     * benchsms:deliver cron -- never inline here, because a slow webhook
     * endpoint would stall the device API request that triggered this.
     */
    public static function fire(int $messageId, string $event): void
    {
        $webhooks = (new WebhookModel())->forEvent($event);
        if (!$webhooks) return;

        $deliveries = new WebhookDeliveryModel();
        $payload = http_build_query(self::payload($messageId, $event));
        $now = date('Y-m-d H:i:s');

        foreach ($webhooks as $wh) {
            $deliveries->insert([
                'webhook_id'      => $wh['id'],
                'message_id'      => $messageId,
                'event'           => $event,
                'payload'         => $payload,
                'next_attempt_at' => $now,
                'created_at'      => $now,
            ]);
        }
    }

    /** Twilio-shaped field map for a message row. */
    public static function payload(int $messageId, string $event): array
    {
        $msg = (new MessageModel())->find($messageId);
        if (!$msg) return [];

        // Twilio 'From' is the actual sender. Outbound rows only know what
        // the client claimed -- the SIM's number is the truth.
        $from = $msg['from_addr'] ?? '';
        if (($msg['direction'] ?? '') === 'out' && !empty($msg['device_id'])) {
            $device = (new DeviceModel())->find((int) $msg['device_id']);
            if (!empty($device['phone_number'])) $from = $device['phone_number'];
        }

        $fields = [
            'MessageSid'    => $msg['sid'],
            'From'          => $from,
            'To'            => $msg['to_addr'] ?? '',
            'Body'          => $msg['body'] ?? '',
            'MessageStatus' => $msg['status'],
            'Event'         => $event,
        ];
        if (!empty($msg['subject'])) $fields['Subject'] = $msg['subject'];

        $attachments = (new MessageAttachmentModel())->forMessage($messageId);
        $fields['NumMedia'] = count($attachments);
        foreach (array_values($attachments) as $i => $a) {
            $fields['MediaUrl' . $i]       = self::mediaUrl($a);
            $fields['MediaContentType' . $i] = $a['mime'];
        }
        return $fields;
    }

    /** Public, token-signed media URL for webhook consumers. */
    public static function mediaUrl(array $attachment): string
    {
        return rtrim(base_url(), '/') . '/media/' . $attachment['id'] . '/' . self::mediaToken($attachment);
    }

    public static function mediaToken(array $attachment): string
    {
        return substr(hash_hmac('sha256', $attachment['id'] . '|' . $attachment['path'], self::mediaSalt()), 0, 24);
    }

    protected static function mediaSalt(): string
    {
        $settings = new SettingModel();
        $salt = $settings->get('media_salt');
        if (!$salt) {
            $salt = bin2hex(random_bytes(32));
            $settings->put('media_salt', $salt);
        }
        return $salt;
    }

    /** Attempt one delivery row; reschedule on failure. */
    public static function deliver(int $deliveryId): bool
    {
        $deliveries = new WebhookDeliveryModel();
        $d = $deliveries->find($deliveryId);
        if (!$d || $d['delivered_at'] || !empty($d['dead_at'])) return true;

        $webhook = (new WebhookModel())->find($d['webhook_id']);
        if (!$webhook || !$webhook['enabled']) {
            $deliveries->update($deliveryId, ['delivered_at' => date('Y-m-d H:i:s')]);
            return true;
        }

        [$code, $error] = self::postForm(
            $webhook['url'], $d['payload'],
            $webhook['secret'] ?? null
        );
        $ok = $code >= 200 && $code < 300;
        $attempts = (int) $d['attempts'] + 1;

        $update = [
            'attempts'   => $attempts,
            'last_code'  => $code,
            'last_error' => $ok ? null : ($error ?: "HTTP {$code}"),
        ];
        if ($ok) {
            $update['delivered_at'] = date('Y-m-d H:i:s');
        } elseif ($attempts >= self::MAX_ATTEMPTS) {
            // Dead-letter: stop retrying but keep the row for the audit log.
            $update['dead_at'] = date('Y-m-d H:i:s');
        } else {
            // backoff: 2^n minutes, capped at 4h
            $mins = min(pow(2, $attempts), 240);
            $update['next_attempt_at'] = date('Y-m-d H:i:s', time() + $mins * 60);
        }
        $deliveries->update($deliveryId, $update);
        return $ok;
    }

    /** Flush all due retries (spark benchsms:deliver). */
    public static function flushDue(): int
    {
        $sent = 0;
        foreach ((new WebhookDeliveryModel())->due() as $d) {
            if (self::deliver((int) $d['id'])) $sent++;
        }
        return $sent;
    }

    protected static function postForm(string $url, string $body, ?string $secret = null): array
    {
        $headers = ['Content-Type: application/x-www-form-urlencoded'];
        if ($secret) {
            // Receiver verifies: HMAC-SHA256 of the raw body, hex
            $headers[] = 'X-BenchSMS-Signature: sha256=' . hash_hmac('sha256', $body, $secret);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 10,
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return [$code ?: 0, $err];
    }
}
