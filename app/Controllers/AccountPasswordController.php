<?php

namespace App\Controllers;

use App\Services\AccountSecurityService;
use Config\AccessPolicy;

class AccountPasswordController extends BaseController
{
    public function index()
    {
        $user   = session()->get('user') ?? [];
        $forced = (new AccountSecurityService())->mustChangePassword((int) ($user['id'] ?? 0));

        return view('akun/ganti_password', [
            'title'       => $forced ? 'Wajib Ganti Kata Sandi' : 'Ganti Kata Sandi',
            'forced'      => $forced,
            'currentUser' => $user,
            'activeMenu'  => 'ganti_password',
        ]);
    }

    public function update()
    {
        $user = session()->get('user') ?? [];
        $body = $this->request->getJSON(true) ?? $this->request->getPost();

        try {
            (new AccountSecurityService())->changeOwnPassword(
                (int) ($user['id'] ?? 0),
                (string) ($body['current_password'] ?? ''),
                (string) ($body['new_password'] ?? ''),
                (string) ($body['confirm_password'] ?? ''),
                $this->request->getIPAddress()
            );

            $role    = strtoupper((string) ($user['kode_role'] ?? ''));
            $landing = AccessPolicy::landingPathFor($role);

            return $this->response->setStatusCode(200)->setJSON([
                'status'       => 'success',
                'message'      => 'Kata sandi berhasil diperbarui.',
                'redirect_url' => base_url(ltrim($landing, '/')),
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }
}
