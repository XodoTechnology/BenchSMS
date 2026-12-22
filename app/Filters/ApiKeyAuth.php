<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Client-app auth. Accepts:
 *   Authorization: Bearer <key>
 *   Authorization: Basic base64(user:<key>)   (Twilio-style SID:TOKEN)
 */
class ApiKeyAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $key = null;
        $auth = $request->getHeaderLine('Authorization');

        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            $key = trim($m[1]);
        } elseif (preg_match('/^Basic\s+(.+)$/i', $auth, $m)) {
            $decoded = base64_decode(trim($m[1])) ?: '';
            $key = str_contains($decoded, ':')
                ? substr($decoded, strpos($decoded, ':') + 1)
                : $decoded;
        }
        // TechBench "generic" provider can also send the raw header value
        if (!$key && $auth) $key = trim($auth);

        $row = $key ? (new \App\Models\ApiKeyModel())->findByKey($key) : null;
        if (!$row) {
            return service('response')->setStatusCode(401)->setJSON([
                'message' => 'Invalid or missing API key', 'status' => 'error',
            ]);
        }
        $request->benchsmsApiKey = $row;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
