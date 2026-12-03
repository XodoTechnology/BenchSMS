<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Android app auth: Authorization: Bearer <device token> */
class DeviceAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $token = null;
        if (preg_match('/^Bearer\s+(.+)$/i', $request->getHeaderLine('Authorization'), $m)) {
            $token = trim($m[1]);
        }
        $device = $token ? (new \App\Models\DeviceModel())->findByToken($token) : null;
        if (!$device) {
            return service('response')->setStatusCode(401)->setJSON([
                'message' => 'Invalid or missing device token', 'status' => 'error',
            ]);
        }
        $request->benchsmsDevice = $device;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
