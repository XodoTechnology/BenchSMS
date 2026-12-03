<?php

namespace App\Controllers\Admin;

use App\Models\ApiKeyModel;
use App\Models\DeviceModel;
use App\Models\PairingCodeModel;
use App\Models\SettingModel;
use App\Models\WebhookDeliveryModel;
use App\Models\WebhookModel;
use CodeIgniter\Controller;

class Settings extends Controller
{
    public function index()
    {
        return view('admin/settings', [
            'devices'    => (new DeviceModel())->orderBy('id', 'ASC')->findAll(),
            'keys'       => (new ApiKeyModel())->orderBy('id', 'ASC')->findAll(),
            'webhooks'   => (new WebhookModel())->orderBy('id', 'ASC')->findAll(),
            'deliveries' => (new WebhookDeliveryModel())->orderBy('id', 'DESC')->limit(25)->findAll(),
            'flash'      => session()->getFlashdata('flash'),
        ]);
    }

    // Pairing codes -- shown once to pair the phone
    public function newPairing()
    {
        $code = (new PairingCodeModel())->generate();
        return redirect()->back()->with('flash', "Pairing code: {$code} (valid 10 minutes)");
    }

    public function toggleDevice($id)
    {
        $devices = new DeviceModel();
        $d = $devices->find((int) $id);
        if ($d) $devices->update($id, ['enabled' => $d['enabled'] ? 0 : 1]);
        return redirect()->back();
    }

    public function deleteDevice($id)
    {
        (new DeviceModel())->delete((int) $id);
        return redirect()->back()->with('flash', 'Device removed');
    }

    // API keys -- raw key shown once in the flash banner
    public function newKey()
    {
        $name = trim((string) $this->request->getPost('name')) ?: 'key';
        $key = 'bsms_' . bin2hex(random_bytes(20));
        (new ApiKeyModel())->insert([
            'name'       => $name,
            'key_hash'   => hash('sha256', $key),
            'key_hint'   => substr($key, 0, 12),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return redirect()->back()->with('flash', "API key for {$name}: {$key} -- copy it now, it won't be shown again");
    }

    public function deleteKey($id)
    {
        (new ApiKeyModel())->delete((int) $id);
        return redirect()->back()->with('flash', 'API key removed');
    }

    // Webhooks
    public function newWebhook()
    {
        $url = trim((string) $this->request->getPost('url'));
        $event = $this->request->getPost('event');
        if (!preg_match('#^https?://#i', $url)) {
            return redirect()->back()->with('flash', 'Webhook URL must be http(s)');
        }
        (new WebhookModel())->insert([
            'name' => trim((string) $this->request->getPost('name')) ?: parse_url($url, PHP_URL_HOST),
            'url' => $url,
            'event' => in_array($event, ['inbound', 'status', 'all'], true) ? $event : 'inbound',
            'enabled' => 1,
            'secret' => trim((string) $this->request->getPost('secret')) ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return redirect()->back()->with('flash', 'Webhook added');
    }

    public function toggleWebhook($id)
    {
        $webhooks = new WebhookModel();
        $w = $webhooks->find((int) $id);
        if ($w) $webhooks->update($id, ['enabled' => $w['enabled'] ? 0 : 1]);
        return redirect()->back();
    }

    public function deleteWebhook($id)
    {
        (new WebhookModel())->delete((int) $id);
        return redirect()->back()->with('flash', 'Webhook removed');
    }

    // Send a ping to the webhook URL to verify reachability
    public function testWebhook($id)
    {
        $webhooks = new WebhookModel();
        $w = $webhooks->find((int) $id);
        if (!$w) return redirect()->back()->with('flash', 'Webhook not found');

        $body = http_build_query([
            'MessageSid'    => 'SMtest' . time(),
            'From'          => '+61000000000',
            'To'            => '+61000000000',
            'Body'          => 'BenchSMS test ping',
            'MessageStatus' => 'received',
            'Event'         => 'test',
            'NumMedia'      => 0,
        ]);
        $headers = ['Content-Type: application/x-www-form-urlencoded'];
        if (!empty($w['secret'])) {
            $headers[] = 'X-BenchSMS-Signature: sha256=' . hash_hmac('sha256', $body, $w['secret']);
        }
        $ch = curl_init($w['url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => 10,
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return redirect()->back()->with('flash',
            "Test POST to {$w['name']}: HTTP {$code}" . ($err ? " ($err)" : ''));
    }

    // Admin password
    public function password()
    {
        $new = (string) $this->request->getPost('new_password');
        if (strlen($new) < 8) {
            return redirect()->back()->with('flash', 'Password must be at least 8 characters');
        }
        (new SettingModel())->put('admin_password_hash', password_hash($new, PASSWORD_DEFAULT));
        return redirect()->back()->with('flash', 'Password updated');
    }
}
