<?php

namespace App\Controllers\Api;

use App\Libraries\WebhookForwarder;
use App\Models\MessageAttachmentModel;
use CodeIgniter\Controller;

/** Public media fetch -- the signed token in the URL is the auth. */
class Media extends Controller
{
    // GET /media/{id}/{token}
    public function show($id = null, $token = null)
    {
        $a = (new MessageAttachmentModel())->find((int) $id);
        $full = $a ? WRITEPATH . $a['path'] : null;
        if (!$a || !is_file($full)) return $this->response->setStatusCode(404);
        if (!hash_equals(WebhookForwarder::mediaToken($a), (string) $token)) {
            return $this->response->setStatusCode(403);
        }

        return $this->response
            ->setContentType($a['mime'])
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($a['filename']) . '"')
            ->setHeader('Cache-Control', 'private, max-age=86400')
            ->setBody(file_get_contents($full));
    }
}
