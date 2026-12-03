<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class SmokeTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testHealthz(): void
    {
        $result = $this->call('get', 'healthz');
        $result->assertStatus(200);
        $result->assertJSON(['status' => 'ok']);
    }

    public function testClientApiRequiresKey(): void
    {
        $result = $this->call('post', 'api/v1/messages', ['json' => ['to' => '+1', 'body' => 'x']]);
        $result->assertStatus(401);
    }

    public function testDeviceApiRequiresToken(): void
    {
        $result = $this->call('get', 'api/v1/device/outbox');
        $result->assertStatus(401);
    }

    public function testAdminRedirectsToLogin(): void
    {
        $result = $this->call('get', '/');
        $result->assertRedirectTo('/login');
    }
}
