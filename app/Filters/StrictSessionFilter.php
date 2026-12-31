<?php

namespace App\Filters;

use App\Models\UserModel;
use App\Services\AuditTrailService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\AccessPolicy;
use Config\Services;

class StrictSessionFilter implements FilterInterface
{
    private const IDLE_TIMEOUT_SECONDS     = 1800;  // 30 menit idle -> wajib login ulang
    private const ABSOLUTE_TIMEOUT_SECONDS = 28800; // 8 jam maksimal 1 shift

    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $path    = AccessPolicy::normalizePath($request->getUri()->getPath());
        $method  = strtoupper($request->getMethod());

        // 1. Verifikasi keberadaan sesi lengkap (termasuk tab_id & tab_token)
        $loggedIn = $session->get('logged_in') === true;
        $userId   = (int) ($session->get('user_id') ?? 0);
        $tabId    = (string) ($session->get('tab_id') ?? '');
        $tabToken = (string) ($session->get('tab_token') ?? '');

        if (! $loggedIn || $userId <= 0 || $tabId === '' || $tabToken === '') {
            return $this->denyUnauthenticated($request, 'Sesi login tidak ditemukan. Silakan masukkan username dan password.');
        }

        // 2. Verifikasi Idle Timeout (30 menit) & Absolute Timeout (8 jam) di sisi server
        $now          = time();
        $lastActivity = (int) ($session->get('last_activity') ?? 0);
        $loginTime    = (int) ($session->get('login_time') ?? 0);

        if ($lastActivity <= 0 || ($now - $lastActivity) > self::IDLE_TIMEOUT_SECONDS) {
            return $this->denyUnauthenticated($request, 'Sesi berakhir otomatis (tidak aktif > 30 menit). Silakan login kembali.');
        }

        if ($loginTime <= 0 || ($now - $loginTime) > self::ABSOLUTE_TIMEOUT_SECONDS) {
            return $this->denyUnauthenticated($request, 'Batas waktu sesi 8 jam telah berakhir. Silakan login kembali.');
        }

        // 3. Verifikasi real-time ke PostgreSQL (akun masih aktif & role terbaru)
        $userModel = new UserModel();
        $dbUser    = $userModel->findSafeById($userId);
        if (! $dbUser || ! $this->isPgBoolTrue($dbUser['status_aktif'] ?? false)) {
            return $this->denyUnauthenticated($request, 'Akun Anda sudah dinonaktifkan.');
        }

        $currentRole = strtoupper(trim((string) $dbUser['kode_role']));

        // 4. Penegakan Default-Deny + Zero Cross-Role + HTTP Method (CRUD) via AccessPolicy
        if (is_array($arguments) && ! empty($arguments)) {
            $allowedRoles   = array_map(static fn ($r) => strtoupper(trim((string) $r)), $arguments);
            $allowedMethods = null;
        } else {
            $rule           = AccessPolicy::matchRule($path);
            $allowedRoles   = $rule['roles'] ?? null;
            $allowedMethods = $rule['methods'] ?? null;
        }

        if (
            $allowedRoles === null
            || ! in_array($currentRole, $allowedRoles, true)
            || ($allowedMethods !== null && ! in_array($method, $allowedMethods, true))
        ) {
            return $this->handleRoleViolation(
                $request,
                $userId,
                $currentRole,
                $method,
                $path,
                $allowedRoles ?? ['TERBATAS']
            );
        }

        // 5. Verifikasi Per-Tab Token khusus request AJAX / JSON API browser
        //    (dikecualikan HANYA GET/HEAD Display TV & Display Poli, serta unduhan /export & /api/session/status)
        if (
            $request instanceof IncomingRequest
            && ($request->isAJAX() || $this->isJsonRequest($request))
            && ! AccessPolicy::isNewTabExempt($method, $path, $currentRole)
            && ! ($method === 'GET' && (str_ends_with($path, '/export') || $path === '/api/session/status'))
        ) {
            $clientTabToken = trim((string) $request->getHeaderLine('X-TAB-TOKEN'));
            if ($clientTabToken === '' || ! hash_equals($tabToken, $clientTabToken)) {
                $session->destroy();
                return $this->denyAccess($request, 401, 'TAB_SESSION_INVALID', true);
            }
        }

        // 6. Perbarui stempel aktivitas & sinkronkan profil/role (pertahankan pasien_id deterministik untuk PASIEN)
        $sessionUser = $session->get('user');
        $pasienId    = $currentRole === 'PASIEN'
            ? $userModel->resolvePasienIdForUser(array_merge(
                $dbUser,
                ['pasien_id' => is_array($sessionUser) ? ($sessionUser['pasien_id'] ?? null) : null]
            ))
            : (is_array($sessionUser) && ! empty($sessionUser['pasien_id']) ? (int) $sessionUser['pasien_id'] : null);

