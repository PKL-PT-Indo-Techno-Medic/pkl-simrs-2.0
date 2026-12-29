<?php

namespace App\Filters;

use App\Models\UserModel;
use App\Services\AuditTrailService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class StrictSessionFilter implements FilterInterface
{
    private const IDLE_TIMEOUT_SECONDS     = 1800;  // 30 menit idle -> wajib login ulang
    private const ABSOLUTE_TIMEOUT_SECONDS = 28800; // 8 jam maksimal 1 shift

    /**
     * Pengecualian validasi per-tab token KHUSUS GET Display TV oleh ADMISI & APM_KIOSK.
     *
     * @var list<string>
     */
    private const DISPLAY_TV_ALLOWED_ROLES = ['ADMISI', 'APM_KIOSK'];

    /**
     * @var list<string>
     */
    private const DISPLAY_TV_READ_PATHS = [
        '/display-tv',
        '/api/display/status',
        '/api/display/stream',
    ];

    /**
     * MATRIKS AKSES EKSKLUSIF PER ROLE (ZERO CROSS-ROLE)
     * Urutkan dari prefix paling spesifik ke umum.
     * Jika sebuah path cocok dengan aturan di bawah, HANYA role yang terdaftar yang diizinkan.
     *
     * @var array<string, list<string>>
     */
    private const ROLE_ROUTE_RULES = [
        // === KHUSUS ADMIN ===
        '/admin'                          => ['ADMIN'],
        '/master'                         => ['ADMIN'],
        '/riwayat'                        => ['ADMIN'],
        '/laporan'                        => ['ADMIN'],
        '/konfigurasi'                    => ['ADMIN'],
        '/api/master'                     => ['ADMIN'],
        '/api/monitoring'                 => ['ADMIN'],
        '/api/admin'                      => ['ADMIN'],
        '/api/laporan'                    => ['ADMIN'],

        // === KHUSUS ADMISI ===
        '/admisi'                         => ['ADMISI'],
        '/pasien'                         => ['ADMISI'],
        '/api/pasien'                     => ['ADMISI'],
        '/api/loket/antrean'              => ['ADMISI'],
        '/api/loket/panggil'              => ['ADMISI'],
        '/api/loket/eskalasi-registrasi'  => ['ADMISI'],

        // === KHUSUS APM_KIOSK ===
        '/apm'                            => ['APM_KIOSK'],
        '/antrean-tiket'                  => ['APM_KIOSK'],
        '/api/apm'                        => ['APM_KIOSK'],
        '/api/loket/tiket'                => ['APM_KIOSK'],

        // === KHUSUS PASIEN ===
        '/e-pasien'                       => ['PASIEN'],
        '/api/portal'                     => ['PASIEN'],
        '/api/e-pasien'                   => ['PASIEN'],

        // === LAYAR MONITOR LOBI (Hanya operasional loket/kios) ===
        '/display-tv'                     => ['ADMISI', 'APM_KIOSK'],
        '/api/display'                    => ['ADMISI', 'APM_KIOSK'],
        '/api/loket/display'              => ['ADMISI', 'APM_KIOSK'],

        // === CETAK PERANGKAT EKSTERNAL (Thermal 58/80mm, SEP A5/A4, & Etiket/Salinan Farmasi) ===
        '/cetak/farmasi'                  => ['APOTEKER', 'ADMIN'],
        '/cetak'                          => ['ADMIN', 'ADMISI', 'APM_KIOSK'],
        '/api/cetak'                      => ['ADMIN', 'ADMISI', 'APM_KIOSK'],

        // === TITIK 2 FASE 1: 5 ROLE KLINIS & MASTER KFT/TARIF (EKSKLUSIF) ===
        '/perawat'                        => ['PERAWAT'],
        '/poli/perawat'                   => ['PERAWAT'],
        '/api/v1/nurse'                   => ['PERAWAT'],
        '/display-poli'                   => ['PERAWAT', 'DOKTER', 'ADMISI', 'ADMIN'],
        '/api/display-poli'               => ['PERAWAT', 'DOKTER', 'ADMISI', 'ADMIN'],
        '/dokter'                         => ['DOKTER'],
        '/poli/dokter'                    => ['DOKTER'],
        '/api/v1/doctor'                  => ['DOKTER'],
        '/farmasi'                        => ['APOTEKER'],
        '/api/v1/pharmacy'                => ['APOTEKER'],
        '/master-klinis/kft'              => ['ADMIN_KFT'],
        '/api/v1/kft'                     => ['ADMIN_KFT'],
        '/master-klinis/tarif'            => ['ADMIN_TARIF'],
        '/api/v1/tarif'                   => ['ADMIN_TARIF'],
    ];

    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $path    = $this->normalizePath($request->getUri()->getPath());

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

        $currentRole = strtoupper((string) $dbUser['kode_role']);

        // 4. Penegakan STRICT ROLE ISOLATION (dijalankan SEBELUM pengecualian X-TAB-TOKEN!)
        $allowedRoles = $this->resolveAllowedRoles($path, $arguments);

        if ($allowedRoles === null) {
            // Default-Deny: path tidak terdaftar di matriks role mana pun
            return $this->handleRoleViolation($request, $userId, $currentRole, $path, ['TERBATAS']);
        }

        if (! in_array($currentRole, $allowedRoles, true)) {
            return $this->handleRoleViolation($request, $userId, $currentRole, $path, $allowedRoles);
        }

        // 5. Verifikasi Per-Tab Token khusus request AJAX browser (kecuali GET Display TV oleh ADMISI / APM_KIOSK)
        if (
            $request instanceof IncomingRequest
            && $request->isAJAX()
            && ! $this->canOpenDisplayTvNewTab($request->getMethod(), $path, $currentRole)
        ) {
            $clientTabToken = trim((string) $request->getHeaderLine('X-TAB-TOKEN'));
            if ($clientTabToken === '' || ! hash_equals($tabToken, $clientTabToken)) {
                $session->destroy();
                return $this->denyAccess($request, 401, 'TAB_SESSION_INVALID');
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
     * @return list<string>|null
     */
    private function resolveAllowedRoles(string $path, $arguments): ?array
    {
        // Jika rute spesifik masih menyertakan argumen filter, gunakan argumen itu
        if (is_array($arguments) && ! empty($arguments)) {
            return array_map(static fn ($r) => strtoupper(trim((string) $r)), $arguments);
        }

        // Endpoint status sesi & logout boleh diakses semua role yang sedang login sah
        if (in_array($path, ['/api/session/status', '/logout'], true)) {
            return ['ADMIN', 'ADMISI', 'APM_KIOSK', 'PASIEN', 'PERAWAT', 'DOKTER', 'APOTEKER', 'ADMIN_KFT', 'ADMIN_TARIF'];
        }

        // Aksi antrean loket per ID tiket (khusus ADMISI)
        if (preg_match('#^/api/loket/\d+/(panggil-ulang|lewat|selesai)$#', $path) === 1) {
            return ['ADMISI'];
        }

        foreach (self::ROLE_ROUTE_RULES as $prefix => $roles) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $roles;
            }
        }

        return null;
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
                ['target_path' => $path, 'allowed_roles' => $allowedRoles],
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

    private function canOpenDisplayTvNewTab(string $method, string $path, string $kodeRole): bool
    {
        if (strtoupper($method) !== 'GET') {
            return false;
        }
        if (! in_array($kodeRole, self::DISPLAY_TV_ALLOWED_ROLES, true)) {
            return false;
        }
        foreach (self::DISPLAY_TV_READ_PATHS as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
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

            return $this->denyAccess($request, 401, 'UNAUTHORIZED');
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
        $path   = $this->normalizePath($request->getUri()->getPath());

        return str_contains($accept, 'application/json')
            || str_starts_with($path, '/api/')
            || str_contains($path, '/api/');
    }

    private function normalizePath(string $rawPath): string
    {
        $clean = '/' . ltrim($rawPath, '/');
        // Tangani akses via /index.php/... seperti http://localhost:8080/index.php/admin/dashboard
        if ($clean === '/index.php') {
            return '/';
        }
        if (str_starts_with($clean, '/index.php/')) {
            $clean = substr($clean, strlen('/index.php'));
        }

        return rtrim($clean, '/') ?: '/';
    }

    private function isPgBoolTrue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }
}
