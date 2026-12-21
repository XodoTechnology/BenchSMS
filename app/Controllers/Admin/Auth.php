<?php

namespace App\Controllers\Admin;

use App\Models\SettingModel;
use CodeIgniter\Controller;

class Auth extends Controller
{
    public function loginForm()
    {
        if (session()->get('benchsms_admin')) return redirect()->to('/');
        return view('admin/login', [
            'error'   => session()->getFlashdata('error'),
            'needEnv' => !(new SettingModel())->get('admin_password_hash')
                && !env('ADMIN_PASSWORD'),
        ]);
    }

    public function login()
    {
        // Brute-force guard: cap attempts per source IP.
        $ip = $this->request->getIPAddress();
        if (!\App\Libraries\RateLimit::hits("adminlogin:$ip", 10, 300)) {
            return redirect()->back()->with('error', 'Too many attempts -- try again in a few minutes');
        }

        $settings = new SettingModel();
        $hash = $settings->get('admin_password_hash');
        $pass = (string) $this->request->getPost('password');

        if (!$hash) {
            // First-run: seed the stored hash from env, or force it to be set.
            $envPass = (string) env('ADMIN_PASSWORD', '');
            if ($envPass === '') {
                return redirect()->back()->with('error', 'Set ADMIN_PASSWORD in the environment first.');
            }
            if (!hash_equals($envPass, $pass)) {
                return redirect()->back()->with('error', 'Wrong password');
            }
            $settings->put('admin_password_hash', password_hash($pass, PASSWORD_DEFAULT));
        } elseif (!password_verify($pass, $hash)) {
            return redirect()->back()->with('error', 'Wrong password');
        }

        session()->regenerate(true);
        session()->set('benchsms_admin', true);
        return redirect()->to('/');
    }

    public function logout()
    {
        session()->destroy();
        return redirect()->to('/login');
    }
}
