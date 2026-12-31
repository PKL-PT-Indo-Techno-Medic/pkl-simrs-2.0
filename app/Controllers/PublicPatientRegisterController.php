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

    public function forgotForm()
    {
        if (session()->get('logged_in') === true && session()->get('user')) {
            return redirect()->to(\Config\AccessPolicy::landingPathFor((string) (session()->get('kode_role') ?? '')));
        }

        return view('auth/lupa_password', [
            'title' => 'Lupa Kata Sandi Pasien (OTP Mandiri)',
        ]);
    }

    public function requestOtp()
    {
        if ($limited = $this->checkRateLimit('otp_req')) {
            return $limited;
        }

        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = (new \App\Services\AccountSecurityService())->requestPatientOtpReset($body, $this->request->getIPAddress());

            return $this->response->setStatusCode(200)->setJSON([
                'status'  => 'success',
                'message' => 'Kode OTP 6 digit telah diterbitkan untuk nomor ' . $res['tujuan_masked'] . ' (berlaku 5 menit).',
                'data'    => $res,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function confirmOtp()
    {
        if ($limited = $this->checkRateLimit('otp_cfm')) {
            return $limited;
        }

        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = (new \App\Services\AccountSecurityService())->confirmPatientOtpReset($body, $this->request->getIPAddress());

            return $this->response->setStatusCode(200)->setJSON([
                'status'  => 'success',
                'message' => 'Kata sandi baru berhasil disimpan. Silakan login memakai NIK / No. RM / No. BPJS / Username Anda.',
                'data'    => $res,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }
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
