<?php

namespace App\Controllers\Klinis;

use App\Controllers\BaseController;
use App\Models\PoliklinikModel;
use App\Models\SystemConfigModel;

class NurseStationController extends BaseController
{
    public function index(): string
    {
        $user     = session()->get('user') ?? [];
        $namaPoli = 'Poliklinik';
        if (! empty($user['id'])) {
            $row = \Config\Database::connect()->table('user_klinis_mapping m')
                ->select('p.nama_poli')
                ->join('poliklinik p', 'p.id = m.poliklinik_id', 'inner')
                ->where(['m.user_id' => (int) $user['id'], 'm.is_active' => true])
                ->get()
                ->getRowArray();
            if ($row && ! empty($row['nama_poli'])) {
                $namaPoli = (string) $row['nama_poli'];
            }
        }

        return view('klinis/perawat/index', [
            'title'       => "Nurse Station — {$namaPoli}",
            'currentUser' => $user,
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
