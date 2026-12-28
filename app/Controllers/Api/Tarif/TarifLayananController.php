<?php

namespace App\Controllers\Api\Tarif;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\MasterTarifLayananModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class TarifLayananController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        return $this->jsonSuccess((new MasterTarifLayananModel())->getPaginatedList($this->request->getGet()));
    }

    public function create(): ResponseInterface
    {
        $raw   = $this->getPayload();
        $jRs   = (float) ($raw['tarif_jasa_rs'] ?? 0);
        $jMed  = (float) ($raw['tarif_jasa_medis'] ?? 0);
        $total = isset($raw['tarif_total']) && $raw['tarif_total'] !== '' ? (float) $raw['tarif_total'] : ($jRs + $jMed);

        $data = [
            'kode_layanan'     => strtoupper(trim((string) ($raw['kode_layanan'] ?? ''))),
            'nama_layanan'     => trim((string) ($raw['nama_layanan'] ?? '')),
            'kategori'         => strtoupper(trim((string) ($raw['kategori'] ?? 'TINDAKAN'))),
            'kode_icd9_ref'    => trim((string) ($raw['kode_icd9_ref'] ?? '')) ?: null,
            'jenis_penjamin'   => strtoupper(trim((string) ($raw['jenis_penjamin'] ?? 'UMUM'))),
            'kelas_rawat'      => strtoupper(trim((string) ($raw['kelas_rawat'] ?? 'RAWAT_JALAN'))),
            'tarif_jasa_rs'    => $jRs,
            'tarif_jasa_medis' => $jMed,
            'tarif_total'      => $total,
            'berlaku_mulai'    => trim((string) ($raw['berlaku_mulai'] ?? date('Y-m-d'))),
            'berlaku_sampai'   => trim((string) ($raw['berlaku_sampai'] ?? '')) ?: null,
            'is_active'        => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : true,
        ];

        $validation = Services::validation();
        $validation->setRules([
            'kode_layanan'   => 'required|max_length[30]|is_unique[master_tarif_layanan.kode_layanan]',
            'nama_layanan'   => 'required|max_length[150]',
            'kategori'       => 'required|in_list[JASA_KONSUL,TINDAKAN,BHP,PENUNJANG]',
            'jenis_penjamin' => 'required|in_list[BPJS,UMUM,ASURANSI]',
            'berlaku_mulai'  => 'required|valid_date[Y-m-d]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi master tarif gagal.', 422, $validation->getErrors());
        }

        $model = new MasterTarifLayananModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess(['message' => 'Tarif layanan berhasil ditambahkan.', 'data' => $model->find($id)], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new MasterTarifLayananModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Tarif layanan tidak ditemukan.', 404);
        }

        $raw   = $this->getPayload();
        $jRs   = array_key_exists('tarif_jasa_rs', $raw) ? (float) $raw['tarif_jasa_rs'] : (float) $existing['tarif_jasa_rs'];
        $jMed  = array_key_exists('tarif_jasa_medis', $raw) ? (float) $raw['tarif_jasa_medis'] : (float) $existing['tarif_jasa_medis'];
        $total = isset($raw['tarif_total']) && $raw['tarif_total'] !== '' ? (float) $raw['tarif_total'] : ($jRs + $jMed);

        $data = [
            'kode_layanan'     => strtoupper(trim((string) ($raw['kode_layanan'] ?? $existing['kode_layanan']))),
            'nama_layanan'     => trim((string) ($raw['nama_layanan'] ?? $existing['nama_layanan'])),
            'kategori'         => strtoupper(trim((string) ($raw['kategori'] ?? $existing['kategori']))),
            'kode_icd9_ref'    => array_key_exists('kode_icd9_ref', $raw) ? (trim((string) $raw['kode_icd9_ref']) ?: null) : $existing['kode_icd9_ref'],
            'jenis_penjamin'   => strtoupper(trim((string) ($raw['jenis_penjamin'] ?? $existing['jenis_penjamin']))),
            'kelas_rawat'      => strtoupper(trim((string) ($raw['kelas_rawat'] ?? $existing['kelas_rawat']))),
            'tarif_jasa_rs'    => $jRs,
            'tarif_jasa_medis' => $jMed,
            'tarif_total'      => $total,
            'berlaku_mulai'    => trim((string) ($raw['berlaku_mulai'] ?? $existing['berlaku_mulai'])),
            'berlaku_sampai'   => array_key_exists('berlaku_sampai', $raw) ? (trim((string) $raw['berlaku_sampai']) ?: null) : $existing['berlaku_sampai'],
            'is_active'        => array_key_exists('is_active', $raw) ? $this->toBool($raw['is_active']) : $this->toBool($existing['is_active']),
        ];

        $validation = Services::validation();
        $validation->setRules([
            'kode_layanan' => "required|max_length[30]|is_unique[master_tarif_layanan.kode_layanan,tarif_id,{$id}]",
            'nama_layanan' => 'required|max_length[150]',
            'kategori'     => 'required|in_list[JASA_KONSUL,TINDAKAN,BHP,PENUNJANG]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi master tarif gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess(['message' => 'Tarif layanan berhasil diperbarui.', 'data' => $model->find($id)]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new MasterTarifLayananModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Tarif layanan tidak ditemukan.', 404);
        }

        $next = ! $this->toBool($existing['is_active']);
        $model->update($id, ['is_active' => $next]);

        return $this->jsonSuccess(['message' => 'Status tarif layanan berhasil diubah.', 'data' => $model->find($id)]);
    }
}
