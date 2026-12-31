<?php

namespace App\Controllers;

use App\Services\PatientSelfService;
use Config\Services;

class PublicPatientRegisterController extends BaseController
{
    public function index()
    {
        if (session()->get('logged_in') === true && session()->get('user')) {
            return redirect()->to(\Config\AccessPolicy::landingPathFor((string) (session()->get('kode_role') ?? '')));
        }

        return view('auth/daftar_pasien', [
            'title' => 'Aktivasi & Pendaftaran Mandiri Pasien',
        ]);
    }

    public function activate()
    {
        if ($limited = $this->checkRateLimit('activate')) {
            return $limited;
        }

        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = (new PatientSelfService())->activateExistingPatient($body, $this->request->getIPAddress());

            return $this->response->setStatusCode(201)->setJSON([
                'status'  => 'success',
                'message' => 'Aktivasi akun portal berhasil. Silakan login memakai username dan kata sandi Anda.',
                'data'    => $res,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function preRegister()
    {
        if ($limited = $this->checkRateLimit('prereg')) {
            return $limited;
        }

        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = (new PatientSelfService())->preRegisterNewPatient($body, $this->request->getIPAddress());

            return $this->response->setStatusCode(201)->setJSON([
                'status'  => 'success',
                'message' => 'Pra-registrasi berhasil! No. RM Anda: ' . $res['no_rm'] . '. Silakan login dan bawa KTP saat verifikasi kunjungan pertama di loket.',
                'data'    => $res,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function checkRateLimit(string $bucket)
    {
        $throttler = Services::throttler();
        $key       = md5('pub_pasien_' . $bucket . '_' . $this->request->getIPAddress());
        if ($throttler->check($key, 5, MINUTE) === false) {
            return $this->response->setStatusCode(429)->setJSON([
                'status'  => 'error',
                'message' => 'Terlalu banyak percobaan. Silakan tunggu 1 menit lalu coba kembali.',
            ]);
        }

        return null;
    }
}
