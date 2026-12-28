<?php

namespace App\Commands;

use App\Services\Clinical\ClinicalOutboxService;
use App\Services\Clinical\DoctorExamService;
use App\Services\Clinical\EpisodeService;
use App\Services\Clinical\FefoStockService;
use App\Services\Clinical\NurseAssessmentService;
use App\Services\Clinical\PrescriptionService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class QaTitik2VerifyCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'qa:titik2-verify';
    protected $description = 'Uji otomatis TC-T2-01 s.d. TC-T2-10 untuk SIMRS Titik 2 (v2.0)';

    public function run(array $params)
    {
        $db       = Database::connect();
        $epSvc    = new EpisodeService();
        $nurSvc   = new NurseAssessmentService();
        $docSvc   = new DoctorExamService();
        $rxSvc    = new PrescriptionService();
        $fefoSvc  = new FefoStockService();
        $outSvc   = new ClinicalOutboxService();

        $uPrw = $db->table('users')->select('users.*, roles.kode_role')->join('roles', 'roles.id=users.role_id')->where('username', 'perawat_01')->get()->getRowArray();
        $uDok = $db->table('users')->select('users.*, roles.kode_role')->join('roles', 'roles.id=users.role_id')->where('username', 'dokter_01')->get()->getRowArray();
        $uApt = $db->table('users')->select('users.*, roles.kode_role')->join('roles', 'roles.id=users.role_id')->where('username', 'apoteker_01')->get()->getRowArray();

        $pass = 0;
        $fail = 0;
        $assert = function (string $code, bool $cond, string $detail) use (&$pass, &$fail) {
            if ($cond) {
                $pass++;
                CLI::write("[PASS] {$code} — {$detail}", 'green');
            } else {
                $fail++;
                CLI::write("[FAIL] {$code} — {$detail}", 'red');
            }
        };

        // Siapkan 1 registrasi uji CHECKED_IN
        $reg = $db->query("
            SELECT r.id, r.kode_booking, r.pasien_id, j.poliklinik_id, j.dokter_id
            FROM registrasi_antrean r
            JOIN kuota_harian k ON k.id = r.kuota_harian_id
            JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
            LEFT JOIN episode_poli ep ON ep.registrasi_id = r.id
            WHERE r.status_antrean IN ('CHECKED_IN','BOOKED') AND ep.episode_id IS NULL
            ORDER BY r.id DESC LIMIT 1
        ")->getRowArray();

        if (! $reg) {
            CLI::error('Tidak ada registrasi_antrean kosong untuk diuji.');
            return;
        }
        $db->table('registrasi_antrean')->where('id', $reg['id'])->update(['status_antrean' => 'CHECKED_IN']);
        $db->table('user_klinis_mapping')->where('user_id', $uDok['id'])->update(['dokter_id' => $reg['dokter_id'], 'poliklinik_id' => $reg['poliklinik_id']]);
        $db->table('user_klinis_mapping')->where('user_id', $uPrw['id'])->update(['poliklinik_id' => $reg['poliklinik_id']]);

        // --- TC-T2-07: Eskalasi IGD oleh Perawat (SpO2 85%) ---
        $epSvc->listNurseQueue((int) $reg['poliklinik_id']);
        $epRow = $db->table('episode_poli')->where('registrasi_id', $reg['id'])->get()->getRowArray();
        $epId  = (int) $epRow['episode_id'];
        $epSvc->callPatient($epId, $uPrw, '127.0.0.1');
        $critCheck = $nurSvc->saveAndLockAssessment($epId, [
            'sistol' => 110, 'diastol' => 70, 'nadi' => 110, 'suhu' => 37.0, 'rr' => 26, 'spo2' => 85,
            'bb_kg' => 60, 'tb_cm' => 165, 'keluhan_utama' => 'Sesak berat', 'status_konfirmasi_alergi' => 'TIDAK_ADA_ALERGI',
        ], $uPrw, '127.0.0.1');
        $assert('TC-T2-07', ($critCheck['critical_alert'] ?? false) === true, 'SpO2 85% memicu critical_alert untuk ESKALASI_IGD.');

        // --- TC-T2-01 & TC-T2-08: Asesmen normal + Kunci + Addendum + Trigger Block ---
        $zPen = $db->table('master_zat_aktif')->where('nama_zat', 'Penicillin V')->get()->getRowArray();
        $resAses = $nurSvc->saveAndLockAssessment($epId, [
            'sistol' => 120, 'diastol' => 80, 'nadi' => 80, 'suhu' => 36.6, 'rr' => 18, 'spo2' => 98,
            'bb_kg' => 65, 'tb_cm' => 170, 'keluhan_utama' => 'Batuk demam',
            'status_hamil' => 'TIDAK', 'status_menyusui' => 'TIDAK',
            'status_konfirmasi_alergi' => 'ADA_ALERGI',
            'alergi_list' => [['zat_aktif_id' => $zPen['zat_aktif_id'], 'deskripsi_alergen' => 'Penisilin']],
        ], $uPrw, '127.0.0.1');

        $triggerBlocked = false;
        try {
            $db->query("UPDATE asesmen_perawat SET suhu = 39.0 WHERE asesmen_id = ?", [$resAses['asesmen_id']]);
        } catch (\Throwable $e) {
            $triggerBlocked = str_contains($e->getMessage(), 'terkunci permanen');
        }
        $addPrw = $nurSvc->addAddendum($resAses['asesmen_id'], 'Koreksi input', 'Suhu ulang 37.1 C', $uPrw, '127.0.0.1');
        $assert('TC-T2-08A', $triggerBlocked && ! empty($addPrw['addendum_id']), 'Trigger DB menolak UPDATE asesmen terkunci & Addendum Perawat sukses.');

        // --- Pemeriksaan Dokter + Sign + Trigger Anak ---
        $exam = $docSvc->startExam($epId, $uDok, '127.0.0.1');
        $pemId = (int) $exam['pemeriksaan_id'];
        $docSvc->saveSoapDraft($pemId, ['subjektif' => 'Batuk 3 hari', 'objektif' => 'Faring hiperemis', 'asesmen' => 'ISPA', 'plan' => 'Terapi simtomatik'], $uDok);
        $icd10 = $db->table('master_icd10')->where('kode_icd10', 'J06.9')->get()->getRowArray();
        $docSvc->saveClinicalItems($pemId, ['diagnosa' => [['icd10_id' => $icd10['icd10_id'], 'jenis' => 'PRIMER']]], $uDok);
        $docSvc->finishPoliVisit($epId, $uDok, '127.0.0.1');
        $docSvc->signAndLockRme($pemId, $uDok, '127.0.0.1');

        $childBlocked = false;
        try {
            $db->query("DELETE FROM kunjungan_diagnosa WHERE pemeriksaan_id = ?", [$pemId]);
        } catch (\Throwable $e) {
            $childBlocked = str_contains($e->getMessage(), 'terkunci');
        }
        $assert('TC-T2-08B', $childBlocked, 'Trigger DB menolak DELETE pada tabel anak kunjungan_diagnosa saat RME terkunci.');

        // --- TC-T2-02: CDSS Reaksi Silang (Penisilin -> Amoxicillin) & Data Master Kosong ---
        $oAmox = $db->table('master_obat')->where('nama_generik', 'Amoxicillin 500 mg Kaplet')->get()->getRowArray();
        $oVit  = $db->table('master_obat')->where('nama_generik', 'Suplemen Tanpa Aturan Dosis')->get()->getRowArray();
        $oPara = $db->table('master_obat')->where('nama_generik', 'Paracetamol 500 mg Tablet')->get()->getRowArray();

        $cdssCross = $rxSvc->createAndSendOrder($epId, [
            ['obat_id' => $oAmox['obat_id'], 'dosis_per_pakai_mg' => 500, 'frekuensi_per_hari' => 3, 'signa_terstruktur' => '3x1', 'qty_diminta' => 10],
            ['obat_id' => $oVit['obat_id'],  'dosis_per_pakai_mg' => 100, 'frekuensi_per_hari' => 1, 'signa_terstruktur' => '1x1', 'qty_diminta' => 5],
        ], null, $uDok, '127.0.0.1');

        $hasSilang    = ! empty(array_filter($cdssCross['cdss']['findings'] ?? [], fn($f) => $f['jenis_peringatan'] === 'ALERGI_SILANG'));
        $hasUnchecked = ($cdssCross['cdss']['has_unchecked'] ?? false) === true;
        $assert('TC-T2-02', ($cdssCross['blocked_by_cdss'] ?? false) && $hasSilang && $hasUnchecked, 'CDSS memblokir reaksi silang Penisilin-Amoxicillin (422) & menandai Vitamin Uji TIDAK DIPERIKSA.');

        // --- TC-T2-04: Klarifikasi -> Revisi v2 ---
        $rxV1 = $rxSvc->createAndSendOrder($epId, [
            ['obat_id' => $oPara['obat_id'], 'dosis_per_pakai_mg' => 500, 'frekuensi_per_hari' => 3, 'signa_terstruktur' => '3x1', 'qty_diminta' => 10],
        ], null, $uDok, '127.0.0.1');
        $fefoSvc->startReview($rxV1['resep_id'], ['admin' => true, 'farmasetik' => true, 'klinis' => false], $uApt);
        $fefoSvc->requestClarification($rxV1['resep_id'], 'DOSIS', 'Mohon sesuaikan jumlah menjadi 6 tablet', $uApt);
        $rxV2 = $rxSvc->createAndSendOrder($epId, [
            ['obat_id' => $oPara['obat_id'], 'dosis_per_pakai_mg' => 500, 'frekuensi_per_hari' => 3, 'signa_terstruktur' => '3x1', 'qty_diminta' => 6],
        ], null, $uDok, '127.0.0.1', $rxV1['resep_id']);

        $v1Row = $db->table('resep_order')->where('resep_id', $rxV1['resep_id'])->get()->getRowArray();
        $assert('TC-T2-04', $v1Row['status_order'] === 'DIREVISI' && $rxV2['versi_ke'] === 2, 'Klarifikasi -> Revisi v2 menandai v1 DIREVISI & menerbitkan v2.');

        // --- TC-T2-01, TC-T2-05, TC-T2-06: FEFO, Task 7 (obat_siap_at), Serah, Retur & TTL ---
        $rev2 = $fefoSvc->startReview($rxV2['resep_id'], ['admin' => true, 'farmasetik' => true, 'klinis' => true], $uApt);
        $alloc = $fefoSvc->allocateFefo($rev2['dispensing_id'], true, $uApt);
        $ready = $fefoSvc->markMedicineReady($rev2['dispensing_id'], $uApt);
        $disp  = $fefoSvc->dispenseToPatient($rev2['dispensing_id'], 'Minum sesudah makan', $uApt, '127.0.0.1');

        $detRow = $db->table('farmasi_dispensing_detail')->where('dispensing_id', $rev2['dispensing_id'])->get()->getRowArray();
        $ret    = $fefoSvc->processReturn((int) $detRow['disp_detail_id'], 2, 'Pasien sudah punya stok', $uApt, '127.0.0.1');
        $voidCnt = $db->table('billing_charges_draft')->where('episode_id', $epId)->where('status', 'VOID')->countAllResults();
        $assert('TC-T2-01/05', $alloc['success'] && ! empty($ready['obat_siap_at']) && ! empty($disp['diserahkan_at']) && $ret['status_dispensing'] === 'RETUR' && $voidCnt >= 1, 'FEFO -> obat_siap_at (Task 7) -> diserahkan_at -> Retur + baris VOID billing lulus.');

        // --- TC-T2-03: Stress-test 50 proses paralel FEFO pada 2 batch sisa 1 unit (FOR UPDATE + lock_timeout 2s) ---
        $maxConn = (int) ($db->query('SHOW max_connections')->getRowArray()['max_connections'] ?? 100);
        $runTag  = date('YmdHis') . '-' . random_int(100, 999);
        $db->table('master_obat')->insert([
            'kategori_item'  => 'OBAT',
            'kode_kfa'       => null,
            'nama_generik'   => "FEFO Stress Obat {$runTag}",
            'nama_dagang'    => 'StressTest',
            'bentuk_sediaan' => 'Tablet',
            'kekuatan'       => '1 mg',
            'satuan'         => 'Tablet',
            'is_fornas'      => false,
            'harga_jual'     => 1000,
        ]);
        $stressObatId = (int) $db->insertID();

        $db->table('obat_stok_batch')->insert([
            'obat_id'        => $stressObatId,
            'depo_id'        => 1,
            'no_batch'       => "STRESS-B1-{$runTag}",
            'tgl_kadaluarsa' => date('Y-m-d', strtotime('+40 days')),
            'stok_fisik'     => 1,
            'stok_terkunci'  => 0,
        ]);
        $b1Id = (int) $db->insertID();

        $db->table('obat_stok_batch')->insert([
            'obat_id'        => $stressObatId,
            'depo_id'        => 1,
            'no_batch'       => "STRESS-B2-{$runTag}",
            'tgl_kadaluarsa' => date('Y-m-d', strtotime('+80 days')),
            'stok_fisik'     => 1,
            'stok_terkunci'  => 0,
        ]);
        $b2Id = (int) $db->insertID();

        $parallelCount = 50;
        $dispIds       = [];
        $dokId         = (int) $reg['dokter_id'];
        for ($i = 1; $i <= $parallelCount; $i++) {
            $db->table('resep_order')->insert([
                'no_resep'           => "RX-STRESS-{$runTag}-{$i}",
                'episode_id'         => $epId,
                'dokter_id'          => $dokId,
                'versi_ke'           => 1,
                'status_order'       => 'DIKIRIM',
                'tipe_antrean_bpjs'  => 'NON_RACIKAN',
                'no_antrean_farmasi' => 'FS-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'is_locked'          => false,
                'signed_at'          => date('Y-m-d H:i:sP'),
                'integrity_hash'     => hash('sha256', "stress-{$runTag}-{$i}"),
            ]);
            $rId = (int) $db->insertID();
            $db->table('resep_order_item')->insert([
                'resep_id'           => $rId,
                'jenis_item'         => 'NON_RACIKAN',
                'obat_id'            => $stressObatId,
                'dosis_per_pakai_mg' => 1,
                'frekuensi_per_hari' => 1,
                'signa_terstruktur'  => '1x1',
                'durasi_hari'        => 1,
                'qty_diminta'        => 1,
            ]);
            $db->table('resep_order')->where('resep_id', $rId)->update(['is_locked' => true]);
            $db->table('farmasi_dispensing')->insert([
                'resep_id'          => $rId,
                'depo_id'           => 1,
                'apoteker_id'       => (int) $uApt['id'],
                'status_dispensing' => 'DITELAAH',
                'waktu_mulai_telaah' => date('Y-m-d H:i:sP'),
            ]);
            $dispIds[] = (int) $db->insertID();
        }

        // Luncurkan 50 proses PHP CLI paralel dengan barrier waktu agar tabrakan serentak
        $phpBin     = PHP_BINARY;
        $sparkPath  = ROOTPATH . 'spark';
        $startAtMs  = (int) round(microtime(true) * 1000) + 4500;
        $procs      = [];
        $pipesMap   = [];
        $descSpec   = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

        foreach ($dispIds as $dId) {
            $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($sparkPath)
                 . ' test:fefo-one ' . $dId . ' ' . (int) $uApt['id'] . ' 0 ' . $startAtMs;
            $p = proc_open($cmd, $descSpec, $pipes, ROOTPATH);
            if (is_resource($p)) {
                fclose($pipes[0]);
                $procs[$dId]    = $p;
                $pipesMap[$dId] = $pipes;
            }
        }

        $okCount = 0;
        $conflictCount = 0;
        $errorCount = 0;
        $lockTimeoutCount = 0;
        $maxElapsed = 0.0;
        $batchHitIds = [];
        $errorSamples = [];

        foreach ($procs as $dId => $p) {
            $stdout = stream_get_contents($pipesMap[$dId][1]);
            $stderr = stream_get_contents($pipesMap[$dId][2]);
            fclose($pipesMap[$dId][1]);
            fclose($pipesMap[$dId][2]);
            proc_close($p);

            // Ambil baris JSON terakhir (mengabaikan banner CI4 bila ada)
            $lines = array_values(array_filter(array_map('trim', explode("\n", (string) $stdout))));
            $json  = null;
            for ($k = count($lines) - 1; $k >= 0; $k--) {
                if (str_starts_with($lines[$k], '{')) {
                    $decoded = json_decode($lines[$k], true);
                    if (is_array($decoded)) {
                        $json = $decoded;
                        break;
                    }
                }
            }

            if (! $json) {
                $errorCount++;
                if (count($errorSamples) < 3) {
                    $errorSamples[] = "disp#{$dId}: invalid JSON (stdout=" . substr((string) $stdout, 0, 120) . ", stderr=" . substr((string) $stderr, 0, 120) . ')';
                }
                continue;
            }

            $maxElapsed = max($maxElapsed, (float) ($json['elapsed_ms'] ?? 0));
            if (($json['http_status'] ?? 0) === 200 && ($json['success'] ?? false) === true) {
                $okCount++;
                foreach (($json['alokasi'] ?? []) as $al) {
                    $batchHitIds[] = (int) $al['batch_id'];
                }
            } elseif (($json['http_status'] ?? 0) === 409) {
                $conflictCount++;
                if (($json['lock_timeout'] ?? false) === true || str_contains((string) ($json['message'] ?? ''), '3 percobaan')) {
                    $lockTimeoutCount++;
                }
            } else {
                $errorCount++;
                if (count($errorSamples) < 3) {
                    $errorSamples[] = "disp#{$dId}: http={$json['http_status']} msg=" . substr((string) ($json['message'] ?? ''), 0, 120);
                }
            }
        }

        $b1Row = $db->table('obat_stok_batch')->where('batch_id', $b1Id)->get()->getRowArray();
        $b2Row = $db->table('obat_stok_batch')->where('batch_id', $b2Id)->get()->getRowArray();
        $mutReserveCnt = $db->table('mutasi_stok')
            ->where('obat_id', $stressObatId)
            ->where('jenis_mutasi', 'RESERVE')
            ->countAllResults();
        $mutReserveSum = (float) ($db->query(
            "SELECT COALESCE(SUM(qty_delta), 0) AS total FROM mutasi_stok WHERE obat_id = ? AND jenis_mutasi = 'RESERVE'",
            [$stressObatId]
        )->getRowArray()['total'] ?? 0);

        $b1Locked = (float) ($b1Row['stok_terkunci'] ?? -1);
        $b2Locked = (float) ($b2Row['stok_terkunci'] ?? -1);
        $b1Ok     = ((float) $b1Row['stok_fisik'] === 1.0 && $b1Locked === 1.0);
        $b2Ok     = ((float) $b2Row['stok_fisik'] === 1.0 && $b2Locked === 1.0);
        $tc03Pass = ($okCount === 2 && $conflictCount === 48 && $errorCount === 0 && $b1Ok && $b2Ok && $mutReserveCnt === 2 && $mutReserveSum === 2.0);
        $tc03Msg  = "50 proses paralel (max_conn={$maxConn}): {$okCount} HTTP 200, {$conflictCount} HTTP 409 (retry-exhausted={$lockTimeoutCount}), {$errorCount} error, max_elapsed={$maxElapsed}ms, B1(lock={$b1Locked}), B2(lock={$b2Locked}), mutasi_RESERVE={$mutReserveCnt} (sum={$mutReserveSum}).";
        if (! empty($errorSamples)) {
            $tc03Msg .= ' Sample: ' . implode(' | ', $errorSamples);
        }
        $assert('TC-T2-03', $tc03Pass, $tc03Msg);

        // --- TC-T2-03B: Bukti eksplisit SET LOCAL lock_timeout = '2s' memicu SQLSTATE 55P03 (2 sesi PG berbeda) ---
        $cfg     = config('Database')->default;
        $dsn     = sprintf('pgsql:host=%s;port=%d;dbname=%s', $cfg['hostname'], (int) ($cfg['port'] ?: 5432), $cfg['database']);
        $lockPdo = new \PDO($dsn, $cfg['username'], $cfg['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pidLock = (int) $lockPdo->query('SELECT pg_backend_pid()')->fetchColumn();
        $pidMain = (int) ($db->query('SELECT pg_backend_pid() AS pid')->getRowArray()['pid'] ?? 0);

        $lockPdo->beginTransaction();
        $stmtLock = $lockPdo->prepare('SELECT batch_id FROM obat_stok_batch WHERE batch_id = ? FOR UPDATE');
        $stmtLock->execute([$b1Id]);

        $lockTimeoutHit = false;
        $lockElapsedMs  = 0.0;
        $lockErrMsg     = '';
        $tLock          = microtime(true);
        $lockedVal      = $stmtLock->fetchColumn();
        $ltVal          = '';
        try {
            $db->transBegin();
            $db->query("SET LOCAL lock_timeout = '2s'");
            $ltVal = (string) ($db->query('SHOW lock_timeout')->getRowArray()['lock_timeout'] ?? '');
            $tLock = microtime(true);
            $qRes  = $db->query("SELECT batch_id FROM obat_stok_batch WHERE batch_id = ? FOR UPDATE", [$b1Id]);
            $lockElapsedMs = round((microtime(true) - $tLock) * 1000, 1);
            if ($qRes === false) {
                $dbErr          = $db->error();
                $lockErrMsg     = (string) ($dbErr['message'] ?? '');
                $lockTimeoutHit = str_contains($lockErrMsg, '55P03') || str_contains(strtolower($lockErrMsg), 'lock timeout');
                $db->transRollback();
            } else {
                $lockErrMsg = "no-timeout lockedVal={$lockedVal} lt={$ltVal}";
                $db->transCommit();
            }
        } catch (\Throwable $e) {
            $lockElapsedMs  = round((microtime(true) - $tLock) * 1000, 1);
            $lockErrMsg     = $e->getMessage();
            $lockTimeoutHit = str_contains($lockErrMsg, '55P03') || str_contains(strtolower($lockErrMsg), 'lock timeout');
            $db->transRollback();
        } finally {
            $db->resetTransStatus();
            if ($lockPdo->inTransaction()) {
                $lockPdo->rollBack();
            }
            $lockPdo = null;
        }
        $tc03bMsg = "2 koneksi PG (pid_lock={$pidLock}, pid_main={$pidMain}, lt={$ltVal}): SET LOCAL lock_timeout='2s' melempar 55P03 dalam {$lockElapsedMs}ms.";
        if (! $lockTimeoutHit && $lockErrMsg !== '') {
            $tc03bMsg .= ' err=' . substr($lockErrMsg, 0, 180);
        }
        $assert('TC-T2-03B', $pidLock !== $pidMain && $lockTimeoutHit && $lockElapsedMs >= 1800 && $lockElapsedMs <= 3500, $tc03bMsg);

        // --- TC-T2-06: Simulasi eksplisit lock_expires_at lewat 4 jam -> php spark pharmacy:release-expired ---
        $db->table('master_obat')->insert([
            'kategori_item'  => 'OBAT',
            'kode_kfa'       => null,
            'nama_generik'   => "FEFO TTL Obat {$runTag}",
            'nama_dagang'    => 'TtlTest',
            'bentuk_sediaan' => 'Tablet',
            'kekuatan'       => '5 mg',
            'satuan'         => 'Tablet',
            'is_fornas'      => false,
            'harga_jual'     => 1500,
        ]);
        $ttlObatId = (int) $db->insertID();
        $db->table('obat_stok_batch')->insert([
            'obat_id'        => $ttlObatId,
            'depo_id'        => 1,
            'no_batch'       => "TTL-B1-{$runTag}",
            'tgl_kadaluarsa' => date('Y-m-d', strtotime('+60 days')),
            'stok_fisik'     => 5,
            'stok_terkunci'  => 0,
        ]);
        $ttlBatchId = (int) $db->insertID();

        $db->table('resep_order')->insert([
            'no_resep'           => "RX-TTL-{$runTag}",
            'episode_id'         => $epId,
            'dokter_id'          => $dokId,
            'versi_ke'           => 1,
            'status_order'       => 'DIKIRIM',
            'tipe_antrean_bpjs'  => 'NON_RACIKAN',
            'no_antrean_farmasi' => 'FT-001',
            'is_locked'          => false,
            'signed_at'          => date('Y-m-d H:i:sP'),
            'integrity_hash'     => hash('sha256', "ttl-{$runTag}"),
        ]);
        $ttlResepId = (int) $db->insertID();
        $db->table('resep_order_item')->insert([
            'resep_id'           => $ttlResepId,
            'jenis_item'         => 'NON_RACIKAN',
            'obat_id'            => $ttlObatId,
            'dosis_per_pakai_mg' => 5,
            'frekuensi_per_hari' => 1,
            'signa_terstruktur'  => '1x1',
            'durasi_hari'        => 3,
            'qty_diminta'        => 3,
        ]);
        $db->table('resep_order')->where('resep_id', $ttlResepId)->update(['is_locked' => true]);
        $db->table('farmasi_dispensing')->insert([
            'resep_id'           => $ttlResepId,
            'depo_id'            => 1,
            'apoteker_id'        => (int) $uApt['id'],
            'status_dispensing'  => 'DITELAAH',
            'waktu_mulai_telaah' => date('Y-m-d H:i:sP'),
        ]);
        $ttlDispId = (int) $db->insertID();

        $ttlAlloc = $fefoSvc->allocateFefo($ttlDispId, false, $uApt);
        $lockedBefore = (float) $db->table('obat_stok_batch')->where('batch_id', $ttlBatchId)->get()->getRowArray()['stok_terkunci'];

        // Backdate lock_expires_at melewati 4 jam
        $db->query(
            "UPDATE farmasi_dispensing SET lock_expires_at = CURRENT_TIMESTAMP - INTERVAL '4 hours 1 minute' WHERE dispensing_id = ?",
            [$ttlDispId]
        );

        // Jalankan CLI resmi: php spark pharmacy:release-expired
        $relCmd    = escapeshellarg($phpBin) . ' ' . escapeshellarg($sparkPath) . ' pharmacy:release-expired';
        $relOut    = [];
        $relExit   = 0;
        exec($relCmd, $relOut, $relExit);

        $ttlDispAfter  = $db->table('farmasi_dispensing')->where('dispensing_id', $ttlDispId)->get()->getRowArray();
        $ttlDetAfter   = $db->table('farmasi_dispensing_detail')->where('dispensing_id', $ttlDispId)->get()->getRowArray();
        $ttlBatchAfter = $db->table('obat_stok_batch')->where('batch_id', $ttlBatchId)->get()->getRowArray();
        $ttlMutRel     = $db->table('mutasi_stok')
            ->where('batch_id', $ttlBatchId)
            ->where('ref_type', 'CRON_TTL')
            ->where('ref_id', $ttlDispId)
            ->where('jenis_mutasi', 'RELEASE_EXPIRED')
            ->get()->getRowArray();
        $ttlHist       = $db->table('klinis_status_history')
            ->where('domain', 'DISPENSING')
            ->where('ref_id', $ttlDispId)
            ->where('from_state', 'DISIAPKAN')
            ->where('to_state', 'KEDALUWARSA')
            ->get()->getRowArray();

        $tc06Pass = (
            ($ttlAlloc['success'] ?? false) === true
            && $lockedBefore === 3.0
            && $relExit === 0
            && ($ttlDispAfter['status_dispensing'] ?? '') === 'KEDALUWARSA'
            && (float) ($ttlDetAfter['qty_terkunci'] ?? -1) === 0.0
            && (float) ($ttlBatchAfter['stok_terkunci'] ?? -1) === 0.0
            && ! empty($ttlMutRel)
            && (float) ($ttlMutRel['qty_delta'] ?? 0) === -3.0
            && ! empty($ttlHist)
        );
        $assert('TC-T2-06', $tc06Pass, "TTL >4 jam -> pharmacy:release-expired (exit={$relExit}): status={$ttlDispAfter['status_dispensing']}, lock {$lockedBefore}->{$ttlBatchAfter['stok_terkunci']}, mutasi=RELEASE_EXPIRED (delta=" . ($ttlMutRel['qty_delta'] ?? 'NULL') . ').');

        // --- TC-T2-09 & TC-T2-10: Outbox FIFO AES-256-GCM + BLOCKED_DEPENDENCY + Recovery ---
        $firstOut = $db->table('bridging_outbox')->where('kode_booking', $reg['kode_booking'])->where('target_sistem', 'BPJS_ANTROL')->orderBy('sequence_no', 'ASC')->get()->getRowArray();
        $db->table('bridging_outbox')->where('outbox_id', $firstOut['outbox_id'])->update(['status' => 'DEAD_LETTER', 'retry_count' => 5]);
        $outSvc->processBatch(false, 50);
        $blockedCnt = $db->table('bridging_outbox')->where('kode_booking', $reg['kode_booking'])->where('target_sistem', 'BPJS_ANTROL')->where('status', 'BLOCKED_DEPENDENCY')->countAllResults();

        $outSvc->retriggerDeadLetter((int) $firstOut['outbox_id']);
        $outSvc->processBatch(false, 50);
        $sentCnt = $db->table('bridging_outbox')->where('kode_booking', $reg['kode_booking'])->where('target_sistem', 'BPJS_ANTROL')->where('status', 'SENT')->countAllResults();
        $assert('TC-T2-09/10', $blockedCnt >= 1 && $sentCnt >= 2, "DEAD_LETTER menahan {$blockedCnt} task belakang (BLOCKED_DEPENDENCY), lalu Re-Trigger mengirim {$sentCnt} task berantai 100% SENT.");

        CLI::write("=== HASIL QA TITIK 2: {$pass} PASS | {$fail} FAIL ===", $fail === 0 ? 'green' : 'red');
        return $fail === 0 ? 0 : 1;
    }
}
