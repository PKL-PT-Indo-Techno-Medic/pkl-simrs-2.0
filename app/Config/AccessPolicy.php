<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Single Source of Truth otorisasi 9 role, matriks CRUD HTTP method,
 * landing page eksklusif, pengecualian tab baru Display TV, dan menu sidebar.
 *
 * Seluruh path di bawah disesuaikan dengan rute aktif pada app/Config/Routes.php.
 */
class AccessPolicy extends BaseConfig
{
    /**
     * @var list<string>
     */
    public const ALL_ROLES = [
        'ADMIN',
        'ADMISI',
        'APM_KIOSK',
        'PASIEN',
        'PERAWAT',
        'DOKTER',
        'APOTEKER',
        'ADMIN_KFT',
        'ADMIN_TARIF',
        'PENUNJANG_MEDIS',
    ];

    /**
     * Halaman landing eksklusif setelah login berhasil.
     *
     * @var array<string, string>
     */
    public const LANDING_BY_ROLE = [
        'ADMIN'       => '/admin/dashboard',
        'ADMISI'      => '/admisi',
        'APM_KIOSK'   => '/apm',
        'PASIEN'      => '/e-pasien/dashboard',
        'PERAWAT'     => '/perawat',
        'DOKTER'      => '/dokter',
        'APOTEKER'    => '/farmasi',
        'ADMIN_KFT'       => '/master-klinis/kft/obat',
        'ADMIN_TARIF'     => '/master-klinis/tarif/layanan',
        'PENUNJANG_MEDIS' => '/penunjang',
    ];

    /**
     * Pengecualian Per-Tab Session Lock: HANYA GET/HEAD Display TV untuk ADMISI & APM_KIOSK.
     *
     * @var list<string>
     */
    public const DISPLAY_TV_ALLOWED_ROLES = ['ADMISI', 'APM_KIOSK'];

    /**
     * @var array<string, list<string>>
     */
    public const NEW_TAB_EXEMPT_READ_PATHS = [
        '/display-tv'              => ['ADMISI', 'APM_KIOSK'],
        '/api/display/status'      => ['ADMISI', 'APM_KIOSK'],
        '/api/display/stream'      => ['ADMISI', 'APM_KIOSK'],
        '/display-poli'            => ['PERAWAT', 'DOKTER', 'ADMISI', 'ADMIN'],
        '/api/display-poli/status' => ['PERAWAT', 'DOKTER', 'ADMISI', 'ADMIN'],
    ];

