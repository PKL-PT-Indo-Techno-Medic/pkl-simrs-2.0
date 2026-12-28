<?php

namespace App\Commands;

use App\Services\BridgingOutboxService;
use App\Services\PharmacyDispensingService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ClinicalWorkerCommand extends BaseCommand
{
    protected $group       = 'SIMRS Klinis';
    protected $name        = 'klinis:worker';
    protected $description = 'Melepas kunci stok FEFO kedaluwarsa (>4 jam) dan mengirim antrean FIFO bridging_outbox.';

    public function run(array $params)
    {
        $fefoStats   = (new PharmacyDispensingService())->releaseExpiredLocks();
        $outboxStats = (new BridgingOutboxService())->dispatchBatch(100, false);

        CLI::write('FEFO Expired Released : ' . ($fefoStats['expired_released'] ?? 0), 'green');
        CLI::write('Outbox Dispatched     : ' . json_encode($outboxStats), 'cyan');
    }
}
