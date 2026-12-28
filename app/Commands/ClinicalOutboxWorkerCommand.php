<?php

namespace App\Commands;

use App\Services\Clinical\ClinicalOutboxService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ClinicalOutboxWorkerCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'clinical:outbox-worker';
    protected $description = 'Proses antrean bridging_outbox FIFO terenkripsi AES-256-GCM';

    public function run(array $params)
    {
        $simDown = in_array('--simulate-down', $params, true);
        $stats   = (new ClinicalOutboxService())->processBatch($simDown, 100);
        CLI::write('Outbox Worker Selesai: ' . json_encode($stats), 'green');
    }
}
