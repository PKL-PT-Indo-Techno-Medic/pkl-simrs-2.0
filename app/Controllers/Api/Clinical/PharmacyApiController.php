<?php

namespace App\Controllers\Api\Clinical;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\Clinical\FefoStockService;
use App\Services\Clinical\PrescriptionService;
use Config\Database;

class PharmacyApiController extends BaseAdminApiController
{
    private PrescriptionService $rxService;
    private FefoStockService $fefoService;

    public function __construct()
    {
        $this->rxService   = new PrescriptionService();
        $this->fefoService = new FefoStockService();
    }

    public function queue()
    {
        $rows = Database::connect()->query("
            SELECT ro.resep_id, ro.no_resep, ro.versi_ke, ro.status_order, ro.tipe_antrean_bpjs,
                   fd.dispensing_id, fd.status_dispensing, fd.obat_siap_at, fd.diserahkan_at,
                   p.no_rm, p.nama_lengkap, d.nama_dokter
            FROM resep_order ro
            JOIN episode_poli ep ON ep.episode_id = ro.episode_id
            JOIN registrasi_antrean r ON r.id = ep.registrasi_id
            JOIN pasien p ON p.id = r.pasien_id
            JOIN dokter d ON d.id = ro.dokter_id
            LEFT JOIN farmasi_dispensing fd ON fd.resep_id = ro.resep_id
            WHERE ro.status_order IN ('DIKIRIM','KLARIFIKASI')
            ORDER BY ro.resep_id DESC LIMIT 100
        ")->getResultArray();
        return $this->jsonSuccess(['data' => $rows]);
    }

    public function createOrder()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->rxService->createAndSendOrder((int) ($body['episode_id'] ?? 0), (array) ($body['items'] ?? []), $body['alasan_override'] ?? null, session('user'), $this->request->getIPAddress());
            return $res['blocked_by_cdss']
                ? $this->jsonError($res['message'], 422, ['cdss' => $res['cdss']])
                : $this->jsonSuccess(['data' => $res], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function reviseOrder()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->rxService->createAndSendOrder((int) ($body['episode_id'] ?? 0), (array) ($body['items'] ?? []), $body['alasan_override'] ?? null, session('user'), $this->request->getIPAddress(), (int) ($body['parent_resep_id'] ?? 0));
            return $res['blocked_by_cdss']
                ? $this->jsonError($res['message'], 422, ['cdss' => $res['cdss']])
                : $this->jsonSuccess(['data' => $res], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function cancelOrder()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->rxService->cancelOrder((int) ($body['resep_id'] ?? 0), (string) ($body['alasan'] ?? 'Batal'), session('user'), $this->request->getIPAddress())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function startReview()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->fefoService->startReview((int) ($body['resep_id'] ?? 0), (array) ($body['telaah'] ?? []), session('user'))]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function requestClarification()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->fefoService->requestClarification((int) ($body['resep_id'] ?? 0), (string) ($body['kategori'] ?? 'LAINNYA'), (string) ($body['pesan'] ?? ''), session('user'))]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function prepareFefo()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            $res  = $this->fefoService->allocateFefo((int) ($body['dispensing_id'] ?? 0), (bool) ($body['allow_partial'] ?? false), session('user'));
            return $res['success'] ? $this->jsonSuccess(['data' => $res]) : $this->jsonError($res['message'], $res['http_status']);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function markReady()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->fefoService->markMedicineReady((int) ($body['dispensing_id'] ?? 0), session('user'))]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function dispense()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->fefoService->dispenseToPatient((int) ($body['dispensing_id'] ?? 0), (string) ($body['catatan_kie'] ?? ''), session('user'), $this->request->getIPAddress())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function markBuyOutside()
    {
        $body = $this->request->getJSON(true) ?? $this->request->getPost();
        $id   = (int) ($body['dispensing_id'] ?? 0);
        Database::connect()->table('farmasi_dispensing')->where('dispensing_id', $id)->update(['status_dispensing' => 'BELI_LUAR']);
        return $this->jsonSuccess(['data' => ['dispensing_id' => $id, 'status_dispensing' => 'BELI_LUAR']]);
    }

    public function processReturn()
    {
        try {
            $body = $this->request->getJSON(true) ?? $this->request->getPost();
            return $this->jsonSuccess(['data' => $this->fefoService->processReturn((int) ($body['disp_detail_id'] ?? 0), (float) ($body['qty_retur'] ?? 0), (string) ($body['alasan'] ?? 'Retur'), session('user'), $this->request->getIPAddress())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}
