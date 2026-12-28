<?php

namespace App\Controllers\Api\Kft;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterInteraksiObatModel;
use CodeIgniter\HTTP\ResponseInterface;

class InteraksiObatController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterInteraksiObatModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw = $this->getPayload();
        $z1  = (int) ($raw['zat_aktif_a_id'] ?? 0);
        $z2  = (int) ($raw['zat_aktif_b_id'] ?? 0);
        if ($z1 <= 0 || $z2 <= 0 || $z1 === $z2) {
            return $this->jsonError('Pilih 2 zat aktif yang berbeda.', 422);
        }

        $aId = min($z1, $z2);
        $bId = max($z1, $z2);

        $model = new MasterInteraksiObatModel();
        if ($model->where(['zat_aktif_a_id' => $aId, 'zat_aktif_b_id' => $bId])->first()) {
            return $this->jsonError('Pasangan interaksi zat aktif tersebut sudah terdaftar.', 409);
        }

        $data = [
            'zat_aktif_a_id'    => $aId,
            'zat_aktif_b_id'    => $bId,
            'tingkat_keparahan' => strtoupper(trim((string) ($raw['tingkat_keparahan'] ?? 'MODERATE'))),
            'ringkasan_klinis'  => trim((string) ($raw['ringkasan_klinis'] ?? '')),
            'sumber_referensi'  => trim((string) ($raw['sumber_referensi'] ?? '')) ?: null,
            'versi'             => trim((string) ($raw['versi'] ?? '')) ?: null,
            'verified_by_kft'   => array_key_exists('verified_by_kft', $raw) ? $this->toBool($raw['verified_by_kft']) : false,
            'updated_at'        => date('Y-m-d H:i:s'),
        ];

        if (! in_array($data['tingkat_keparahan'], ['MINOR', 'MODERATE', 'MAJOR', 'CONTRAINDICATED'], true) || $data['ringkasan_klinis'] === '') {
            return $this->jsonError('tingkat_keparahan (MINOR/MODERATE/MAJOR/CONTRAINDICATED) dan ringkasan_klinis wajib valid.', 422);
        }

        $id = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Interaksi obat KFT berhasil ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterInteraksiObatModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data interaksi obat tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $data = [
            'tingkat_keparahan' => strtoupper(trim((string) ($raw['tingkat_keparahan'] ?? $existing['tingkat_keparahan']))),
            'ringkasan_klinis'  => trim((string) ($raw['ringkasan_klinis'] ?? $existing['ringkasan_klinis'])),
            'sumber_referensi'  => array_key_exists('sumber_referensi', $raw) ? (trim((string) $raw['sumber_referensi']) ?: null) : $existing['sumber_referensi'],
            'versi'             => array_key_exists('versi', $raw) ? (trim((string) $raw['versi']) ?: null) : $existing['versi'],
            'verified_by_kft'   => array_key_exists('verified_by_kft', $raw) ? $this->toBool($raw['verified_by_kft']) : $this->toBool($existing['verified_by_kft']),
            'updated_at'        => date('Y-m-d H:i:s'),
        ];

        $model->update($id, $data);

        return $this->jsonSuccess(['message' => 'Interaksi obat KFT berhasil diperbarui.', 'data' => $model->find($id)]);
    }

    public function verify(int $id): ResponseInterface
    {
        $model    = new MasterInteraksiObatModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data interaksi obat tidak ditemukan.', 404);
        }

        $next = ! $this->toBool($existing['verified_by_kft']);
        $model->update($id, ['verified_by_kft' => $next, 'updated_at' => date('Y-m-d H:i:s')]);

        return $this->jsonSuccess(['message' => 'Status verifikasi KFT interaksi diperbarui.', 'data' => $model->find($id)]);
    }
}
