<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Marks the session cookie Secure whenever the request itself is HTTPS. */
class SecureCookie implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if ($request->isSecure()) {
            config('Cookie')->secure = true;
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
