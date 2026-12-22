<?php

namespace Tests\Feature;

use App\Libraries\WebhookForwarder;
use App\Models\MessageModel;
use App\Models\PairingCodeModel;
use App\Models\WebhookDeliveryModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Covers the concurrency- and abuse-sensitive paths changed in the
 * hardening pass: atomic outbox claims, single-use pairing codes,
 * webhook dead-lettering, and the outbound rate limit.
 */
final class GatewayFlowTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $DBGroup = 'tests';
    // null = migrate every discovered namespace (incl. App), not just
    // the CIUnitTestCase default of 'Tests\Support'.
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();
        // RateLimit counters live in the file cache and survive runs.
        service('cache')->clean();
    }

    private function insertMessage(array $overrides = []): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('messages')->insert($overrides + [
            'sid'         => 'SM' . bin2hex(random_bytes(10)),
            'direction'   => 'out',
            'type'        => 'sms',
            'to_addr'     => '+1000',
            'status'      => 'queued',
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);
        return (int) $this->db->insertID();
    }

    public function testClaimOutboxClaimsOnceAndOnlyStaleIsStealable(): void
    {
        $this->insertMessage();
        $this->insertMessage();
        $model = new MessageModel();

        $first = $model->claimOutbox(1, 10);
        $this->assertCount(2, $first);
        $this->assertSame('sending', $first[0]['status']);

        // Fresh claims are invisible to everyone, including the owner.
        $this->assertCount(0, $model->claimOutbox(1, 10));
        $this->assertCount(0, $model->claimOutbox(2, 10));

        // Age past the 5-minute stale window: any device may take over.
        $this->db->table('messages')
            ->where('status', 'sending')
            ->update(['updated_at' => date('Y-m-d H:i:s', time() - 400)]);

        $taken = $model->claimOutbox(2, 10);
        $this->assertCount(2, $taken);
        $this->assertSame(2, (int) $taken[0]['device_id']);
    }

    public function testPairingCodeIsSingleUse(): void
    {
        $codes = new PairingCodeModel();
        $code = $codes->generate();

        $this->assertTrue($codes->consume($code));
        $this->assertFalse($codes->consume($code), 'consumed code must not be reusable');
        $this->assertFalse($codes->consume('000000'));
    }

    public function testWebhookDeliveryDeadLettersAtMaxAttempts(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('webhooks')->insert([
            'name' => 't', 'url' => 'http://127.0.0.1:9/unreachable',
            'event' => 'status', 'enabled' => 1, 'created_at' => $now,
        ]);
        $wid = (int) $this->db->insertID();
        $this->db->table('webhook_deliveries')->insert([
            'webhook_id' => $wid, 'message_id' => 1, 'event' => 'status',
            'payload' => 'a=b', 'attempts' => WebhookForwarder::MAX_ATTEMPTS - 1,
            'next_attempt_at' => $now, 'created_at' => $now,
        ]);
        $did = (int) $this->db->insertID();

        // Port 9 refuses instantly -> this attempt fails and hits the cap.
        $this->assertFalse(WebhookForwarder::deliver($did));

        $row = $this->db->table('webhook_deliveries')->where('id', $did)
            ->get()->getRowArray();
        $this->assertSame(WebhookForwarder::MAX_ATTEMPTS, (int) $row['attempts']);
        $this->assertNotNull($row['dead_at']);
        $this->assertNull($row['delivered_at']);
        $this->assertSame([], (new WebhookDeliveryModel())->due());
    }

    public function testMessagesEndpointIsRateLimitedPerKey(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('api_keys')->insert([
            'name' => 'k', 'key_hash' => hash('sha256', 'test-key'),
            'key_hint' => 'test-key', 'created_at' => $now,
        ]);

        $call = fn () => $this->withHeaders(['Authorization' => 'Bearer test-key'])
            ->withBodyFormat('json')
            ->call('post', 'api/v1/messages', ['to' => '+1000', 'body' => 'x']);

        for ($i = 0; $i < 30; $i++) {
            $call()->assertStatus(201);
        }
        $call()->assertStatus(429);
    }
}