    /**
     * Aturan tunggal RBAC + HTTP Method (CRUD) untuk seluruh rute web & session API.
     * Pencocokan selalu longest-prefix-first agar prefix spesifik (/cetak/farmasi,
     * /perawat/api, /master-klinis/kft/api, /api/loket/tiket) tidak tertelan prefix umum.
     *
     * Format: prefix => ['roles' => list<string>, 'methods' => list<string>]
     *
     * @var array<string, array{roles: list<string>, methods: list<string>}>
     */
    public const ROUTE_RULES = [
        // --- Sesi bersama (semua 10 role) ---
        '/logout'                  => ['roles' => self::ALL_ROLES, 'methods' => ['GET', 'HEAD', 'POST']],
        '/api/session/status'      => ['roles' => self::ALL_ROLES, 'methods' => ['GET', 'HEAD']],
        '/akun/ganti-password'     => ['roles' => self::ALL_ROLES, 'methods' => ['GET', 'HEAD']],
        '/api/akun/ganti-password' => ['roles' => self::ALL_ROLES, 'methods' => ['POST']],

        // --- Titik 1: ADMIN & Laporan ---
        '/admin'       => ['roles' => ['ADMIN'], 'methods' => ['GET', 'HEAD']],
        '/api/admin'   => ['roles' => ['ADMIN'], 'methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH']],
        '/laporan'     => ['roles' => ['ADMIN'], 'methods' => ['GET', 'HEAD']],
        '/api/laporan' => ['roles' => ['ADMIN'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 1: ADMISI ---
        '/admisi'                        => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD']],
        '/pasien'                        => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD']],
        '/api/pasien'                    => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH']],
        '/api/loket/antrean'             => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD']],
        '/api/loket/panggil'             => ['roles' => ['ADMISI'], 'methods' => ['POST']],
        '/api/loket/eskalasi-registrasi' => ['roles' => ['ADMISI'], 'methods' => ['POST']],
        '/api/loket/skrining-visual'     => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD', 'POST']],
        '/api/loket/indikasi'            => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD', 'POST']],
        '/api/loket/pasien'              => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD', 'POST']],
        '/api/admisi/tppri'              => ['roles' => ['ADMISI'], 'methods' => ['GET', 'HEAD', 'POST', 'PATCH']],

        // --- Titik 1: APM_KIOSK ---
        '/apm'             => ['roles' => ['APM_KIOSK'], 'methods' => ['GET', 'HEAD']],
        '/antrean-tiket'   => ['roles' => ['APM_KIOSK'], 'methods' => ['GET', 'HEAD']],
        '/api/apm'         => ['roles' => ['APM_KIOSK'], 'methods' => ['POST']],
        '/api/loket/tiket' => ['roles' => ['APM_KIOSK'], 'methods' => ['POST']],

        // --- Shared Operasional: Display TV Lobi (ADMISI & APM_KIOSK saja) ---
        '/display-tv'  => ['roles' => ['ADMISI', 'APM_KIOSK'], 'methods' => ['GET', 'HEAD']],
        '/api/display' => ['roles' => ['ADMISI', 'APM_KIOSK'], 'methods' => ['GET', 'HEAD']],

        // --- Shared Operasional: Display TV Poli ---
        '/display-poli'     => ['roles' => ['PERAWAT', 'DOKTER', 'ADMISI', 'ADMIN'], 'methods' => ['GET', 'HEAD']],
        '/api/display-poli' => ['roles' => ['PERAWAT', 'DOKTER', 'ADMISI', 'ADMIN'], 'methods' => ['GET', 'HEAD']],

        // --- Cetak SKDP & SPRI (Non-Linier) ---
        '/cetak/skdp' => ['roles' => ['DOKTER', 'ADMISI', 'ADMIN', 'PASIEN'], 'methods' => ['GET', 'HEAD']],
        '/cetak/spri' => ['roles' => ['DOKTER', 'ADMISI', 'ADMIN'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 2C Cetak Farmasi (lebih spesifik dari /cetak) ---
        '/cetak/farmasi' => ['roles' => ['APOTEKER', 'ADMIN'], 'methods' => ['GET', 'HEAD']],

        // --- Shared Operasional: Cetak Titik 1 ---
        '/cetak'     => ['roles' => ['ADMIN', 'ADMISI', 'APM_KIOSK'], 'methods' => ['GET', 'HEAD']],
        '/api/cetak' => ['roles' => ['ADMIN', 'ADMISI', 'APM_KIOSK'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 1: PASIEN ---
        '/e-pasien'     => ['roles' => ['PASIEN'], 'methods' => ['GET', 'HEAD']],
        '/api/e-pasien' => ['roles' => ['PASIEN'], 'methods' => ['GET', 'HEAD', 'PATCH']],
        '/api/portal'   => ['roles' => ['PASIEN'], 'methods' => ['GET', 'HEAD', 'POST']],

        // --- Penunjang Medis (Lab / Radiologi / Rehab Medik) ---
        '/penunjang/api' => ['roles' => ['PENUNJANG_MEDIS'], 'methods' => ['GET', 'HEAD', 'POST']],
        '/penunjang'     => ['roles' => ['PENUNJANG_MEDIS'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 2: Riwayat TTV Kronologis Immutable (Read-Only PMK 24/2022) ---
        '/riwayat-ttv'       => ['roles' => ['PERAWAT', 'DOKTER', 'APOTEKER', 'ADMIN'], 'methods' => ['GET', 'HEAD']],
        '/api/ttv/riwayat'   => ['roles' => ['PERAWAT', 'DOKTER', 'APOTEKER', 'ADMIN'], 'methods' => ['GET', 'HEAD']],
        '/api/ttv/copy-text' => ['roles' => ['PERAWAT', 'DOKTER', 'APOTEKER', 'ADMIN'], 'methods' => ['GET', 'HEAD']],
        '/api/ttv/terakhir'  => ['roles' => ['PERAWAT', 'DOKTER', 'ADMISI'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 2A: PERAWAT ---
        '/perawat/api'  => ['roles' => ['PERAWAT'], 'methods' => ['GET', 'HEAD', 'POST']],
        '/perawat'      => ['roles' => ['PERAWAT'], 'methods' => ['GET', 'HEAD']],
        '/poli/perawat' => ['roles' => ['PERAWAT'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 2B: DOKTER ---
        '/dokter/api'  => ['roles' => ['DOKTER'], 'methods' => ['GET', 'HEAD', 'POST']],
        '/dokter'      => ['roles' => ['DOKTER'], 'methods' => ['GET', 'HEAD']],
        '/poli/dokter' => ['roles' => ['DOKTER'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 2C: APOTEKER ---
        '/farmasi/api' => ['roles' => ['APOTEKER'], 'methods' => ['GET', 'HEAD', 'POST']],
        '/farmasi'     => ['roles' => ['APOTEKER'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 2: ADMIN_KFT ---
        '/master-klinis/kft/api' => ['roles' => ['ADMIN_KFT'], 'methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE']],
        '/master-klinis/kft'     => ['roles' => ['ADMIN_KFT'], 'methods' => ['GET', 'HEAD']],

        // --- Titik 2: ADMIN_TARIF ---
        '/master-klinis/tarif/api' => ['roles' => ['ADMIN_TARIF'], 'methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH']],
        '/master-klinis/tarif'     => ['roles' => ['ADMIN_TARIF'], 'methods' => ['GET', 'HEAD']],
    ];

    /**
     * Aturan berbasis regex untuk rute dinamis di tengah path.
     *
     * @var array<string, array{roles: list<string>, methods: list<string>}>
     */
    public const REGEX_ROUTE_RULES = [
        '#^/api/loket/\d+/(panggil-ulang|lewat|selesai)$#' => [
            'roles'   => ['ADMISI'],
            'methods' => ['PATCH'],
        ],
    ];

    /**
     * Daftar menu sidebar terpusat per role (dipakai app/Views/layouts/admin.php).
     *
     * @return list<array<string, mixed>>
     */
    public static function navItemsFor(string $kodeRole): array
    {
        return match (strtoupper(trim($kodeRole))) {
            'ADMIN' => [
                ['type' => 'link', 'key' => 'dashboard', 'label' => 'Dashboard Admin', 'url' => 'admin/dashboard', 'icon' => 'grid'],
                ['type' => 'link', 'key' => 'laporan', 'label' => 'Riwayat & Laporan', 'url' => 'laporan', 'icon' => 'file'],
                [
                    'type'     => 'group',
                    'key'      => 'master_group',
                    'label'    => 'Data Master',
                    'icon'     => 'database',
                    'openKeys' => ['poliklinik', 'dokter', 'penjamin', 'loket', 'jadwal', 'kuota'],
                    'children' => [
                        ['key' => 'poliklinik', 'label' => 'Master Poliklinik', 'url' => 'admin/master/poliklinik'],
                        ['key' => 'dokter', 'label' => 'Master Dokter', 'url' => 'admin/master/dokter'],
                        ['key' => 'penjamin', 'label' => 'Master Penjamin', 'url' => 'admin/master/penjamin'],
                        ['key' => 'loket', 'label' => 'Master Loket', 'url' => 'admin/master/loket'],
                        ['key' => 'jadwal', 'label' => 'Jadwal Dokter', 'url' => 'admin/jadwal-dokter'],
                        ['key' => 'kuota', 'label' => 'Kuota Harian', 'url' => 'admin/kuota-harian'],
                    ],
                ],
                ['type' => 'section', 'label' => 'Sistem & Akses'],
                ['type' => 'link', 'key' => 'monitoring', 'label' => 'Monitoring Log', 'url' => 'admin/monitoring', 'icon' => 'activity'],
                ['type' => 'link', 'key' => 'configs', 'label' => 'Konfigurasi Multi-RS', 'url' => 'admin/configs', 'icon' => 'settings'],
                ['type' => 'link', 'key' => 'users', 'label' => 'Users & Roles', 'url' => 'admin/users', 'icon' => 'user'],
                ['type' => 'link', 'key' => 'admin_pasien', 'label' => 'Data Pasien', 'url' => 'admin/pasien', 'icon' => 'users'],
                ['type' => 'link', 'key' => 'user_klinis_mapping', 'label' => 'Mapping Akun Nakes', 'url' => 'admin/user-klinis-mapping', 'icon' => 'user_plus'],
                ['type' => 'link', 'key' => 'klinis_sla', 'label' => 'Dashboard SLA Klinis', 'url' => 'admin/klinis-sla', 'icon' => 'clock'],
                ['type' => 'link', 'key' => 'kartu_stok', 'label' => 'Kartu Stok FEFO', 'url' => 'admin/kartu-stok', 'icon' => 'table'],
                ['type' => 'link', 'key' => 'billing_staging', 'label' => 'Billing Staging', 'url' => 'admin/billing-staging', 'icon' => 'dollar'],
                ['type' => 'link', 'key' => 'bridging_outbox', 'label' => 'Bridging Outbox FIFO', 'url' => 'admin/bridging-outbox', 'icon' => 'activity'],
                ['type' => 'link', 'key' => 'riwayat_ttv', 'label' => 'Riwayat TTV', 'url' => 'riwayat-ttv', 'icon' => 'pulse'],
            ],
            'ADMISI' => [
                ['type' => 'section', 'label' => 'Operasional Admisi'],
                ['type' => 'link', 'key' => 'admisi', 'label' => 'Meja Admisi & Eskalasi', 'url' => 'admisi', 'icon' => 'edit'],
                ['type' => 'link', 'key' => 'pasien', 'label' => 'Manajemen Pasien', 'url' => 'pasien', 'icon' => 'users'],
                ['type' => 'link', 'key' => 'display_tv', 'label' => 'Display TV Lobi', 'url' => 'display-tv', 'icon' => 'tv', 'new_tab' => true],
            ],
            'APM_KIOSK' => [
                ['type' => 'section', 'label' => 'Kios APM & Tiket'],
                ['type' => 'link', 'key' => 'apm', 'label' => 'Kios APM 4-Langkah', 'url' => 'apm', 'icon' => 'tablet'],
                ['type' => 'link', 'key' => 'tiket', 'label' => 'Ambil Tiket Loket', 'url' => 'antrean-tiket', 'icon' => 'ticket'],
                ['type' => 'link', 'key' => 'display_tv', 'label' => 'Display TV Lobi', 'url' => 'display-tv', 'icon' => 'tv', 'new_tab' => true],
            ],
            'PASIEN' => [
                ['type' => 'link', 'key' => 'dashboard', 'label' => 'Dashboard Pasien', 'url' => 'e-pasien/dashboard', 'icon' => 'grid'],
                ['type' => 'section', 'label' => 'Portal E-Pasien'],
                ['type' => 'link', 'key' => 'portal', 'label' => 'Daftar Poli Daring', 'url' => 'e-pasien', 'icon' => 'calendar'],
                ['type' => 'link', 'key' => 'portal_status', 'label' => 'Cek Status & Batal', 'url' => 'e-pasien/status', 'icon' => 'search'],
                ['type' => 'link', 'key' => 'ganti_password', 'label' => 'Ganti Kata Sandi', 'url' => 'akun/ganti-password', 'icon' => 'settings'],
            ],
            'PERAWAT' => [
                ['type' => 'section', 'label' => 'Nurse Station'],
                ['type' => 'link', 'key' => 'nurse_station', 'label' => 'Antrean & TTV Poli', 'url' => 'perawat', 'icon' => 'pulse'],
                ['type' => 'link', 'key' => 'riwayat_ttv', 'label' => 'Riwayat TTV', 'url' => 'riwayat-ttv', 'icon' => 'clipboard'],
                ['type' => 'link', 'key' => 'display_poli', 'label' => 'Display TV Poli', 'url' => 'display-poli', 'icon' => 'tv', 'new_tab' => true],
            ],
            'DOKTER' => [
                ['type' => 'section', 'label' => 'Poliklinik Dokter'],
                ['type' => 'link', 'key' => 'doctor_workspace', 'label' => 'Workspace SOAP & Resep', 'url' => 'dokter', 'icon' => 'doc_plus'],
                ['type' => 'link', 'key' => 'riwayat_ttv', 'label' => 'Riwayat TTV', 'url' => 'riwayat-ttv', 'icon' => 'pulse'],
            ],
            'APOTEKER' => [
                ['type' => 'section', 'label' => 'Instalasi Farmasi'],
                ['type' => 'link', 'key' => 'pharmacy_dispense', 'label' => 'Telaah & Dispensing FEFO', 'url' => 'farmasi', 'icon' => 'pill'],
                ['type' => 'link', 'key' => 'riwayat_ttv', 'label' => 'Riwayat TTV', 'url' => 'riwayat-ttv', 'icon' => 'pulse'],
            ],
            'PENUNJANG_MEDIS' => [
                ['type' => 'section', 'label' => 'Penunjang Medis'],
                ['type' => 'link', 'key' => 'penunjang_queue', 'label' => 'Lab, Radiologi & Rehab', 'url' => 'penunjang', 'icon' => 'activity'],
            ],
            'ADMIN_KFT' => [
                ['type' => 'section', 'label' => 'Master KFT & CDSS'],
                ['type' => 'link', 'key' => 'kft_obat', 'label' => 'Master Obat & BHP', 'url' => 'master-klinis/kft/obat', 'icon' => 'pill_single'],
                ['type' => 'link', 'key' => 'kft_zat_aktif', 'label' => 'Zat Aktif & Alergi Silang', 'url' => 'master-klinis/kft/zat-aktif', 'icon' => 'minus_circle'],
                ['type' => 'link', 'key' => 'kft_aturan_dosis', 'label' => 'Aturan Dosis CDSS', 'url' => 'master-klinis/kft/aturan-dosis', 'icon' => 'book'],
                ['type' => 'link', 'key' => 'kft_interaksi', 'label' => 'Interaksi Obat KFT', 'url' => 'master-klinis/kft/interaksi', 'icon' => 'alert'],
                ['type' => 'link', 'key' => 'kft_batch', 'label' => 'Batch Stok FEFO', 'url' => 'master-klinis/kft/batch', 'icon' => 'table'],
            ],
            'ADMIN_TARIF' => [
                ['type' => 'section', 'label' => 'Master Tarif & Koding'],
                ['type' => 'link', 'key' => 'tarif_layanan', 'label' => 'Master Tarif Layanan', 'url' => 'master-klinis/tarif/layanan', 'icon' => 'dollar'],
                ['type' => 'link', 'key' => 'tarif_icd10', 'label' => 'Master ICD-10 (IM)', 'url' => 'master-klinis/tarif/icd10', 'icon' => 'search'],
                ['type' => 'link', 'key' => 'tarif_icd9cm', 'label' => 'Master ICD-9-CM (IM)', 'url' => 'master-klinis/tarif/icd9cm', 'icon' => 'file_simple'],
                ['type' => 'link', 'key' => 'tarif_ttv', 'label' => 'Referensi TTV Usia', 'url' => 'master-klinis/tarif/referensi-ttv', 'icon' => 'pulse'],
            ],
            default => [],
        };
    }

    public static function landingPathFor(string $kodeRole): string
    {
        return self::LANDING_BY_ROLE[strtoupper(trim($kodeRole))] ?? '/login';
    }

    /**
     * Normalisasi path URI agar kebal terhadap awalan /index.php, spasi, duplikasi slash, dan trailing slash.
     */
    public static function normalizePath(string $rawPath): string
    {
        $path = '/' . ltrim(trim($rawPath), '/');
        if ($path === '/index.php') {
            return '/';
        }
        if (str_starts_with($path, '/index.php/')) {
            $path = substr($path, strlen('/index.php'));
        }
        $path = preg_replace('#/+#', '/', $path) ?? '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    /**
     * Cari rule dengan regex dinamis terlebih dahulu, lalu prefix terpanjang yang cocok.
     *
     * @return array{prefix: string, roles: list<string>, methods: list<string>}|null
     */
    public static function matchRule(string $normalizedPath): ?array
    {
        foreach (self::REGEX_ROUTE_RULES as $pattern => $rule) {
            if (preg_match($pattern, $normalizedPath) === 1) {
                return [
                    'prefix'  => $pattern,
                    'roles'   => $rule['roles'],
                    'methods' => $rule['methods'],
                ];
            }
        }

        $rules = self::ROUTE_RULES;
        uksort($rules, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($rules as $prefix => $rule) {
            if ($normalizedPath === $prefix || str_starts_with($normalizedPath, $prefix . '/')) {
                return [
                    'prefix'  => $prefix,
                    'roles'   => $rule['roles'],
                    'methods' => $rule['methods'],
                ];
            }
        }

        return null;
    }

    public static function isNewTabExempt(string $method, string $normalizedPath, string $kodeRole): bool
    {
        if (! in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return false;
        }
        $role = strtoupper(trim($kodeRole));
        foreach (self::NEW_TAB_EXEMPT_READ_PATHS as $prefix => $allowedRoles) {
            if (
                ($normalizedPath === $prefix || str_starts_with($normalizedPath, $prefix . '/'))
                && in_array($role, $allowedRoles, true)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Daftar prefix path yang dikecualikan dari tab_guard untuk role tertentu.
     *
     * @return list<string>
     */
    public static function newTabExemptPrefixesFor(string $kodeRole): array
    {
        $role     = strtoupper(trim($kodeRole));
        $prefixes = [];
        foreach (self::NEW_TAB_EXEMPT_READ_PATHS as $prefix => $roles) {
            if (in_array($role, $roles, true)) {
                $prefixes[] = $prefix;
            }
        }

        return $prefixes;
    }
}
