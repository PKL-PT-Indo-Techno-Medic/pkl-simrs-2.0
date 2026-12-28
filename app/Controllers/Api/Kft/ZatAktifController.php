<?php

namespace App\Controllers\Api\Kft;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterZatAktifModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class ZatAktifController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterZatAktifModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw      = $this->getPayload();
        $verified = array_key_exists('verified_by_kft', $raw) && $this->toBool($raw['verified_by_kft']);
        $data     = [
            'nama_zat'               => trim((string) ($raw['nama_zat'] ?? '')),
            'kode_atc'               => strtoupper(trim((string) ($raw['kode_atc'] ?? ''))) ?: null,
            'kelompok_alergi_silang' => strtoupper(trim((string) ($raw['kelompok_alergi_silang'] ?? ''))) ?: null,
            'kategori_hamil'         => strtoupper(trim((string) ($raw['kategori_hamil'] ?? ''))) ?: null,
            'kategori_menyusui'      => strtoupper(trim((string) ($raw['kategori_menyusui'] ?? ''))) ?: null,
            'verified_by_kft'        => $verified,
            'verified_by_user_id'    => $verified ? (int) (session()->get('user_id') ?? 0) ?: null : null,
            'updated_at'             => date('Y-m-d H:i:s'),
        ];

        $validation = Services::validation();
        $validation->setRules([
            'nama_zat'               => 'required|max_length[150]|is_unique[master_zat_aktif.nama_zat]',
            'kode_atc'               => 'permit_empty|max_length[15]',
            'kelompok_alergi_silang' => 'permit_empty|max_length[100]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi zat aktif gagal.', 422, $validation->getErrors());
        }

        $model = new MasterZatAktifModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Zat aktif berhasil ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterZatAktifModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data zat aktif tidak ditemukan.', 404);
        }

        $raw      = $this->getPayload();
        $verified = array_key_exists('verified_by_kft', $raw)
            ? $this->toBool($raw['verified_by_kft'])
            : $this->toBool($existing['verified_by_kft']);
        $data     = [
            'nama_zat'               => trim((string) ($raw['nama_zat'] ?? $existing['nama_zat'])),
            'kode_atc'               => array_key_exists('kode_atc', $raw) ? (strtoupper(trim((string) $raw['kode_atc'])) ?: null) : $existing['kode_atc'],
            'kelompok_alergi_silang' => array_key_exists('kelompok_alergi_silang', $raw) ? (strtoupper(trim((string) $raw['kelompok_alergi_silang'])) ?: null) : $existing['kelompok_alergi_silang'],
            'kategori_hamil'         => array_key_exists('kategori_hamil', $raw) ? (strtoupper(trim((string) $raw['kategori_hamil'])) ?: null) : $existing['kategori_hamil'],
            'kategori_menyusui'      => array_key_exists('kategori_menyusui', $raw) ? (strtoupper(trim((string) $raw['kategori_menyusui'])) ?: null) : $existing['kategori_menyusui'],
            'verified_by_kft'        => $verified,
            'verified_by_user_id'    => $verified ? (int) (session()->get('user_id') ?? 0) ?: null : null,
            'updated_at'             => date('Y-m-d H:i:s'),
        ];

        $validation = Services::validation();
        $validation->setRules([
            'nama_zat' => "required|max_length[150]|is_unique[master_zat_aktif.nama_zat,zat_aktif_id,{$id}]",
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi zat aktif gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess(['message' => 'Zat aktif berhasil diperbarui.', 'data' => $model->find($id)]);
    }

    public function verify(int $id): ResponseInterface
    {
        $model    = new MasterZatAktifModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data zat aktif tidak ditemukan.', 404);
        }

        $next = ! $this->toBool($existing['verified_by_kft']);
        $model->update($id, [
            'verified_by_kft'     => $next,
            'verified_by_user_id' => $next ? (int) (session()->get('user_id') ?? 0) ?: null : null,
            'updated_at'          => date('Y-m-d H:i:s'),
        ]);

        return $this->jsonSuccess(['message' => 'Status verifikasi KFT diperbarui.', 'data' => $model->find($id)]);
    }
}
