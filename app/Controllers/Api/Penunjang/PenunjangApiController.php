<?php

namespace App\Controllers\Api\Penunjang;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\Clinical\AncillaryOrderService;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;

class PenunjangApiController extends BaseAdminApiController
{
    private AncillaryOrderService $service;

    public function __construct()
    {
        $this->service = new AncillaryOrderService();
    }

    public function queue(): ResponseInterface
    {
        $unit   = $this->request->getGet('unit');
        $status = $this->request->getGet('status');

        return $this->jsonSuccess([
            'data' => $this->service->listQueue(is_string($unit) ? $unit : null, is_string($status) ? $status : null),
        ]);
    }

    public function detail(int $orderId): ResponseInterface
    {
        $row = $this->service->getOrderDetail($orderId);
        if (! $row) {
            return $this->jsonError('Order penunjang tidak ditemukan.', 404);
        }

        return $this->jsonSuccess(['data' => $row]);
    }

    public function accept(int $orderId): ResponseInterface
    {
        try {
            $res = $this->service->acceptOrder($orderId, session()->get('user') ?? [], $this->request->getIPAddress());
            return $this->jsonSuccess(['message' => "Order diperbarui menjadi {$res['status_order']}.", 'data' => $res]);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function validateOrder(int $orderId): ResponseInterface
    {
        try {
            $raw     = $this->getPayload();
            $results = is_array($raw['results'] ?? null) ? $raw['results'] : [];
            $res     = $this->service->validateResults($orderId, $results, session()->get('user') ?? [], $this->request->getIPAddress());
            return $this->jsonSuccess([
                'message' => "Hasil tervalidasi & dikunci. Billing tercatat; episode -> {$res['status_episode']}.",
                'data'    => $res,
            ]);
        } catch (DomainException $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}
