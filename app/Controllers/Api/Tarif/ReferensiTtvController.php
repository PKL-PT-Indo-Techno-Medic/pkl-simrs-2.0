<?php

namespace App\Controllers\Api\Tarif;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterReferensiTtvModel;
use CodeIgniter\HTTP\ResponseInterface;

class ReferensiTtvController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterReferensiTtvModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $data = [
            'parameter'     => strtoupper(trim((string) ($raw['parameter'] ?? ''))),
            'usia_min_hari' => (int) ($raw['usia_min_hari'] ?? 0),
            'usia_max_hari' => (int) ($raw['usia_max_hari'] ?? 36500),
            'kritis_rendah' => isset($raw['kritis_rendah']) && $raw['kritis_rendah'] !== '' ? (float) $raw['kritis_rendah'] : null,
            'normal_min'    => (float) ($raw['normal_min'] ?? 0),
            'normal_max'    => (float) ($raw['normal_max'] ?? 0),
            'kritis_tinggi' => isset($raw['kritis_tinggi']) && $raw['kritis_tinggi'] !== '' ? (float) $raw['kritis_tinggi'] : null,
            'satuan'        => trim((string) ($raw['satuan'] ?? '')),
            'status_aktif'  => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : true,
        ];

        if (! in_array($data['parameter'], ['SISTOL', 'DIASTOL', 'NADI', 'SUHU', 'RR', 'SPO2'], true) || $data['satuan'] === '') {
            return $this->jsonError('parameter (SISTOL/DIASTOL/NADI/SUHU/RR/SPO2) dan satuan wajib diisi.', 422);
        }

        $model = new MasterReferensiTtvModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Referensi TTV ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterReferensiTtvModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Referensi TTV tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $data = [
            'parameter'     => strtoupper(trim((string) ($raw['parameter'] ?? $existing['parameter']))),
            'usia_min_hari' => (int) ($raw['usia_min_hari'] ?? $existing['usia_min_hari']),
            'usia_max_hari' => (int) ($raw['usia_max_hari'] ?? $existing['usia_max_hari']),
            'kritis_rendah' => array_key_exists('kritis_rendah', $raw) ? ($raw['kritis_rendah'] !== '' ? (float) $raw['kritis_rendah'] : null) : $existing['kritis_rendah'],
            'normal_min'    => (float) ($raw['normal_min'] ?? $existing['normal_min']),
            'normal_max'    => (float) ($raw['normal_max'] ?? $existing['normal_max']),
            'kritis_tinggi' => array_key_exists('kritis_tinggi', $raw) ? ($raw['kritis_tinggi'] !== '' ? (float) $raw['kritis_tinggi'] : null) : $existing['kritis_tinggi'],
            'satuan'        => trim((string) ($raw['satuan'] ?? $existing['satuan'])),
            'status_aktif'  => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : $this->toBool($existing['status_aktif']),
        ];

        $model->update($id, $data);

        return $this->jsonSuccess(['message' => 'Referensi TTV diperbarui.', 'data' => $model->find($id)]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new MasterReferensiTtvModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Referensi TTV tidak ditemukan.', 404);
        }

        $model->update($id, ['status_aktif' => ! $this->toBool($existing['status_aktif'])]);

        return $this->jsonSuccess(['message' => 'Status referensi TTV diubah.', 'data' => $model->find($id)]);
    }
}
