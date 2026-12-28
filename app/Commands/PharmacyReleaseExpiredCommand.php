<?php

namespace App\Commands;

use App\Services\Clinical\FefoStockService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class PharmacyReleaseExpiredCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'pharmacy:release-expired';
    protected $description = 'Lepas soft-lock stok FEFO yang melewati TTL 4 jam (KEDALUWARSA + RELEASE_EXPIRED)';

    public function run(array $params)
    {
        $count = (new FefoStockService())->releaseExpiredLocks(1);
        CLI::write("Kunci stok FEFO kedaluwarsa yang dilepas: {$count}", 'yellow');
    }
}
