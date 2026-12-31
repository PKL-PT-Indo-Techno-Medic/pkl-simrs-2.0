<?php

namespace App\Controllers\Klinis;

use App\Controllers\BaseController;
use App\Models\SystemConfigModel;
use App\Services\Clinical\ClinicalBranchingService;

class PenunjangController extends BaseController
{
    public function index(): string
    {
        return view('klinis/penunjang/index', [
            'title'       => 'Instalasi Penunjang Medis (Lab, Radiologi & Rehab)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'penunjang_queue',
        ]);
    }

    public function printSkdp(int $skdpId)
    {
        $user = session()->get('user') ?? [];
        $skdp = (new ClinicalBranchingService())->getSkdpForPrint($skdpId, $user);
        if (! $skdp && strtoupper((string) ($user['kode_role'] ?? '')) === 'PASIEN') {
            return $this->response->setStatusCode(403)->setBody('Akses ditolak.');
        }
        $cfg  = new SystemConfigModel();

        return view('cetak/skdp_a5', [
            'title'  => 'SKDP ' . ($skdp['no_skdp_lokal'] ?? ''),
            'rsNama' => $cfg->getValue('rs_nama_kop', $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah')),
            'skdp'   => $skdp,
        ]);
    }

    public function printSpri(int $spriId): string
    {
        $spri = (new ClinicalBranchingService())->getSpriForPrint($spriId);
        $cfg  = new SystemConfigModel();

        return view('cetak/spri_a5', [
            'title'  => 'SPRI ' . ($spri['no_spri_lokal'] ?? ''),
            'rsNama' => $cfg->getValue('rs_nama_kop', $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah')),
            'spri'   => $spri,
        ]);
    }
}
