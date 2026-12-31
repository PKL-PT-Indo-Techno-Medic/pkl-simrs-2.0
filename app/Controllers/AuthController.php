<?php

namespace App\Controllers;

use App\Models\UserModel;
use App\Services\AuditTrailService;
use Config\Services;

class AuthController extends BaseController
{
    private const MAX_ATTEMPTS  = 5;
    private const DECAY_SECONDS = 60;

    public function loginForm()
    {
        return $this->login();
    }

    /**
     * GET / dan GET /login
     * KETAT: Tidak pernah auto-redirect ke dashboard!
     * Membuka http://localhost:8080 di tab baru langsung menampilkan form login & mereset sesi lama.
     */
    public function login()
    {
        $session = session();

        // Simpan dulu pesan flash error/success sebelum membersihkan data autentikasi
        $flashError   = $session->getFlashdata('error');
        $flashSuccess = $session->getFlashdata('success');

        if ($session->get('logged_in') === true) {
            $session->remove([
                'logged_in', 'user', 'user_id', 'username', 'nama_lengkap',
                'kode_role', 'role', 'login_time', 'last_activity', 'tab_id', 'tab_token',
            ]);
            $session->regenerate(true);
        }

        if ($flashError) {
            $session->setFlashdata('error', $flashError);
        }
        if ($flashSuccess) {
            $session->setFlashdata('success', $flashSuccess);
        }

        $this->response
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->setHeader('Pragma', 'no-cache');

        return view('auth/login', [
            'title' => 'Login',
        ]);
    }

    public function attemptLogin()
    {
        $identifier = trim((string) ($this->request->getPost('username') ?? $this->request->getPost('identifier') ?? ''));
        $password   = (string) $this->request->getPost('password');
        $ipAddress  = $this->request->getIPAddress();

        if (strlen($identifier) < 3 || strlen($identifier) > 50 || strlen($password) < 6) {
            return redirect()->to('/login')
                ->withInput()
                ->with('error', 'Kredensial tidak valid.');
        }

        // 1. Proteksi Brute-Force (maks 5 percobaan per 60 detik per IP + identifier)
        $throttler   = Services::throttler();
        $throttleKey = 'weblogin_' . md5($ipAddress . '_' . strtolower($identifier));
        if ($throttler->check($throttleKey, self::MAX_ATTEMPTS, self::DECAY_SECONDS) === false) {
            return redirect()->to('/login')
                ->withInput()
                ->with('error', 'Terlalu banyak percobaan login. Tunggu 1 menit.');
        }

        // 2. Multi-Identifier Lookup ke PostgreSQL (username 10 role / NIK / No. RM / No. BPJS -> PASIEN)
        $userModel = new UserModel();
        $user      = (new \App\Services\PatientSelfService())->resolveLoginUserByIdentifier($identifier);

        if (! $user || ! password_verify($password, (string) $user['password_hash'])) {
            return redirect()->to('/login')
                ->withInput()
                ->with('error', 'Kredensial tidak valid.');
        }

        // 3. Cek status_aktif (aman untuk boolean PostgreSQL 't'/'f' maupun true/false)
        $isActive = is_bool($user['status_aktif'] ?? null)
            ? $user['status_aktif']
            : in_array(strtolower(trim((string) ($user['status_aktif'] ?? ''))), ['t', 'true', '1', 'yes', 'on'], true);
        if (! $isActive) {
            return redirect()->to('/login')
                ->withInput()
                ->with('error', 'Akun Anda non-aktif. Hubungi Admin SIMRS.');
        }

        // 4. Update last_login_at
        $userModel->update((int) $user['id'], ['last_login_at' => date('Y-m-d H:i:s')]);

        // 5. Regenerate Session ID + terbitkan kunci khusus TAB ini (Per-Tab Isolation)
        $session = session();
        $session->regenerate(true);

        $kodeRole = strtoupper((string) $user['kode_role']);
        $pasienId = $kodeRole === 'PASIEN'
            ? (! empty($user['resolved_pasien_id'])
                ? (int) $user['resolved_pasien_id']
                : $userModel->resolvePasienIdForUser(array_merge($user, ['kode_role' => $kodeRole])))
            : (! empty($user['pasien_id']) ? (int) $user['pasien_id'] : null);

        $tabId    = bin2hex(random_bytes(16));
        $tabToken = bin2hex(random_bytes(32));
        $nowTs    = time();

        $safeUser = [
            'id'           => (int) $user['id'],
            'role_id'      => (int) $user['role_id'],
            'pasien_id'    => $pasienId,
            'username'     => $user['username'],
            'nama_lengkap' => $user['nama_lengkap'],
            'kode_role'    => $kodeRole,
            'nama_role'    => $user['nama_role'] ?? $kodeRole,
            'status_aktif' => true,
        ];

        $session->set([
            'logged_in'     => true,
            'user'          => $safeUser,
            'user_id'       => $safeUser['id'],
            'username'      => $safeUser['username'],
            'nama_lengkap'  => $safeUser['nama_lengkap'],
            'kode_role'     => $kodeRole,
            'role'          => $kodeRole,
            'login_time'    => $nowTs,
            'last_activity' => $nowTs,
            'tab_id'        => $tabId,
            'tab_token'     => $tabToken,
        ]);

        // Flashdata 1x pakai: HANYA diterima oleh tab yang baru saja submit form login
        $session->setFlashdata('init_tab_payload', [
            'tab_id'    => $tabId,
            'tab_token' => $tabToken,
        ]);

        // 6. Catat ke Audit Trail PMK 24/2022
        (new AuditTrailService())->record(
            $safeUser['id'],
            'LOGIN',
            'users',
            $safeUser['id'],
            null,
            ['channel' => 'WEB_STRICT_TAB', 'username' => $safeUser['username'], 'kode_role' => $kodeRole],
            $ipAddress
        );

        if ((new \App\Services\AccountSecurityService())->mustChangePassword($safeUser['id'])) {
            return redirect()->to('/akun/ganti-password')
                ->with('error', 'Sandi Anda baru saja di-reset Admin. Silakan buat kata sandi baru terlebih dahulu.');
        }

        return redirect()->to($this->exclusiveLandingByRole($kodeRole));
    }

