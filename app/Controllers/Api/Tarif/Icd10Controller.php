<?php

namespace App\Controllers\Api\Tarif;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterIcd10Model;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class Icd10Controller extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterIcd10Model())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $data = [
            'kode_icd10' => strtoupper(trim((string) ($raw['kode_icd10'] ?? ''))),
            'versi_kode' => strtoupper(trim((string) ($raw['versi_kode'] ?? 'ICD10_2010'))),
            'is_im'      => array_key_exists('is_im', $raw) ? $this->toBool($raw['is_im']) : false,
            'nama_en'    => trim((string) ($raw['nama_en'] ?? '')),
            'nama_id'    => trim((string) ($raw['nama_id'] ?? '')),
            'is_active'  => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : true,
        ];

        if ($data['kode_icd10'] === '' || $data['nama_en'] === '' || $data['nama_id'] === '') {
            return $this->jsonError('kode_icd10, nama_en, dan nama_id wajib diisi.', 422);
        }

        $model = new MasterIcd10Model();
        if ($model->where(['kode_icd10' => $data['kode_icd10'], 'versi_kode' => $data['versi_kode']])->first()) {
            return $this->jsonError('Kombinasi kode_icd10 & versi_kode sudah terdaftar.', 409);
        }

        $id = $model->insert($data, true);
        $this->refreshSearchVector((int) $id);

        return $this->jsonSuccess(['message' => 'Kode ICD-10 berhasil ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterIcd10Model();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Kode ICD-10 tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $data = [
            'kode_icd10' => strtoupper(trim((string) ($raw['kode_icd10'] ?? $existing['kode_icd10']))),
            'versi_kode' => strtoupper(trim((string) ($raw['versi_kode'] ?? $existing['versi_kode']))),
            'is_im'      => array_key_exists('is_im', $raw) ? $this->toBool($raw['is_im']) : $this->toBool($existing['is_im']),
            'nama_en'    => trim((string) ($raw['nama_en'] ?? $existing['nama_en'])),
            'nama_id'    => trim((string) ($raw['nama_id'] ?? $existing['nama_id'])),
            'is_active'  => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : $this->toBool($existing['is_active']),
        ];

        $model->update($id, $data);
        $this->refreshSearchVector($id);

        return $this->jsonSuccess(['message' => 'Kode ICD-10 berhasil diperbarui.', 'data' => $model->find($id)]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new MasterIcd10Model();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Kode ICD-10 tidak ditemukan.', 404);
        }

        $model->update($id, ['is_active' => ! $this->toBool($existing['is_active'])]);

        return $this->jsonSuccess(['message' => 'Status kode ICD-10 diubah.', 'data' => $model->find($id)]);
    }

    private function refreshSearchVector(int $id): void
    {
        $db = Database::connect();
        if ($db->DBDriver === 'Postgre') {
            $db->query(
                "UPDATE master_icd10 SET search_vector = to_tsvector('simple', coalesce(kode_icd10,'') || ' ' || coalesce(nama_en,'') || ' ' || coalesce(nama_id,'')) WHERE icd10_id = ?",
                [$id]
            );
        }
    }
}
