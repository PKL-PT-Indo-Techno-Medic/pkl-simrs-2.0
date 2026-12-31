<?php

namespace App\Database\Seeds;

use App\Services\QuotaRollingService;
use CodeIgniter\Database\Seeder;

class OperationalScheduleH1Seeder extends Seeder
{
    public function run()
    {
        $db = $this->db;

        // 1. Ambil seluruh pasangan poliklinik & dokter aktif (utamakan relasi jadwal_dokter eksisting)
        $polis = $db->table('poliklinik')
            ->where('status_aktif', true)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $dokters = $db->table('dokter')
            ->where('status_aktif', true)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        if (empty($polis) || empty($dokters)) {
            echo "[SKIP] Poliklinik atau dokter aktif kosong.\n";
            return;
        }

        // Petakan poliklinik_id -> dokter_id dari jadwal eksisting
        $existingPairs = [];
        $jadwalRows    = $db->table('jadwal_dokter')
            ->select('poliklinik_id, dokter_id')
            ->where('status_aktif', true)
            ->get()
            ->getResultArray();
        foreach ($jadwalRows as $jr) {
            $pid = (int) $jr['poliklinik_id'];
            if (! isset($existingPairs[$pid])) {
                $existingPairs[$pid] = (int) $jr['dokter_id'];
            }
        }

        $sesiDefs = [
            'PAGI' => ['jam_mulai' => '08:00:00', 'jam_selesai' => '13:00:00'],
            'SORE' => ['jam_mulai' => '14:00:00', 'jam_selesai' => '19:00:00'],
        ];

        $insertedJadwal = 0;
        foreach ($polis as $idx => $poli) {
            $poliId   = (int) $poli['id'];
            $dokterId = $existingPairs[$poliId] ?? (int) ($dokters[$idx % count($dokters)]['id']);

            // Senin (1) s.d. Sabtu (6) untuk semua poliklinik & dokter aktif
            // Minggu (7) minimal untuk poliklinik pertama (Penyakit Dalam)
            $days = ($idx === 0) ? [1, 2, 3, 4, 5, 6, 7] : [1, 2, 3, 4, 5, 6];

            foreach ($days as $hariKe) {
                foreach ($sesiDefs as $sesi => $jam) {
                    $exists = $db->table('jadwal_dokter')
                        ->select('id')
                        ->where('poliklinik_id', $poliId)
                        ->where('dokter_id', $dokterId)
                        ->where('hari_ke', $hariKe)
                        ->where('sesi', $sesi)
                        ->get()
                        ->getRowArray();

                    if ($exists) {
                        continue;
                    }

                    $db->table('jadwal_dokter')->insert([
                        'poliklinik_id'         => $poliId,
                        'dokter_id'             => $dokterId,
                        'sesi'                  => $sesi,
                        'hari_ke'               => $hariKe,
                        'jam_mulai'             => $jam['jam_mulai'],
                        'jam_selesai'           => $jam['jam_selesai'],
                        'kuota_default_jkn'     => 20,
                        'kuota_default_non_jkn' => 15,
                        'batas_tutup_menit'     => 30,
                        'status_aktif'          => true,
                    ]);
                    $insertedJadwal++;
                }
            }
        }

        // 2. Upsert konfigurasi window booking H-0 & H-1 di system_configs
        $adminUser = $db->table('users u')
            ->select('u.id')
            ->join('roles r', 'r.id = u.role_id', 'inner')
            ->where('r.kode_role', 'ADMIN')
            ->orderBy('u.id', 'ASC')
            ->get()
            ->getRowArray();
        if (! $adminUser) {
            $adminUser = $db->table('users')->select('id')->orderBy('id', 'ASC')->get()->getRowArray();
        }
        $updatedBy = (int) ($adminUser['id'] ?? 1);
        $nowSql    = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        $configs = [
            ['config_key' => 'BOOKING_MAX_DAYS_AHEAD', 'config_value' => '1', 'kategori' => 'BOOKING'],
            ['config_key' => 'BOOKING_ALLOW_H0', 'config_value' => 'true', 'kategori' => 'BOOKING'],
        ];

        foreach ($configs as $cfg) {
            $existingCfg = $db->table('system_configs')
                ->select('id')
                ->where('config_key', $cfg['config_key'])
                ->get()
                ->getRowArray();

            if ($existingCfg) {
                $db->table('system_configs')
                    ->where('id', (int) $existingCfg['id'])
                    ->update([
                        'config_value' => $cfg['config_value'],
                        'kategori'     => $cfg['kategori'],
                        'updated_by'   => $updatedBy,
                        'updated_at'   => $nowSql,
                    ]);
            } else {
                $db->table('system_configs')->insert([
                    'updated_by'   => $updatedBy,
                    'config_key'   => $cfg['config_key'],
                    'config_value' => $cfg['config_value'],
                    'kategori'     => $cfg['kategori'],
                    'updated_at'   => $nowSql,
                ]);
            }
        }

        // 3. Auto-materialize kuota_harian untuk H-0 (hari ini) & H-1 (besok)
        $res = (new QuotaRollingService())->ensureRollingWindow(1);

        echo sprintf(
            "[OK] OperationalScheduleH1Seeder selesai: +%d jadwal baru, BOOKING_MAX_DAYS_AHEAD=1, BOOKING_ALLOW_H0=true, kuota [%s] +%d slot baru.\n",
            $insertedJadwal,
            implode(', ', $res['dates']),
            $res['inserted']
        );
    }
}
