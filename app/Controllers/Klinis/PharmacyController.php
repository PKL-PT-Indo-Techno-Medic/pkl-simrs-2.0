<?php

namespace App\Controllers\Klinis;

use App\Controllers\BaseController;
use App\Models\SystemConfigModel;
use App\Services\PharmacyDispensingService;

class PharmacyController extends BaseController
{
    public function index(): string
    {
        return view('klinis/farmasi/index', [
            'title'       => 'Workspace Farmasi & Dispensing FEFO',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'pharmacy_dispense',
        ]);
    }

    public function printEtiket(int $resepId): string
    {
        $det = (new PharmacyDispensingService())->getDetail($resepId);
        $cfg = new SystemConfigModel();

        return view('cetak/etiket_obat', [
            'rsNama'     => $cfg->getValue('rs_nama_kop', $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah')),
            'dispensing' => $det['data']['dispensing'] ?? null,
            'items'      => $det['data']['items'] ?? [],
            'details'    => $det['data']['details'] ?? [],
        ]);
    }

    public function printSalinanResep(int $resepId): string
    {
        $det = (new PharmacyDispensingService())->getDetail($resepId);
        $cfg = new SystemConfigModel();

        return view('cetak/salinan_resep_a5', [
            'rsNama'     => $cfg->getValue('rs_nama_kop', $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah')),
            'dispensing' => $det['data']['dispensing'] ?? null,
            'items'      => $det['data']['items'] ?? [],
            'details'    => $det['data']['details'] ?? [],
        ]);
    }
}
