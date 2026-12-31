<?php

namespace App\Controllers;

use App\Models\PenjaminModel;
use App\Models\PoliklinikModel;
use App\Models\SystemConfigModel;
use App\Services\PatientSelfService;
use App\Services\QuotaRollingService;

class PortalController extends BaseController
{
    public function index(): string
    {
        $cfg        = new SystemConfigModel();
        $rollingSvc = new QuotaRollingService();
        $windowMeta = $rollingSvc->getBookingWindowMeta();
        $rollingSvc->ensureRollingWindow($windowMeta['max_booking_days']);

        $user             = session()->get('user') ?? [];
        $role             = strtoupper((string) ($user['kode_role'] ?? ''));
        $pasienId         = (int) ($user['pasien_id'] ?? 0);
        $statusVerifikasi = 'TERVERIFIKASI_LOKET';
        $noRm             = '';

        if ($role === 'PASIEN' && $pasienId > 0) {
            $verified         = (new PatientSelfService())->isVerifiedAtLoket($pasienId);
            $statusVerifikasi = $verified ? 'TERVERIFIKASI_LOKET' : 'BELUM_VERIFIKASI_LOKET';
            $pRow             = \Config\Database::connect()->table('pasien')->select('no_rm')->where('id', $pasienId)->get()->getRowArray();
            $noRm             = (string) ($pRow['no_rm'] ?? '');
        }

        return view('portal/index', [
            'title'            => 'Portal E-Pasien - Pendaftaran Daring',
            'currentUser'      => $user,
            'activeMenu'       => 'portal',
            'rsNama'           => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
            'penjamins'        => (new PenjaminModel())->orderBy('id', 'ASC')->findAll(),
            'polis'            => (new PoliklinikModel())->getActiveOptions(),
            'today'            => $windowMeta['today_date'],
            'todayDate'        => $windowMeta['today_date'],
            'tomorrowDate'     => $windowMeta['tomorrow_date'],
            'maxBookingDays'   => $windowMeta['max_booking_days'],
            'allowH0'          => $windowMeta['allow_h0'],
            'statusVerifikasi' => $statusVerifikasi,
            'noRm'             => $noRm,
        ]);
    }

    public function status(): string
    {
        $cfg = new SystemConfigModel();

        return view('portal/status', [
            'title'       => 'Cek Status & Pembatalan Reservasi',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'portal_status',
            'rsNama'      => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
        ]);
    }
}
