<?php

namespace App\Controllers\MasterKlinis;

use App\Controllers\BaseController;
use App\Models\MasterObatModel;
use App\Models\MasterZatAktifModel;

class KftPageController extends BaseController
{
    public function obat(): string
    {
        return view('master_klinis/kft/obat', [
            'title'         => 'Master Obat & BHP (KFT)',
            'currentUser'   => session()->get('user'),
            'activeMenu'    => 'kft_obat',
            'zatAktifList'  => (new MasterZatAktifModel())->getAllOptions(),
        ]);
    }

    public function zatAktif(): string
    {
        return view('master_klinis/kft/zat_aktif', [
            'title'       => 'Master Zat Aktif & Alergi Silang (KFT)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'kft_zat_aktif',
        ]);
    }

    public function aturanDosis(): string
    {
        return view('master_klinis/kft/aturan_dosis', [
            'title'        => 'Master Aturan Dosis CDSS (KFT)',
            'currentUser'  => session()->get('user'),
            'activeMenu'   => 'kft_aturan_dosis',
            'zatAktifList' => (new MasterZatAktifModel())->getAllOptions(),
        ]);
    }

    public function interaksi(): string
    {
        return view('master_klinis/kft/interaksi', [
            'title'        => 'Master Interaksi Obat (KFT)',
            'currentUser'  => session()->get('user'),
            'activeMenu'   => 'kft_interaksi',
            'zatAktifList' => (new MasterZatAktifModel())->getAllOptions(),
        ]);
    }

    public function batch(): string
    {
        return view('master_klinis/kft/batch', [
            'title'       => 'Master Batch Stok FEFO (KFT)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'kft_batch',
            'obatList'    => (new MasterObatModel())->getActiveOptions(),
        ]);
    }
}
