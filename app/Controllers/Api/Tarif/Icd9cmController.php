<?php

namespace App\Controllers\Api\Tarif;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterIcd9cmModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class Icd9cmController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterIcd9cmModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $data = [
            'kode_icd9'  => strtoupper(trim((string) ($raw['kode_icd9'] ?? ''))),
            'versi_kode' => strtoupper(trim((string) ($raw['versi_kode'] ?? 'ICD9_2010'))),
            'is_im'      => array_key_exists('is_im', $raw) ? $this->toBool($raw['is_im']) : false,
            'deskripsi'  => trim((string) ($raw['deskripsi'] ?? '')),
            'is_active'  => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : true,
        ];

        if ($data['kode_icd9'] === '' || $data['deskripsi'] === '') {
            return $this->jsonError('kode_icd9 dan deskripsi wajib diisi.', 422);
        }

        $model = new MasterIcd9cmModel();
        if ($model->where(['kode_icd9' => $data['kode_icd9'], 'versi_kode' => $data['versi_kode']])->first()) {
            return $this->jsonError('Kombinasi kode_icd9 & versi_kode sudah terdaftar.', 409);
        }

        $id = $model->insert($data, true);
        $this->refreshSearchVector((int) $id);

        return $this->jsonSuccess(['message' => 'Kode ICD-9-CM berhasil ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterIcd9cmModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Kode ICD-9-CM tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $data = [
            'kode_icd9'  => strtoupper(trim((string) ($raw['kode_icd9'] ?? $existing['kode_icd9']))),
            'versi_kode' => strtoupper(trim((string) ($raw['versi_kode'] ?? $existing['versi_kode']))),
            'is_im'      => array_key_exists('is_im', $raw) ? $this->toBool($raw['is_im']) : $this->toBool($existing['is_im']),
            'deskripsi'  => trim((string) ($raw['deskripsi'] ?? $existing['deskripsi'])),
            'is_active'  => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : $this->toBool($existing['is_active']),
        ];

        $model->update($id, $data);
        $this->refreshSearchVector($id);

        return $this->jsonSuccess(['message' => 'Kode ICD-9-CM berhasil diperbarui.', 'data' => $model->find($id)]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new MasterIcd9cmModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Kode ICD-9-CM tidak ditemukan.', 404);
        }

        $model->update($id, ['is_active' => ! $this->toBool($existing['is_active'])]);

        return $this->jsonSuccess(['message' => 'Status kode ICD-9-CM diubah.', 'data' => $model->find($id)]);
    }

    private function refreshSearchVector(int $id): void
    {
        $db = Database::connect();
        if ($db->DBDriver === 'Postgre') {
            $db->query(
                "UPDATE master_icd9cm SET search_vector = to_tsvector('simple', coalesce(kode_icd9,'') || ' ' || coalesce(deskripsi,'')) WHERE icd9_id = ?",
                [$id]
            );
        }
    }
}
