<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class ResetCleanPatientsCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'db:reset-pasien-clean';
    protected $description = 'Bersihkan seluruh data pasien dummy/demo & transaksi terkait (khusus non-production), lalu tanam 8 pasien bersih lintas penjamin';
    protected $usage       = 'db:reset-pasien-clean --force';

    public function run(array $params)
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
            CLI::error('[DITOLAK] Command db:reset-pasien-clean dilarang dijalankan pada environment production.');
            return EXIT_ERROR;
        }

        if (CLI::getOption('force') === null) {
            CLI::error('[KONFIRMASI] Jalankan dengan flag --force: php spark db:reset-pasien-clean --force');
            return EXIT_ERROR;
        }

        $db = Database::connect();

        // Seluruh tabel transaksi anak (urutan child -> parent hasil inspeksi pg_constraint).
        // Tabel master & akun staf RS TIDAK disentuh.
        $transactionalTables = [
            'ttv_riwayat_log',
            'admisi_indikasi_kunjungan',
            'resep_racikan_komposisi',
            'cdss_override_log',
            'farmasi_dispensing_detail',
            'farmasi_dispensing',
            'resep_klarifikasi',
            'resep_order_item',
            'resep_order',
            'penunjang_order_item',
            'penunjang_order',
            'konsul_internal',
            'surat_pengantar_ranap',
            'surat_rencana_kontrol',
            'kunjungan_diagnosa',
            'kunjungan_tindakan',
            'kunjungan_bhp',
            'pemeriksaan_dokter',
            'asesmen_keperawatan_lanjutan',
            'asesmen_perawat',
            'rme_addendum',
            'klinis_status_history',
            'billing_charges_draft',
            'bridging_outbox',
            'antrol_task_logs',
            'sep_bpjs',
            'rujukan_bpjs',
            'episode_poli',
            'skrining_visual_awal',
            'registrasi_antrean',
            'antrean_loket',
            'password_reset_otps',
            'pasien_portal_verifikasi',
            'pasien_alergi',
            'pasien',
        ];

        $existingTables = array_values(array_filter($transactionalTables, static fn (string $t): bool => $db->tableExists($t)));

        $triggerTables = $existingTables;
        if ($db->tableExists('mutasi_stok')) {
            $triggerTables[] = 'mutasi_stok';
        }

        // Kumpulkan seluruh user_id milik role PASIEN (termasuk pasien_demo & akun QA lama)
        $patientUserIds = array_map(
            static fn (array $r): int => (int) $r['id'],
            $db->table('users u')
                ->select('u.id')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.kode_role', 'PASIEN')
                ->get()
                ->getResultArray()
        );

        $db->transBegin();
        try {
            // 1. Nonaktifkan sementara trigger USER (anti-delete / immutable PMK 24/2022) khusus tabel transaksi
            foreach ($triggerTables as $tbl) {
                $db->query("ALTER TABLE {$tbl} DISABLE TRIGGER USER;");
            }

            // 2. Lepas referensi pasien opsional bila kolom ada & bersihkan mutasi stok transaksi
            $userCols = array_column($db->getFieldData('users'), 'name');
            if (in_array('pasien_id', $userCols, true)) {
                $db->query('UPDATE users SET pasien_id = NULL WHERE pasien_id IS NOT NULL;');
            }

            if ($db->tableExists('mutasi_stok')) {
                $db->query("DELETE FROM mutasi_stok WHERE jenis_mutasi IN ('RESERVE','DISPENSE_OUT','RELEASE_EXPIRED','RETUR_IN');");
            }

            if ($db->tableExists('bridging_logs')) {
                $db->query('DELETE FROM bridging_logs WHERE registrasi_id IS NOT NULL;');
            }

            // 3. Hapus seluruh baris transaksi & pasien terurut child -> parent (tanpa TRUNCATE CASCADE)
            foreach ($existingTables as $tbl) {
                $db->query("DELETE FROM {$tbl};");
            }

            // 4. Hapus seluruh akun role PASIEN lama (termasuk pasien_demo) beserta flag & audit miliknya
            if ($patientUserIds !== []) {
                $inList = implode(',', $patientUserIds);
                if ($db->tableExists('user_security_flags')) {
                    $db->query("DELETE FROM user_security_flags WHERE user_id IN ({$inList});");
                }
                if ($db->tableExists('audit_logs')) {
                    $db->query("DELETE FROM audit_logs WHERE user_id IN ({$inList});");
                }
                $db->query("DELETE FROM users WHERE id IN ({$inList});");
            }

            // 5. Reset pemakaian kuota pada kuota_harian agar seluruh slot H-0 & H-1 kembali bersih
            if ($db->tableExists('kuota_harian')) {
                $kCols = array_column($db->getFieldData('kuota_harian'), 'name');
                $sets  = [];
                if (in_array('kuota_terpakai_jkn', $kCols, true)) {
                    $sets[] = 'kuota_terpakai_jkn = 0';
                }
                if (in_array('kuota_terpakai_non_jkn', $kCols, true)) {
                    $sets[] = 'kuota_terpakai_non_jkn = 0';
                }
                if (in_array('nomor_urut_terakhir', $kCols, true)) {
                    $sets[] = 'nomor_urut_terakhir = 0';
                }
                if ($sets !== []) {
                    $db->query('UPDATE kuota_harian SET ' . implode(', ', $sets) . ';');
                }
            }

            // 6. Reset sequence ID pasien agar 8 pasien bersih dimulai rapi dari ID 1
            $db->query("SELECT setval(pg_get_serial_sequence('pasien', 'id'), 1, false);");

            // 7. WAJIB aktifkan kembali seluruh trigger USER sebelum commit
            foreach ($triggerTables as $tbl) {
                $db->query("ALTER TABLE {$tbl} ENABLE TRIGGER USER;");
            }

            $db->transCommit();
            CLI::write('[OK] Seluruh data pasien lama (termasuk pasien_demo) dan transaksi dummy berhasil dibersihkan.', 'green');
        } catch (\Throwable $e) {
            $db->transRollback();
            // Safety fallback: pastikan trigger PMK 24/2022 tetap aktif bila transaksi gagal
            foreach ($triggerTables as $tbl) {
                try {
                    $db->query("ALTER TABLE {$tbl} ENABLE TRIGGER USER;");
                } catch (\Throwable $ignored) {
                }
            }
            CLI::error('[ERROR] Gagal membersihkan data pasien: ' . $e->getMessage());
            return EXIT_ERROR;
        }

        // 8. Jalankan seeder 8 pasien bersih lintas penjamin + sinkron kuota H-0/H-1
        $seeder = Database::seeder();
        $seeder->call('CleanPatientMasterSeeder');

        if (class_exists(\App\Services\QuotaRollingService::class)) {
            $res = (new \App\Services\QuotaRollingService())->ensureRollingWindow(1);
            CLI::write('[OK] Kuota H-0 & H-1 disinkronkan: ' . implode(', ', $res['dates']), 'cyan');
        }

        $totalPasien = (int) $db->table('pasien')->countAllResults();
        $totalAkun   = (int) $db->table('users u')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.kode_role', 'PASIEN')
            ->countAllResults();

        CLI::write("[SELESAI] Total pasien aktif sekarang: {$totalPasien} (<= 10) | Akun portal pasien: {$totalAkun}.", 'green');
        return EXIT_SUCCESS;
    }
}
