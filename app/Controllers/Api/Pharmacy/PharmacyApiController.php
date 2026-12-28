<?php

namespace App\Controllers\Api\Pharmacy;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\PharmacyDispensingService;
use CodeIgniter\HTTP\ResponseInterface;

class PharmacyApiController extends BaseAdminApiController
{
    private PharmacyDispensingService $service;

    public function __construct()
    {
        $this->service = new PharmacyDispensingService();
    }

    public function queue(): ResponseInterface
    {
        $status = $this->request->getGet('status');

        return $this->jsonSuccess(['data' => $this->service->getQueue(is_string($status) ? $status : null)]);
    }

    public function detail(int $resepId): ResponseInterface
    {
        $res = $this->service->getDetail($resepId);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['data' => $res['data']]);
    }

    public function startReview(int $resepId): ResponseInterface
    {
        $res = $this->service->startReview($resepId, $this->getPayload(), session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }

    public function clarify(int $resepId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->requestClarification($resepId, (string) ($raw['kategori'] ?? 'LAINNYA'), (string) ($raw['pesan'] ?? ''), session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']], (int) $res['http_status']);
    }

    public function prepareFefo(int $resepId): ResponseInterface
    {
        $raw     = $this->getPayload();
        $partial = $this->toBool($raw['allow_partial'] ?? false);
        $res     = $this->service->prepareFefo($resepId, $partial, session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message'], 'data' => $res['data']]);
    }

    public function markReady(int $resepId): ResponseInterface
    {
        $res = $this->service->markReady($resepId, session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }

    public function handover(int $resepId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->handoverAndKie($resepId, (string) ($raw['catatan_kie'] ?? ''), session()->get('user') ?? []);
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }

    public function processReturn(int $resepId): ResponseInterface
    {
        $raw = $this->getPayload();
        $res = $this->service->processReturn(
            $resepId,
            (int) ($raw['disp_detail_id'] ?? 0),
            (int) ($raw['qty_retur'] ?? 0),
            (string) ($raw['alasan'] ?? ''),
            session()->get('user') ?? []
        );
        if (! $res['ok']) {
            return $this->jsonError((string) $res['message'], (int) $res['http_status']);
        }

        return $this->jsonSuccess(['message' => $res['message']]);
    }
}
