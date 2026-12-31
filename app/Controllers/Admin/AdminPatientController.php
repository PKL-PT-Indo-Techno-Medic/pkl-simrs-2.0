<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class AdminPatientController extends BaseController
{
    public function index(): string
    {
        return view('admin/pasien', [
            'title'       => 'Manajemen Data Pasien (Anti-Delete PMK 24/2022)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'admin_pasien',
        ]);
    }
}
