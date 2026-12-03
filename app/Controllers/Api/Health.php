<?php

namespace App\Controllers\Api;

use CodeIgniter\Controller;

class Health extends Controller
{
    public function index()
    {
        return $this->response->setJSON(['status' => 'ok', 'time' => date('c')]);
    }
}
