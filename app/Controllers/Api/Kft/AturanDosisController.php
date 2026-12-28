<?php

namespace App\Controllers\Api\Kft;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterAturanDosisModel;
use CodeIgniter\HTTP\ResponseInterface;

class AturanDosisController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterAturanDosisModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $data = [
            'zat_aktif_id'           => (int) ($raw['zat_aktif_id'] ?? 0),
            'usia_min_hari'          => (int) ($raw['usia_min_hari'] ?? 0),
            'usia_max_hari'          => (int) ($raw['usia_max_hari'] ?? 36500),
            'bb_min_kg'              => (float) ($raw['bb_min_kg'] ?? 0),
            'bb_max_kg'              => (float) ($raw['bb_max_kg'] ?? 300),
            'dosis_min_mg_kg_hari'   => isset($raw['dosis_min_mg_kg_hari']) && $raw['dosis_min_mg_kg_hari'] !== '' ? (float) $raw['dosis_min_mg_kg_hari'] : null,
            'dosis_max_mg_kg_hari'   => isset($raw['dosis_max_mg_kg_hari']) && $raw['dosis_max_mg_kg_hari'] !== '' ? (float) $raw['dosis_max_mg_kg_hari'] : null,
            'dosis_max_absolut_hari' => (float) ($raw['dosis_max_absolut_hari'] ?? 0),
            'sumber_referensi'       => trim((string) ($raw['sumber_referensi'] ?? '')) ?: null,
            'versi'                  => trim((string) ($raw['versi'] ?? '')) ?: null,
            'verified_by_kft'        => array_key_exists('verified_by_kft', $raw) ? $this->toBool($raw['verified_by_kft']) : false,
            'updated_at'             => date('Y-m-d H:i:s'),
        ];

        if ($data['zat_aktif_id'] <= 0 || $data['dosis_max_absolut_hari'] <= 0) {
            return $this->jsonError('zat_aktif_id dan dosis_max_absolut_hari (>0) wajib diisi.', 422);
        }

        $model = new MasterAturanDosisModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Aturan dosis CDSS ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterAturanDosisModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Aturan dosis tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $data = [
            'zat_aktif_id'           => (int) ($raw['zat_aktif_id'] ?? $existing['zat_aktif_id']),
            'usia_min_hari'          => (int) ($raw['usia_min_hari'] ?? $existing['usia_min_hari']),
            'usia_max_hari'          => (int) ($raw['usia_max_hari'] ?? $existing['usia_max_hari']),
            'bb_min_kg'              => (float) ($raw['bb_min_kg'] ?? $existing['bb_min_kg']),
            'bb_max_kg'              => (float) ($raw['bb_max_kg'] ?? $existing['bb_max_kg']),
            'dosis_min_mg_kg_hari'   => array_key_exists('dosis_min_mg_kg_hari', $raw) ? ($raw['dosis_min_mg_kg_hari'] !== '' ? (float) $raw['dosis_min_mg_kg_hari'] : null) : $existing['dosis_min_mg_kg_hari'],
            'dosis_max_mg_kg_hari'   => array_key_exists('dosis_max_mg_kg_hari', $raw) ? ($raw['dosis_max_mg_kg_hari'] !== '' ? (float) $raw['dosis_max_mg_kg_hari'] : null) : $existing['dosis_max_mg_kg_hari'],
            'dosis_max_absolut_hari' => (float) ($raw['dosis_max_absolut_hari'] ?? $existing['dosis_max_absolut_hari']),
            'sumber_referensi'       => array_key_exists('sumber_referensi', $raw) ? (trim((string) $raw['sumber_referensi']) ?: null) : $existing['sumber_referensi'],
            'versi'                  => array_key_exists('versi', $raw) ? (trim((string) $raw['versi']) ?: null) : $existing['versi'],
            'verified_by_kft'        => array_key_exists('verified_by_kft', $raw) ? $this->toBool($raw['verified_by_kft']) : $this->toBool($existing['verified_by_kft']),
            'updated_at'             => date('Y-m-d H:i:s'),
        ];

        $model->update($id, $data);

        return $this->jsonSuccess(['message' => 'Aturan dosis CDSS diperbarui.', 'data' => $model->find($id)]);
    }

    public function verify(int $id): ResponseInterface
    {
        $model    = new MasterAturanDosisModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Aturan dosis tidak ditemukan.', 404);
        }

        $next = ! $this->toBool($existing['verified_by_kft']);
        $model->update($id, ['verified_by_kft' => $next, 'updated_at' => date('Y-m-d H:i:s')]);

        return $this->jsonSuccess(['message' => 'Status verifikasi KFT aturan dosis diperbarui.', 'data' => $model->find($id)]);
    }
}
