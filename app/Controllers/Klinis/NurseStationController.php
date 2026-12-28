<?php

namespace App\Controllers\Klinis;

use App\Controllers\BaseController;
use App\Models\PoliklinikModel;
use App\Models\SystemConfigModel;

class NurseStationController extends BaseController
{
    public function index(): string
    {
        return view('klinis/perawat/index', [
            'title'       => 'Nurse Station Poli Umum',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'nurse_station',
        ]);
    }

    public function displayPoli(): string
    {
        $poliRaw = $this->request->getGet('poli_id');
        $poliId  = is_numeric($poliRaw) ? (int) $poliRaw : null;
        $cfg     = new SystemConfigModel();

        return view('klinis/display_poli', [
            'title'       => 'Display TV Antrean Poliklinik',
            'rsNama'      => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
            'poliId'      => $poliId,
            'poliOptions' => (new PoliklinikModel())->getActiveOptions(),
        ]);
    }
}
