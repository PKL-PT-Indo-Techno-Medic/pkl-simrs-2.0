<?php

namespace App\Controllers\Api\Admin;

use App\Models\UserKlinisMappingModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class UserKlinisMappingController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new UserKlinisMappingModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $data = [
            'user_id'       => (int) ($raw['user_id'] ?? 0),
            'poliklinik_id' => ! empty($raw['poliklinik_id']) ? (int) $raw['poliklinik_id'] : null,
            'dokter_id'     => ! empty($raw['dokter_id']) ? (int) $raw['dokter_id'] : null,
            'depo_id'       => ! empty($raw['depo_id']) ? (int) $raw['depo_id'] : 1,
            'is_active'     => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : true,
            'created_at'    => date('Y-m-d H:i:s'),
            'updated_at'    => date('Y-m-d H:i:s'),
        ];

        $validation = Services::validation();
        $validation->setRules([
            'user_id' => 'required|is_natural_no_zero|is_unique[user_klinis_mapping.user_id]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi mapping nakes gagal (akun sudah tertaut atau tidak valid).', 422, $validation->getErrors());
        }

        $model = new UserKlinisMappingModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Mapping akun nakes berhasil disimpan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new UserKlinisMappingModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data mapping nakes tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $data = [
            'poliklinik_id' => array_key_exists('poliklinik_id', $raw)
                ? (! empty($raw['poliklinik_id']) ? (int) $raw['poliklinik_id'] : null)
                : $existing['poliklinik_id'],
            'dokter_id'     => array_key_exists('dokter_id', $raw)
                ? (! empty($raw['dokter_id']) ? (int) $raw['dokter_id'] : null)
                : $existing['dokter_id'],
            'depo_id'       => ! empty($raw['depo_id']) ? (int) $raw['depo_id'] : (int) ($existing['depo_id'] ?? 1),
            'is_active'     => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : (bool) $existing['is_active'],
            'updated_at'    => date('Y-m-d H:i:s'),
        ];

        $model->update($id, $data);

        return $this->jsonSuccess(['message' => 'Mapping akun nakes berhasil diperbarui.', 'data' => $model->find($id)]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new UserKlinisMappingModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data mapping nakes tidak ditemukan.', 404);
        }

        $newStatus = ! $this->toBool($existing['is_active']);
        $model->update($id, ['is_active' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')]);

        return $this->jsonSuccess(['message' => 'Status mapping nakes berhasil diubah.', 'data' => $model->find($id)]);
    }
}