    /**
     * GET /auth/tab-reset
     * Dipanggil otomatis oleh Blocking Tab Guard jika user membuka URL terproteksi di Tab Baru.
     */
    public function tabReset()
    {
        $session = session();
        $session->remove([
            'logged_in', 'user', 'user_id', 'username', 'nama_lengkap',
            'kode_role', 'role', 'login_time', 'last_activity', 'tab_id', 'tab_token',
        ]);
        $session->regenerate(true);

        return redirect()->to('/login')->with('error', 'Tab baru terdeteksi. Demi keamanan SIMRS, silakan login kembali.');
    }

    public function logout()
    {
        $session = session();
        $userId  = (int) ($session->get('user_id') ?? 0);
        $uname   = (string) ($session->get('username') ?? '');

        if ($userId > 0) {
            (new AuditTrailService())->record(
                $userId,
                'LOGOUT',
                'users',
                $userId,
                null,
                ['channel' => 'WEB_STRICT_TAB', 'username' => $uname],
                $this->request->getIPAddress()
            );
        }

        $session->remove([
            'logged_in', 'user', 'user_id', 'username',
            'nama_lengkap', 'kode_role', 'role', 'login_time',
            'last_activity', 'tab_id', 'tab_token',
        ]);
        $session->regenerate(true);

        return redirect()->to('/login')->with('success', 'Anda telah keluar. Sesi & token tab dibersihkan.');
    }

    /**
     * Endpoint diagnostik status session (GET /api/session/status)
     */
    public function sessionStatus()
    {
        $session  = session();
        $loggedIn = $session->get('logged_in') === true && ! empty($session->get('user_id'));

        if (! $loggedIn) {
            return $this->response->setStatusCode(401)->setJSON([
                'authenticated' => false,
                'message'       => 'Sesi tidak aktif atau sudah berakhir.',
            ]);
        }

        $now          = time();
        $lastActivity = (int) ($session->get('last_activity') ?? $now);
        $loginTime    = (int) ($session->get('login_time') ?? $now);

        return $this->response->setJSON([
            'authenticated'           => true,
            'user'                    => $session->get('user'),
            'idle_remaining_seconds'  => max(0, 1800 - ($now - $lastActivity)),
            'shift_remaining_seconds' => max(0, 28800 - ($now - $loginTime)),
        ]);
    }

    private function exclusiveLandingByRole(string $role): string
    {
        return \Config\AccessPolicy::landingPathFor(strtoupper(trim($role)));
    }
}
