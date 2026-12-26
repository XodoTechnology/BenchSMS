<?php

namespace App\Controllers\Admin;

use App\Libraries\MediaStore;
use App\Libraries\WebhookForwarder;
use App\Models\DeviceModel;
use App\Models\MessageAttachmentModel;
use App\Models\MessageModel;
use App\Models\WebhookDeliveryModel;
use CodeIgniter\Controller;

class Dashboard extends Controller
{
    public function index()
    {
        $messages = new MessageModel();
        return view('admin/dashboard', [
            'devices'   => (new DeviceModel())->orderBy('id', 'DESC')->findAll(),
            'recent'    => $this->withAttachments($messages->recent(20)),
            'queued'    => $messages->where('status', 'queued')->countAllResults(),
            'failed'    => $messages->where('status', 'failed')->countAllResults(),
            'pendingWh' => (new WebhookDeliveryModel())->where('delivered_at', null)->where('dead_at', null)->countAllResults(),
        ]);
    }

    public function messages()
    {
        $messages = new MessageModel();
        $dir = $this->request->getGet('direction');
        $type = $this->request->getGet('type');
        $q = trim((string) $this->request->getGet('q'));
        return view('admin/messages', [
            'messages' => $this->withAttachments(
                $messages->browse(
                    in_array($dir, ['in', 'out'], true) ? $dir : null,
                    is_string($type) ? $type : null,
                    $q
                )),
            'dir' => $dir,
            'type' => $type,
            'q' => $q,
        ]);
    }

    public function sendForm()
    {
        return view('admin/send', ['result' => session()->getFlashdata('result')]);
    }

    public function send()
    {
        $to = trim((string) $this->request->getPost('to'));
        $body = (string) $this->request->getPost('body');
        $media = trim((string) $this->request->getPost('media_url'));
        if (!$to || ($body === '' && !$media)) {
            return redirect()->back()->with('result', 'To and a body (or media URL) are required');
        }

        $messages = new MessageModel();
        $id = $messages->insert([
            'sid' => MessageModel::newSid(), 'direction' => 'out',
            'type' => $media ? 'mms' : 'sms', 'to_addr' => $to,
            'body' => $body, 'status' => 'queued', 'media_count' => 0,
        ]);
        if ($media && MediaStore::fetchRemote((int) $id, $media)) {
            $messages->update($id, ['media_count' => 1]);
        }
        return redirect()->back()->with('result', "Queued message #{$id} to {$to}");
    }

    // GET /media/{id} -- admin preview (session-gated)
    public function media($id = null)
    {
        $a = (new MessageAttachmentModel())->find((int) $id);
        $full = $a ? WRITEPATH . $a['path'] : null;
        if (!$a || !is_file($full)) return $this->response->setStatusCode(404);
        return \App\Libraries\MediaStore::safeHeaders(
            $this->response->setBody(file_get_contents($full)),
            $a['mime'], $a['filename']
        );
    }

    private function withAttachments(array $rows): array
    {
        $attachments = new MessageAttachmentModel();
        foreach ($rows as &$r) {
            $r['attachments'] = $attachments->forMessage((int) $r['id']);
            foreach ($r['attachments'] as &$a) {
                $a['share_url'] = WebhookForwarder::mediaUrl($a);
            }
        }
        return $rows;
    }
}
