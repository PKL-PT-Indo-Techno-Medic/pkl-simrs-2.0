<?php

namespace App\Controllers;

use App\Models\AntreanLoketModel;
use App\Models\DokterModel;
use App\Models\JadwalDokterModel;
use App\Models\KuotaHarianModel;
use App\Models\LoketAdmisiModel;
use App\Models\PasienModel;
use App\Models\PenjaminModel;
use App\Models\PoliklinikModel;
use App\Models\SystemConfigModel;
use App\Models\UserModel;

class DashboardController extends BaseController
{
    public function index()
    {
        $user           = session()->get('user');
        $stats          = [];
        $recentPatients = [];

        $role = strtoupper((string) ($user['kode_role'] ?? ''));

        if ($role === 'ADMIN') {
            $stats = [
                'pasien'         => (new PasienModel())->where('status_pasien', 'AKTIF')->countAllResults(),
                'jadwal_dokter'  => (new JadwalDokterModel())->where('status_aktif', true)->countAllResults(),
                'kuota_buka'     => (new KuotaHarianModel())->where('tgl_periksa >=', date('Y-m-d'))->where('status_kuota', 'BUKA')->countAllResults(),
                'poliklinik'     => (new PoliklinikModel())->where('status_aktif', true)->countAllResults(),
                'dokter'         => (new DokterModel())->where('status_aktif', true)->countAllResults(),
                'penjamin'       => (new PenjaminModel())->countAllResults(),
                'loket'          => (new LoketAdmisiModel())->where('status_buka', true)->countAllResults(),
                'users'          => (new UserModel())->where('status_aktif', true)->countAllResults(),
                'system_configs' => (new SystemConfigModel())->countAllResults(),
                'antrean_hari'   => (new AntreanLoketModel())->where('tgl_antrean', date('Y-m-d'))->countAllResults(),
            ];
            $recentPatients = (new PasienModel())->getPaginatedList(['page' => 1, 'per_page' => 5])['data'] ?? [];
        } elseif ($role === 'ADMISI') {
            $stats = [
                'pasien'       => (new PasienModel())->where('status_pasien', 'AKTIF')->countAllResults(),
                'antrean_hari' => (new AntreanLoketModel())->where('tgl_antrean', date('Y-m-d'))->countAllResults(),
                'kuota_buka'   => (new KuotaHarianModel())->where('tgl_periksa >=', date('Y-m-d'))->where('status_kuota', 'BUKA')->countAllResults(),
            ];
            $recentPatients = (new PasienModel())->getPaginatedList(['page' => 1, 'per_page' => 5])['data'] ?? [];
        }

        $extra = [];
        if ($role === 'PASIEN') {
            $windowMeta       = (new \App\Services\QuotaRollingService())->getBookingWindowMeta();
            $pasienId         = (int) ($user['pasien_id'] ?? 0);
            $statusVerifikasi = ($pasienId > 0 && ! (new \App\Services\PatientSelfService())->isVerifiedAtLoket($pasienId))
                ? 'BELUM_VERIFIKASI_LOKET'
                : 'TERVERIFIKASI_LOKET';
            $extra = [
                'todayDate'        => $windowMeta['today_date'],
                'tomorrowDate'     => $windowMeta['tomorrow_date'],
                'maxBookingDays'   => $windowMeta['max_booking_days'],
                'statusVerifikasi' => $statusVerifikasi,
            ];
        }

        return view('dashboard/index', array_merge([
            'title'          => 'Dashboard',
            'currentUser'    => $user,
            'stats'          => $stats,
            'recentPatients' => $recentPatients,
            'activeMenu'     => 'dashboard',
        ], $extra));
    }
}
