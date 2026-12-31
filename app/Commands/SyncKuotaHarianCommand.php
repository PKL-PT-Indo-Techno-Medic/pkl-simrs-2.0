<?php

namespace App\Commands;

use App\Services\QuotaRollingService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SyncKuotaHarianCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'kuota:sync';
    protected $description = 'Sinkronisasi otomatis kuota_harian untuk jendela booking H-0 (hari ini) dan H-1 (besok)';
    protected $usage       = 'kuota:sync [--days=1]';

    public function run(array $params)
    {
        $daysOpt = CLI::getOption('days');
        $svc     = new QuotaRollingService();
        $days    = $daysOpt !== null ? max(0, (int) $daysOpt) : $svc->getMaxBookingDaysAhead();

        $res = $svc->ensureRollingWindow($days);
        CLI::write(
            sprintf('[OK] kuota:sync selesai untuk tanggal [%s] — %d slot kuota baru dibuat.', implode(', ', $res['dates']), $res['inserted']),
            'green'
        );

        return EXIT_SUCCESS;
    }
}