        $safeUser = [
            'id'           => (int) $dbUser['id'],
            'role_id'      => (int) $dbUser['role_id'],
            'pasien_id'    => $pasienId,
            'username'     => $dbUser['username'],
            'nama_lengkap' => $dbUser['nama_lengkap'],
            'kode_role'    => $currentRole,
            'nama_role'    => $dbUser['nama_role'] ?? $currentRole,
            'status_aktif' => true,
        ];

        $session->set([
            'user'          => $safeUser,
            'username'      => $safeUser['username'],
            'nama_lengkap'  => $safeUser['nama_lengkap'],
            'kode_role'     => $currentRole,
            'role'          => $currentRole,
            'last_activity' => $now,
        ]);

        // 7. Paksa Ganti Password pasca-reset Admin (terkunci hanya ke /akun/ganti-password, /api/akun/ganti-password, /logout, /api/session/status)
        $allowedWhenForced = ['/akun/ganti-password', '/api/akun/ganti-password', '/logout', '/api/session/status'];
        if (
            ! in_array($path, $allowedWhenForced, true)
            && (new \App\Services\AccountSecurityService())->mustChangePassword($userId)
        ) {
            if ($this->isJsonRequest($request)) {
                return Services::response()->setStatusCode(403)->setJSON([
                    'success'      => false,
                    'status'       => 'PASSWORD_CHANGE_REQUIRED',
                    'message'      => 'Anda wajib mengganti kata sandi sementara sebelum melanjutkan.',
                    'redirect_url' => base_url('akun/ganti-password'),
                ]);
            }

            return redirect()->to('/akun/ganti-password')
                ->with('error', 'Demi keamanan, Anda wajib mengganti kata sandi sementara sebelum membuka menu lain.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Blokir total browser cache & Back-Forward Cache (bfcache)
        $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        $response->setHeader('Pragma', 'no-cache');
        $response->setHeader('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    /**
     * Kebijakan Zero-Tolerance Cross-Role:
     * Rekam pelanggaran ke audit_logs -> HANCURKAN SESI -> Paksa Login Ulang!
     *
     * @param list<string> $allowedRoles
     */
    private function handleRoleViolation(
        RequestInterface $request,
        int $userId,
        string $currentRole,
        string $method,
        string $path,
        array $allowedRoles
    ): ResponseInterface {
        try {
            (new AuditTrailService())->record(
                $userId,
                'CROSS_ROLE_DENIED',
                'users',
                $userId,
                ['role_aktif' => $currentRole],
                ['method' => $method, 'target_path' => $path, 'allowed_roles' => $allowedRoles],
                $request->getIPAddress()
            );
        } catch (\Throwable) {
            // Jangan sampai error logging menggagalkan pemblokiran akses
        }

        if ($this->isJsonRequest($request)) {
            session()->destroy();

            return $this->denyAccess($request, 403, 'CROSS_ROLE_FORBIDDEN', true);
        }

        $this->invalidateSessionForRedirect();

        return $this->denyAccess($request, 403, 'CROSS_ROLE_FORBIDDEN', true);
    }

    private function denyAccess(
        RequestInterface $request,
        int $code = 403,
        string $status = 'CROSS_ROLE_FORBIDDEN',
        bool $forceRelogin = false
    ): ResponseInterface {
        if ($this->isJsonRequest($request)) {
            $payload = [
                'success' => false,
                'status'  => $status,
                'message' => 'Akses ditolak.',
            ];
            if ($forceRelogin) {
                $payload['force_relogin'] = true;
            }

            return Services::response()->setStatusCode($code)->setJSON($payload);
        }

        return Services::response()->setStatusCode($code)->setBody('Akses ditolak.');
    }

    private function denyUnauthenticated(RequestInterface $request, string $message): ResponseInterface
    {
        if ($this->isJsonRequest($request)) {
            session()->destroy();

            return $this->denyAccess($request, 401, 'UNAUTHORIZED', true);
        }

        $this->invalidateSessionForRedirect();

        return redirect()->to('/login')->with('error', $message);
    }

    /**
     * Hapus seluruh data autentikasi & hancurkan session ID lama di server,
     * namun tetap memungkinkan flashdata error terkirim pada redirect ke /login.
     */
    private function invalidateSessionForRedirect(): void
    {
        $session = session();
        $session->remove([
            'logged_in', 'user', 'user_id', 'username', 'nama_lengkap',
            'kode_role', 'role', 'login_time', 'last_activity', 'tab_id', 'tab_token',
        ]);
        $session->regenerate(true);
    }

    private function isJsonRequest(RequestInterface $request): bool
    {
        if ($request instanceof IncomingRequest && $request->isAJAX()) {
            return true;
        }
        $accept = strtolower($request->getHeaderLine('Accept'));
        $path   = AccessPolicy::normalizePath($request->getUri()->getPath());

        return str_contains($accept, 'application/json')
            || str_starts_with($path, '/api/')
            || str_contains($path, '/api/');
    }

    private function isPgBoolTrue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }
}
