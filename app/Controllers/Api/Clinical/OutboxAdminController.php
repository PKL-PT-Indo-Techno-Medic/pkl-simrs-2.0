<?php

namespace App\Controllers\Api\Clinical;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\Clinical\ClinicalOutboxService;
use Config\Database;

class OutboxAdminController extends BaseAdminApiController
{
    public function index()
    {
        // Hanya tampilkan payload_masked_preview (Kepatuhan UU PDP: 0 NIK/BPJS polos)
        $rows = Database::connect()->query("
            SELECT outbox_id, kode_booking, sequence_no, target_sistem, endpoint_action,
                   payload_masked_preview, status, retry_count, last_http_code, last_error_masked, updated_at
            FROM bridging_outbox
            ORDER BY outbox_id DESC LIMIT 100
        ")->getResultArray();
        return $this->jsonSuccess(['data' => $rows]);
    }

    public function retrigger(int $outboxId)
    {
        try {
            return $this->jsonSuccess(['data' => (new ClinicalOutboxService())->retriggerDeadLetter($outboxId)]);
        } catch (\Throwable $e) {
            return $this->jsonError($e->getMessage(), 404);
        }
    }
}
