<?php

namespace App\Controllers\Klinis;

use App\Controllers\BaseController;

class ClinicalPlaceholderController extends BaseController
{
    public function nurse(): string
    {
        return view('klinis/placeholder', [
            'title'       => 'Nurse Station Poli Umum',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'nurse_station',
            'moduleCode'  => 'Modul 2A - Nurse Station (Langkah 2 / S2)',
            'description' => 'Antrean pasien CHECKED_IN, input TTV berbasis ambang usia, konfirmasi alergi eksplisit, status hamil/menyusui, dan jalur eskalasi IGD akan aktif pada Langkah 2.',
        ]);
    }

    public function doctor(): string
    {
        return view('klinis/placeholder', [
            'title'       => 'Workspace Dokter Poliklinik',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'doctor_workspace',
            'moduleCode'  => 'Modul 2B - Pemeriksaan Dokter (Langkah 3 / S3)',
            'description' => 'Single-Page Workspace SOAP, diagnosa ICD-10 (IM), tindakan + ICD-9-CM, BHP, e-resep dengan CDSS, serta penguncian RME + addendum akan aktif pada Langkah 3.',
        ]);
    }

    public function pharmacy(): string
    {
        return view('klinis/placeholder', [
            'title'       => 'Instalasi Farmasi & Dispensing FEFO',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'pharmacy_dispense',
            'moduleCode'  => 'Modul 2C - Farmasi & FEFO (Langkah 4 / S4)',
            'description' => 'Telaah 3 aspek (Task 6), klarifikasi resep ke dokter, reservasi batch FEFO TTL 4 jam, obat siap (Task 7), serah + KIE, dan retur akan aktif pada Langkah 4.',
        ]);
    }
}
