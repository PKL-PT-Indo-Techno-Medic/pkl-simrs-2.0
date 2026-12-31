<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\Clinical\ClinicalBranchingService;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;

class TppriApiController extends BaseAdminApiController
{
    private ClinicalBranchingService $service;

    public function __construct()
    {
        $this->service = new ClinicalBranchingService();
    }

    public function index(): ResponseInterface
    {
        $status = $this->request->getGet('status');
        return $this->jsonSuccess([
            'data' => $this->service->listTppriQueue(is_string($status) ? $status : null),
        ]);
    }

    public function updateStatus(int $spriId): ResponseInterface
    {
        try {
            $raw = $this->getPayload();
            $res = $this->service->updateTppriStatus(
                $spriId,
                (string) ($raw['status_tppri'] ?? ''),
                isset($raw['catatan_tppri']) ? (string) $raw['catatan_tppri'] : null,
                session()->get('user') ?? [],
                $this->request->getIPAddress()
            );
            return $this->jsonSuccess(['message' => "Status TPPRI diperbarui menjadi {$res['status_tppri']}.", 'data' => $res]);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}
