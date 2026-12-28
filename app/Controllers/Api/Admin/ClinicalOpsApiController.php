<?php

namespace App\Controllers\Api\Admin;

use App\Models\ClinicalAnalyticsReadModel;
use App\Services\BridgingOutboxService;
use CodeIgniter\HTTP\ResponseInterface;

class ClinicalOpsApiController extends BaseAdminApiController
{
    private ClinicalAnalyticsReadModel $readModel;

    public function __construct()
    {
        $this->readModel = new ClinicalAnalyticsReadModel();
    }

    public function sla(): ResponseInterface
    {
        return $this->jsonSuccess(['data' => $this->readModel->getSlaDashboard()]);
    }

    public function kartuStok(): ResponseInterface
    {
        return $this->jsonSuccess($this->readModel->getKartuStokList($this->request->getGet()));
    }

    public function exportKartuStokCsv(): ResponseInterface
    {
        $params = $this->request->getGet();
        $params['page']     = 1;
        $params['per_page'] = 100;
        $res = $this->readModel->getKartuStokList($params);

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Waktu', 'Depo', 'Kode KFA', 'Obat/BHP', 'No. Batch', 'Jenis Mutasi', 'Qty Delta', 'Stok Fisik', 'Stok Terkunci', 'Ref', 'Aktor']);
        foreach ($res['data'] as $r) {
            fputcsv($fh, [
                $r['created_at'] ?? '',
                'Depo ' . ($r['depo_id'] ?? 1),
                $r['kode_kfa'] ?? '',
                $r['nama_dagang'] ?? '',
                $r['no_batch'] ?? '',
                $r['jenis_mutasi'] ?? '',
                $r['qty_delta'] ?? 0,
                $r['stok_fisik_sesudah'] ?? 0,
                $r['stok_terkunci_sesudah'] ?? 0,
                ($r['ref_type'] ?? '') . '#' . ($r['ref_id'] ?? ''),
                $r['actor_nama'] ?? '-',
            ]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="kartu_stok_' . date('Ymd_His') . '.csv"')
            ->setBody((string) $csv);
    }

    public function billingStaging(): ResponseInterface
    {
        return $this->jsonSuccess($this->readModel->getBillingStagingList($this->request->getGet()));
    }

    public function outbox(): ResponseInterface
    {
        return $this->jsonSuccess($this->readModel->getOutboxList($this->request->getGet()));
    }

    public function retriggerOutbox(int $outboxId): ResponseInterface
    {
        $res = (new BridgingOutboxService())->retrigger($outboxId);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']]);
    }
}
