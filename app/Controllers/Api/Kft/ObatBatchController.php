<?php

namespace App\Controllers\Api\Kft;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\ObatStokBatchModel;
use CodeIgniter\HTTP\ResponseInterface;

class ObatBatchController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new ObatStokBatchModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $data = [
            'obat_id'        => (int) ($raw['obat_id'] ?? 0),
            'depo_id'        => (int) ($raw['depo_id'] ?? 1),
            'no_batch'       => strtoupper(trim((string) ($raw['no_batch'] ?? ''))),
            'tgl_kadaluarsa' => trim((string) ($raw['tgl_kadaluarsa'] ?? '')),
            'stok_fisik'     => max(0, (int) ($raw['stok_fisik'] ?? 0)),
            'stok_terkunci'  => 0,
            'updated_at'     => date('Y-m-d H:i:s'),
        ];

        if ($data['obat_id'] <= 0 || $data['no_batch'] === '' || $data['tgl_kadaluarsa'] === '') {
            return $this->jsonError('obat_id, no_batch, dan tgl_kadaluarsa wajib diisi.', 422);
        }

        $model = new ObatStokBatchModel();
        if ($model->where(['obat_id' => $data['obat_id'], 'depo_id' => $data['depo_id'], 'no_batch' => $data['no_batch']])->first()) {
            return $this->jsonError('Nomor batch tersebut sudah terdaftar untuk obat dan depo ini.', 409);
        }

        $id = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Batch stok FEFO berhasil ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new ObatStokBatchModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Batch stok tidak ditemukan.', 404);
        }

        $raw       = $this->getPayload();
        $stokFisik = array_key_exists('stok_fisik', $raw) ? (int) $raw['stok_fisik'] : (int) $existing['stok_fisik'];
        $terkunci  = (int) $existing['stok_terkunci'];

        if ($stokFisik < $terkunci) {
            return $this->jsonError("Stok fisik ({$stokFisik}) tidak boleh lebih kecil dari stok terkunci ({$terkunci}).", 422);
        }

        $model->update($id, [
            'tgl_kadaluarsa' => trim((string) ($raw['tgl_kadaluarsa'] ?? $existing['tgl_kadaluarsa'])),
            'stok_fisik'     => $stokFisik,
            'updated_at'     => date('Y-m-d H:i:s'),
        ]);

        return $this->jsonSuccess(['message' => 'Batch stok FEFO diperbarui.', 'data' => $model->find($id)]);
    }
}
