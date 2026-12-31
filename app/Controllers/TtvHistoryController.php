<?php

namespace App\Controllers;

use Config\Database;

class TtvHistoryController extends BaseController
{
    public function index()
    {
        $db    = Database::connect();
        $units = $db->table('poliklinik')
            ->select('nama_poli')
            ->where('status_aktif', true)
            ->orderBy('nama_poli', 'ASC')
            ->get()
            ->getResultArray();

        return view('klinis/riwayat_ttv', [
            'title'       => 'Riwayat TTV Pasien',
            'activeMenu'  => 'riwayat_ttv',
            'currentUser' => session()->get('user') ?? [],
            'units'       => $units,
        ]);
    }
}
