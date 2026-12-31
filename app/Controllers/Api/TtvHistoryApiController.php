<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Services\Clinical\TtvHistoryService;
use Config\Database;

class TtvHistoryApiController extends BaseController
{
    /**
     * GET /api/ttv/riwayat — Daftar kronologis read-only (AJAX real-time, tanpa refresh)
     */
    public function index()
    {
        $svc = new TtvHistoryService();
        $res = $svc->listHistory([
            'page'         => $this->request->getGet('page'),
            'per_page'     => $this->request->getGet('per_page'),
            'search'       => $this->request->getGet('search'),
            'unit_layanan' => $this->request->getGet('unit_layanan'),
            'tgl_dari'     => $this->request->getGet('tgl_dari'),
            'tgl_sampai'   => $this->request->getGet('tgl_sampai'),
            'pasien_id'    => $this->request->getGet('pasien_id'),
        ]);

        return $this->response->setJSON([
            'status' => 'success',
            'data'   => $res['data'],
            'meta'   => $res['meta'],
        ]);
    }

    /**
     * GET /api/ttv/terakhir/(:num)?exclude_episode_id=...
     * Dipanggil real-time via AJAX oleh tombol Copy-Forward kanan atas di halaman skrining cepat.
     */
    public function latestForPatient(int $pasienId)
    {
        $excludeEp = (int) ($this->request->getGet('exclude_episode_id') ?? 0);
        $svc       = new TtvHistoryService();
        $res       = $svc->getLatestValidForCopyForward($pasienId, $excludeEp > 0 ? $excludeEp : null);

        return $this->response->setJSON([
            'status' => 'success',
            'data'   => $res,
        ]);
    }

    /**
     * GET /api/ttv/copy-text/(:num) — Ambil teks terformat siap salin untuk 1 entri TTV
     */
    public function copyText(int $ttvId)
    {
        $db  = Database::connect();
        $row = $db->table('ttv_riwayat_log t')
            ->select('t.*, p.nama_lengkap AS nama_pasien')
            ->join('pasien p', 'p.id = t.pasien_id')
            ->where('t.ttv_id', $ttvId)
            ->where('t.status_valid', true)
            ->get()
            ->getRowArray();

        if (! $row) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Data riwayat TTV tidak ditemukan.',
            ]);
        }

        $text = (new TtvHistoryService())->formatClipboardText($row, (string) $row['nama_pasien']);

        return $this->response->setJSON([
            'status' => 'success',
            'data'   => ['ttv_id' => $ttvId, 'copy_text' => $text],
        ]);
    }

    /**
     * GET /api/loket/indikasi/(:num) — Baca Indikasi Awal Kunjungan untuk registrasi tertentu
     */
    public function getAdmisiIndikasi(int $registrasiId)
    {
        $row = (new TtvHistoryService())->getAdmisiIndikasi($registrasiId);

        return $this->response->setJSON([
            'status'    => 'success',
            'csrf_hash' => csrf_hash(),
            'data'      => $row,
        ]);
    }

    /**
     * POST /api/loket/indikasi — Simpan Indikasi Awal Kunjungan oleh ADMISI
     */
    public function saveAdmisiIndikasi()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = (new TtvHistoryService())->saveAdmisiIndikasi(
                is_array($body) ? $body : [],
                session('user') ?? [],
                $this->request->getIPAddress()
            );

            return $this->response->setStatusCode(200)->setJSON([
                'status'    => 'success',
                'success'   => true,
                'message'   => 'Indikasi awal kunjungan tersimpan dan tersinkron ke Nurse Station.',
                'csrf_hash' => csrf_hash(),
                'data'      => $res,
            ]);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'    => 'error',
                'success'   => false,
                'message'   => $e->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }
}
