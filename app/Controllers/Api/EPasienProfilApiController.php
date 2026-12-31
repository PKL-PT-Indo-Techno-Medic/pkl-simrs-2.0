<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\PatientSelfService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class EPasienProfilApiController extends BaseAdminApiController
{
    public function show(): ResponseInterface
    {
        $user     = session()->get('user') ?? [];
        $pasienId = (int) ($user['pasien_id'] ?? 0);
        if ($pasienId <= 0) {
            return $this->jsonError('Profil pasien tidak tertaut pada akun ini.', 404);
        }

        $db  = Database::connect();
        $row = $db->table('pasien p')
            ->select('p.id, p.no_rm, p.nama_lengkap, p.tgl_lahir, p.jenis_kelamin, p.no_hp, p.alamat, p.status_pasien, pv.status_verifikasi, pv.general_consent_signed, pv.sumber_daftar')
            ->join('pasien_portal_verifikasi pv', 'pv.pasien_id = p.id', 'left')
            ->where('p.id', $pasienId)
            ->get()->getRowArray();

        if (! $row) {
            return $this->jsonError('Profil pasien tidak ditemukan.', 404);
        }

        return $this->jsonSuccess(['data' => $row]);
    }

    public function update(): ResponseInterface
    {
        $user     = session()->get('user') ?? [];
        $pasienId = (int) ($user['pasien_id'] ?? 0);
        if ($pasienId <= 0) {
            return $this->jsonError('Profil pasien tidak tertaut pada akun ini.', 404);
        }

        try {
            $res = (new PatientSelfService())->patientUpdateOwnContact(
                $pasienId,
                $this->getPayload(),
                (int) ($user['id'] ?? 0),
                $this->request->getIPAddress()
            );

            return $this->jsonSuccess(['message' => 'Kontak profil berhasil diperbarui.', 'data' => $res]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}
