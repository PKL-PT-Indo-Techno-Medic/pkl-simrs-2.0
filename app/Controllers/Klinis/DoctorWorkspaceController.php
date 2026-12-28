<?php

namespace App\Controllers\Klinis;

use App\Controllers\BaseController;

class DoctorWorkspaceController extends BaseController
{
    public function index(): string
    {
        return view('klinis/dokter/index', [
            'title'       => 'Workspace Pemeriksaan Dokter & E-Resep',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'doctor_workspace',
        ]);
    }
}
