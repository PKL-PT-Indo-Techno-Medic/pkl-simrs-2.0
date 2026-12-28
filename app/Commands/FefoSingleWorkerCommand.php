<?php

namespace App\Commands;

use App\Services\Clinical\FefoStockService;
use CodeIgniter\CLI\BaseCommand;
use Config\Database;

class FefoSingleWorkerCommand extends BaseCommand
{
    protected $group       = 'SIMRS Testing';
    protected $name        = 'test:fefo-one';
    protected $description = 'Worker tunggal untuk stress-test konkurensi paralel FEFO TC-T2-03.';
    protected $usage       = 'test:fefo-one <dispensing_id> <actor_user_id> [allow_partial] [start_at_ms]';

    public function run(array $params)
    {
        $dispId       = (int) ($params[0] ?? 0);
        $actorUserId  = (int) ($params[1] ?? 0);
        $allowPartial = ((int) ($params[2] ?? 0)) === 1;
        $startAtMs    = (float) ($params[3] ?? 0);

        $tBoot = microtime(true);

        try {
            $db = Database::connect();
            $actor = $db->table('users')
                ->select('users.*, roles.kode_role')
                ->join('roles', 'roles.id = users.role_id')
                ->where('users.id', $actorUserId)
                ->get()
                ->getRowArray();

            if (! $actor) {
                echo json_encode([
                    'dispensing_id' => $dispId,
                    'http_status'   => 500,
                    'message'       => "Actor user #{$actorUserId} tidak ditemukan.",
                ]) . "\n";
                return;
            }

            $fefo = new FefoStockService();

            // Sinkronisasi barrier agar 50 proses menembak FOR UPDATE secara bersamaan
            if ($startAtMs > 0) {
                $nowMs = microtime(true) * 1000.0;
                $waitUs = (int) (($startAtMs - $nowMs) * 1000.0);
                if ($waitUs > 0 && $waitUs <= 15_000_000) {
                    usleep($waitUs);
                }
            }

            $tStart = microtime(true);
            $res    = $fefo->allocateFefo($dispId, $allowPartial, $actor);
            $elapsedMs = round((microtime(true) - $tStart) * 1000, 1);

            echo json_encode([
                'dispensing_id'     => $dispId,
                'http_status'       => (int) ($res['http_status'] ?? 500),
                'success'           => (bool) ($res['success'] ?? false),
                'status_dispensing' => $res['status_dispensing'] ?? null,
                'alokasi'           => $res['alokasi'] ?? [],
                'message'           => $res['message'] ?? '',
                'elapsed_ms'        => $elapsedMs,
                'total_ms'          => round((microtime(true) - $tBoot) * 1000, 1),
            ]) . "\n";
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $isLockTimeout = str_contains($msg, '55P03') || str_contains(strtolower($msg), 'lock timeout');
            echo json_encode([
                'dispensing_id' => $dispId,
                'http_status'   => $isLockTimeout ? 409 : 500,
                'success'       => false,
                'lock_timeout'  => $isLockTimeout,
                'message'       => $msg,
            ]) . "\n";
        }
    }
}
