<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\Clinical\ClinicalBranchingService;
use CodeIgniter\HTTP\ResponseInterface;

class EPasienSkdpApiController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $user = session()->get('user') ?? [];
        $pasienId = (int) ($user['pasien_id'] ?? 0);
        if ($pasienId <= 0) {
            return $this->jsonSuccess(['data' => []]);
        }

        return $this->jsonSuccess([
            'data' => (new ClinicalBranchingService())->listSkdpForPatient($pasienId),
        ]);
    }
}
