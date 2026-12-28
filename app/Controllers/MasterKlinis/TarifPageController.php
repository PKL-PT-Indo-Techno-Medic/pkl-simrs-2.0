<?php

namespace App\Controllers\MasterKlinis;

use App\Controllers\BaseController;

class TarifPageController extends BaseController
{
    public function layanan(): string
    {
        return view('master_klinis/tarif/layanan', [
            'title'       => 'Master Tarif Layanan',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'tarif_layanan',
        ]);
    }

    public function icd10(): string
    {
        return view('master_klinis/tarif/icd10', [
            'title'       => 'Master ICD-10 (INA-CBG & iDRG IM)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'tarif_icd10',
        ]);
    }

    public function icd9cm(): string
    {
        return view('master_klinis/tarif/icd9cm', [
            'title'       => 'Master ICD-9-CM (Klasifikasi Tindakan)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'tarif_icd9cm',
        ]);
    }

    public function referensiTtv(): string
    {
        return view('master_klinis/tarif/referensi_ttv', [
            'title'       => 'Master Referensi TTV Berbasis Usia',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'tarif_ttv',
        ]);
    }
}
