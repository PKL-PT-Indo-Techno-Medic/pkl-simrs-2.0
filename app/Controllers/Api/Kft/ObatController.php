<?php

namespace App\Controllers\Api\Kft;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterObatModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Config\Services;

class ObatController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterObatModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $data = [
            'kode_kfa'         => trim((string) ($raw['kode_kfa'] ?? '')) ?: null,
            'nama_generik'     => trim((string) ($raw['nama_generik'] ?? '')),
            'nama_dagang'      => trim((string) ($raw['nama_dagang'] ?? '')),
            'bentuk_sediaan'   => trim((string) ($raw['bentuk_sediaan'] ?? '')),
            'kekuatan'         => trim((string) ($raw['kekuatan'] ?? '')) ?: null,
            'satuan'           => trim((string) ($raw['satuan'] ?? '')),
            'kategori_item'    => strtoupper(trim((string) ($raw['kategori_item'] ?? 'OBAT'))),
            'is_fornas'        => array_key_exists('is_fornas', $raw) ? $this->toBool($raw['is_fornas']) : true,
            'restriksi_fornas' => trim((string) ($raw['restriksi_fornas'] ?? '')) ?: null,
            'harga_jual'       => (float) ($raw['harga_jual'] ?? 0),
            'is_active'        => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : true,
        ];

        $validation = Services::validation();
        $validation->setRules([
            'kode_kfa'       => 'permit_empty|max_length[50]|is_unique[master_obat.kode_kfa]',
            'nama_generik'   => 'required|max_length[150]',
            'nama_dagang'    => 'required|max_length[150]',
            'bentuk_sediaan' => 'required|max_length[60]',
            'satuan'         => 'required|max_length[30]',
            'kategori_item'  => 'required|in_list[OBAT,BHP]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi master obat/BHP gagal.', 422, $validation->getErrors());
        }

        $model = new MasterObatModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Item obat/BHP berhasil ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterObatModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Item obat/BHP tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $data = [
            'kode_kfa'         => array_key_exists('kode_kfa', $raw) ? (trim((string) $raw['kode_kfa']) ?: null) : $existing['kode_kfa'],
            'nama_generik'     => trim((string) ($raw['nama_generik'] ?? $existing['nama_generik'])),
            'nama_dagang'      => trim((string) ($raw['nama_dagang'] ?? $existing['nama_dagang'])),
            'bentuk_sediaan'   => trim((string) ($raw['bentuk_sediaan'] ?? $existing['bentuk_sediaan'])),
            'kekuatan'         => array_key_exists('kekuatan', $raw) ? (trim((string) $raw['kekuatan']) ?: null) : $existing['kekuatan'],
            'satuan'           => trim((string) ($raw['satuan'] ?? $existing['satuan'])),
            'kategori_item'    => strtoupper(trim((string) ($raw['kategori_item'] ?? $existing['kategori_item']))),
            'is_fornas'        => array_key_exists('is_fornas', $raw) ? $this->toBool($raw['is_fornas']) : $this->toBool($existing['is_fornas']),
            'restriksi_fornas' => array_key_exists('restriksi_fornas', $raw) ? (trim((string) $raw['restriksi_fornas']) ?: null) : $existing['restriksi_fornas'],
            'harga_jual'       => array_key_exists('harga_jual', $raw) ? (float) $raw['harga_jual'] : (float) $existing['harga_jual'],
            'is_active'        => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : $this->toBool($existing['is_active']),
        ];

        $validation = Services::validation();
        $validation->setRules([
            'kode_kfa'       => "permit_empty|max_length[50]|is_unique[master_obat.kode_kfa,obat_id,{$id}]",
            'nama_generik'   => 'required|max_length[150]',
            'nama_dagang'    => 'required|max_length[150]',
            'bentuk_sediaan' => 'required|max_length[60]',
            'satuan'         => 'required|max_length[30]',
            'kategori_item'  => 'required|in_list[OBAT,BHP]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi master obat/BHP gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess(['message' => 'Item obat/BHP berhasil diperbarui.', 'data' => $model->find($id)]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new MasterObatModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Item obat/BHP tidak ditemukan.', 404);
        }

        $next = ! $this->toBool($existing['is_active']);
        $model->update($id, ['is_active' => $next]);

        return $this->jsonSuccess(['message' => 'Status item obat/BHP berhasil diubah.', 'data' => $model->find($id)]);
    }

    public function komposisi(int $obatId): ResponseInterface
    {
        $model = new MasterObatModel();
        if (! $model->find($obatId)) {
            return $this->jsonError('Obat tidak ditemukan.', 404);
        }

        return $this->jsonSuccess(['data' => $model->getKomposisi($obatId)]);
    }

    public function saveKomposisi(int $obatId): ResponseInterface
    {
        $model = new MasterObatModel();
        if (! $model->find($obatId)) {
            return $this->jsonError('Obat tidak ditemukan.', 404);
        }

        $raw        = $this->getPayload();
        $zatAktifId = (int) ($raw['zat_aktif_id'] ?? 0);
        $kadar      = (float) ($raw['kadar_per_satuan'] ?? 0);
        $satuan     = trim((string) ($raw['satuan_kadar'] ?? 'mg'));

        if ($zatAktifId <= 0 || $kadar <= 0 || $satuan === '') {
            return $this->jsonError('zat_aktif_id, kadar_per_satuan (>0), dan satuan_kadar wajib diisi.', 422);
        }

        $db     = Database::connect();
        $exists = $db->table('obat_zat_aktif')->where(['obat_id' => $obatId, 'zat_aktif_id' => $zatAktifId])->get()->getRowArray();
        if ($exists) {
            $db->table('obat_zat_aktif')->where(['obat_id' => $obatId, 'zat_aktif_id' => $zatAktifId])->update([
                'kadar_per_satuan' => $kadar,
                'satuan_kadar'     => $satuan,
            ]);
        } else {
            $db->table('obat_zat_aktif')->insert([
                'obat_id'          => $obatId,
                'zat_aktif_id'     => $zatAktifId,
                'kadar_per_satuan' => $kadar,
                'satuan_kadar'     => $satuan,
            ]);
        }

        return $this->jsonSuccess(['message' => 'Komposisi zat aktif tersimpan.', 'data' => $model->getKomposisi($obatId)]);
    }

    public function deleteKomposisi(int $obatId, int $zatAktifId): ResponseInterface
    {
        Database::connect()->table('obat_zat_aktif')->where(['obat_id' => $obatId, 'zat_aktif_id' => $zatAktifId])->delete();

        return $this->jsonSuccess(['message' => 'Komposisi zat aktif dihapus.', 'data' => (new MasterObatModel())->getKomposisi($obatId)]);
    }
}
