<?php

namespace App\Commands;

use App\Services\DoctorWorkspaceService;
use App\Services\NurseStationService;
use App\Services\VisualScreeningService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\AccessPolicy;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class QaSkriningVisualCommand extends BaseCommand
{
    protected $group       = 'SIMRS QA';
    protected $name        = 'qa:skrining-visual';
    protected $description = 'Verifikasi otomatis Skrining Visual & PPI (scoring, AccessPolicy, prioritas antrean perawat, propagasi dokter, trigger anti-delete & lock).';

    public function run(array $params)
    {
        $db      = Database::connect();
        $svc     = new VisualScreeningService();
        $nurseSv = new NurseStationService();
        $docSv   = new DoctorWorkspaceService();
        $tz      = new DateTimeZone('Asia/Jakarta');
        $today   = (new DateTimeImmutable('now', $tz))->format('Y-m-d');

        $pass = 0;
        $fail = 0;
        $assert = static function (string $code, bool $ok, string $msg) use (&$pass, &$fail): void {
            if ($ok) {
                $pass++;
                CLI::write("  [PASS] {$code} - {$msg}", 'green');
            } else {
                $fail++;
                CLI::write("  [FAIL] {$code} - {$msg}", 'red');
            }
        };

        CLI::write('========================================================================', 'cyan');
        CLI::write('  SIMRS QA - VERIFIKASI SKRINING VISUAL & RISIKO CEPAT (APK/PPI)', 'cyan');
        CLI::write('========================================================================', 'cyan');

        // 1. Uji evaluasi deterministik HIJAU / KUNING (PPI / lemah / luka) / MERAH (IGD)
        $eHijau = $svc->evaluateFlags([]);
        $ePpi   = $svc->evaluateFlags(['gejala_infeksi_ppi' => true]);
        $eLemah = $svc->evaluateFlags(['tampak_lemah_risiko_jatuh' => true]);
        $eLuka  = $svc->evaluateFlags(['riwayat_luka_trauma' => true]);
        $eMerah = $svc->evaluateFlags(['tanda_gawat_darurat' => true, 'gejala_infeksi_ppi' => true]);
        $assert(
            'SV-01',
            $eHijau['tingkat_urgensi'] === 'HIJAU' && $eHijau['prioritas_antrean'] === 0
            && $ePpi['tingkat_urgensi'] === 'KUNING' && $ePpi['perlu_isolasi_ppi'] === true && $ePpi['prioritas_antrean'] === 1
            && $eLemah['tingkat_urgensi'] === 'KUNING' && $eLuka['tingkat_urgensi'] === 'KUNING'
            && $eMerah['tingkat_urgensi'] === 'MERAH' && $eMerah['rekomendasi_igd'] === true && $eMerah['prioritas_antrean'] === 2,
            'Evaluasi deterministik HIJAU / KUNING (PPI/Lemah/Luka) / MERAH (IGD) akurat.'
        );

        // 2. Uji AccessPolicy Zero Cross-Role
        $loketRule = AccessPolicy::matchRule('/api/loket/skrining-visual');
        $loketShow = AccessPolicy::matchRule('/api/loket/skrining-visual/123');
        $apmRule   = AccessPolicy::matchRule('/api/apm/skrining-visual');
        $assert(
            'SV-02',
            $loketRule !== null && $loketRule['roles'] === ['ADMISI'] && in_array('POST', $loketRule['methods'], true) && in_array('GET', $loketRule['methods'], true)
            && $loketShow !== null && $loketShow['roles'] === ['ADMISI']
            && $apmRule !== null && $apmRule['roles'] === ['APM_KIOSK'] && $apmRule['methods'] === ['POST'],
            'AccessPolicy mengisolasi /api/loket/skrining-visual (ADMISI) & /api/apm/skrining-visual (APM_KIOSK).'
        );

        // Prasyarat user ADMISI, APM_KIOSK, dan referensi master
        $admisi = $db->table('users')
            ->select('users.id, roles.kode_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('roles.kode_role', 'ADMISI')
            ->get()->getRowArray();

        $apm = $db->table('users')
            ->select('users.id, roles.kode_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('roles.kode_role', 'APM_KIOSK')
            ->get()->getRowArray();

        $jadwal = $db->table('jadwal_dokter')
            ->select('id, poliklinik_id, dokter_id')
            ->orderBy('id', 'ASC')
            ->get()->getRowArray();

        $penjamin = $db->table('penjamin')->orderBy('id', 'ASC')->get()->getRowArray();

        if (! $admisi || ! $apm || ! $jadwal || ! $penjamin) {
            $assert('SV-PRE', false, 'Prasyarat data master (ADMISI, APM_KIOSK, jadwal_dokter, penjamin) tidak lengkap.');
            CLI::write("=== HASIL QA SKRINING VISUAL: {$pass} PASS | {$fail} FAIL ===", 'red');
            return EXIT_ERROR;
        }

        // Gunakan CI4 transBegin() agar nested transBegin/transCommit di service TIDAK memutus transaksi terluar
        $db->transBegin();
        try {
            $nowSql = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
            $suffix = (string) random_int(100000, 999999);

            // Pastikan ada kuota_harian hari ini (di dalam transaksi agar ikut ter-rollback)
            $kuota = $db->table('kuota_harian k')
                ->select('k.id AS kuota_id, k.tgl_periksa, j.poliklinik_id, j.dokter_id')
                ->join('jadwal_dokter j', 'j.id = k.jadwal_dokter_id')
                ->where('k.tgl_periksa', $today)
                ->orderBy('k.id', 'ASC')
                ->get()->getRowArray();

            if (! $kuota) {
                $db->table('kuota_harian')->insert([
                    'jadwal_dokter_id'       => (int) $jadwal['id'],
                    'tgl_periksa'            => $today,
                    'kuota_maks_jkn'         => 20,
                    'kuota_terpakai_jkn'     => 0,
                    'kuota_maks_non_jkn'     => 20,
                    'kuota_terpakai_non_jkn' => 0,
                    'nomor_urut_terakhir'    => 0,
                    'status_kuota'           => 'BUKA',
                ]);
                $kuota = [
                    'kuota_id'      => (int) $db->insertID(),
                    'tgl_periksa'   => $today,
                    'poliklinik_id' => (int) $jadwal['poliklinik_id'],
                    'dokter_id'     => (int) $jadwal['dokter_id'],
                ];
            }

            // Buat 2 pasien sementara khusus uji
            $db->table('pasien')->insert([
                'no_rm'         => 'QASV1-' . $suffix,
                'nama_lengkap'  => 'QA Skrining Reguler',
                'tgl_lahir'     => '1995-05-10',
                'jenis_kelamin' => 'L',
                'status_pasien' => 'AKTIF',
                'created_at'    => $nowSql,
            ]);
            $p1 = (int) $db->insertID();

            $db->table('pasien')->insert([
                'no_rm'         => 'QASV2-' . $suffix,
                'nama_lengkap'  => 'QA Skrining Prioritas',
                'tgl_lahir'     => '1992-03-12',
                'jenis_kelamin' => 'P',
                'status_pasien' => 'AKTIF',
                'created_at'    => $nowSql,
            ]);
            $p2 = (int) $db->insertID();

            // Registrasi 1 (lebih awal, HIJAU) & Registrasi 2 (lebih akhir, KUNING/PPI)
            $db->table('registrasi_antrean')->insert([
                'no_rawat'           => 'QASV/1/' . $suffix,
                'kode_booking'       => 'QASV1' . $suffix,
                'pasien_id'          => $p1,
                'kuota_harian_id'    => (int) $kuota['kuota_id'],
                'penjamin_id'        => (int) $penjamin['id'],
                'kanal_daftar'       => 'LOKET',
                'jenis_kunjungan'    => 1,
                'nomor_antrean_poli' => 'Q001',
                'estimasi_dilayani'  => $nowSql,
                'waktu_checkin'      => $nowSql,
                'status_antrean'     => 'CHECKED_IN',
                'created_at'         => $nowSql,
            ]);
            $reg1 = (int) $db->insertID();

            $db->table('registrasi_antrean')->insert([
                'no_rawat'           => 'QASV/2/' . $suffix,
                'kode_booking'       => 'QASV2' . $suffix,
                'pasien_id'          => $p2,
                'kuota_harian_id'    => (int) $kuota['kuota_id'],
                'penjamin_id'        => (int) $penjamin['id'],
                'kanal_daftar'       => 'APM',
                'jenis_kunjungan'    => 1,
                'nomor_antrean_poli' => 'Q002',
                'estimasi_dilayani'  => $nowSql,
                'waktu_checkin'      => $nowSql,
                'status_antrean'     => 'CHECKED_IN',
                'created_at'         => $nowSql,
            ]);
            $reg2 = (int) $db->insertID();

            $db->table('episode_poli')->insert([
                'kunjungan_id'   => $reg1,
                'poli_id'        => (int) $kuota['poliklinik_id'],
                'dokter_id'      => (int) $kuota['dokter_id'],
                'jenis_episode'  => 'UTAMA',
                'status_episode' => 'MENUNGGU_PERAWAT',
                'created_at'     => $nowSql,
            ]);
            $ep1 = (int) $db->insertID();

            $db->table('episode_poli')->insert([
                'kunjungan_id'   => $reg2,
                'poli_id'        => (int) $kuota['poliklinik_id'],
                'dokter_id'      => (int) $kuota['dokter_id'],
                'jenis_episode'  => 'UTAMA',
                'status_episode' => 'MENUNGGU_PERAWAT',
                'created_at'     => $nowSql,
            ]);
            $ep2 = (int) $db->insertID();

            // 3. Uji MERAH menahan simpan tanpa konfirmasi eksplisit
            $hold = $svc->recordForRegistration($reg2, 'ADMISI', ['tanda_gawat_darurat' => true], $admisi, '127.0.0.1');
            $assert('SV-03', ($hold['saved'] ?? true) === false && ($hold['igd_alert'] ?? false) === true, 'Flag MERAH memunculkan igd_alert dan menahan penyimpanan tanpa konfirmasi.');

            // 4. Simpan HIJAU pada reg1 (ADMISI) & KUNING (PPI + Lemah) pada reg2 (APM_KIOSK)
            $saved1 = $svc->recordForRegistration($reg1, 'ADMISI', [], $admisi, '127.0.0.1');
            $saved2 = $svc->recordForRegistration($reg2, 'APM_KIOSK', [
                'gejala_infeksi_ppi'        => true,
                'tampak_lemah_risiko_jatuh' => true,
                'catatan_singkat'           => 'Batuk & demam, sudah diberi masker di APM',
            ], $apm, '127.0.0.1');

            $auditCnt = $db->table('audit_logs')
                ->where('nama_tabel', 'skrining_visual_awal')
                ->whereIn('record_id', [(int) $saved1['skrining_id'], (int) $saved2['skrining_id']])
                ->countAllResults();

            $assert(
                'SV-04',
                ($saved1['saved'] ?? false) === true && ($saved1['hasil']['tingkat_urgensi'] ?? '') === 'HIJAU'
                && ($saved2['saved'] ?? false) === true && ($saved2['hasil']['tingkat_urgensi'] ?? '') === 'KUNING'
                && ($saved2['sumber_kanal'] ?? '') === 'APM_KIOSK' && $auditCnt === 2,
                'Simpan kanal ADMISI & APM_KIOSK sukses beserta audit_logs (SKRINING_CREATE <= 20 char).'
            );

            // 5. Uji urutan prioritas di NurseStationService (KUNING wajib di atas HIJAU)
            $qData = $nurseSv->syncAndGetQueue(['id' => 0], 'MENUNGGU_PERAWAT');
            $ids   = array_map(static fn ($r) => (int) $r['episode_id'], $qData['items']);
            $pos1  = array_search($ep1, $ids, true);
            $pos2  = array_search($ep2, $ids, true);
            $assert(
                'SV-05',
                $pos1 !== false && $pos2 !== false && $pos2 < $pos1,
                "Antrean Nurse Station memprioritaskan pasien KUNING (idx {$pos2}) di atas HIJAU (idx {$pos1})."
            );

            // 6. Uji propagasi read-only ke DoctorWorkspaceService::openEpisode (sticky_banner + risk_alerts)
            $db->table('episode_poli')->where('episode_id', $ep2)->update(['status_episode' => 'PERIKSA_DOKTER']);
            $docRes = $docSv->openEpisode($ep2, ['id' => 0, 'kode_role' => 'DOKTER'], '127.0.0.1');
            $risks  = $docRes['data']['risk_alerts'] ?? [];
            $sbSv   = $docRes['data']['sticky_banner']['skrining_visual'] ?? null;
            $hasPpi = false;
            foreach ($risks as $rk) {
                if (str_contains((string) $rk, 'ISOLASI PPI')) {
                    $hasPpi = true;
                }
            }
            $assert(
                'SV-06',
                ($docRes['ok'] ?? false) === true && $hasPpi && is_array($sbSv) && ($sbSv['perlu_isolasi_ppi'] ?? false) === true,
                'DoctorWorkspaceService menampilkan flag Isolasi PPI (read-only) di sticky_banner & risk_alerts.'
            );

            // 7. Uji Trigger PostgreSQL anti-DELETE (PMK 24/2022) memakai SAVEPOINT
            $delBlocked = false;
            $delMsg     = '';
            $db->query('SAVEPOINT sp_del');
            try {
                $okDel = $db->query('DELETE FROM skrining_visual_awal WHERE registrasi_id = ?', [$reg2]);
                if ($okDel === false) {
                    $delMsg     = (string) ($db->error()['message'] ?? '');
                    $delBlocked = str_contains($delMsg, 'dilarang');
                }
            } catch (Throwable $e) {
                $delMsg     = $e->getMessage();
                $delBlocked = str_contains($delMsg, 'dilarang');
            }
            $db->query('ROLLBACK TO SAVEPOINT sp_del');
            $assert('SV-07', $delBlocked, 'Trigger PostgreSQL menolak DELETE permanen skrining_visual_awal (PMK 24/2022).' . ($delBlocked ? '' : " [msg={$delMsg}]"));

            // 8. Uji Trigger PostgreSQL kunci UPDATE setelah episode_poli <> MENUNGGU_PERAWAT
            $updBlocked = false;
            $updMsg     = '';
            $db->query('SAVEPOINT sp_upd');
            try {
                $okUpd = $db->query('UPDATE skrining_visual_awal SET catatan_singkat = ? WHERE registrasi_id = ?', ['Ubah ilegal', $reg2]);
                if ($okUpd === false) {
                    $updMsg     = (string) ($db->error()['message'] ?? '');
                    $updBlocked = str_contains($updMsg, 'terkunci');
                }
            } catch (Throwable $e) {
                $updMsg     = $e->getMessage();
                $updBlocked = str_contains($updMsg, 'terkunci');
            }
            $db->query('ROLLBACK TO SAVEPOINT sp_upd');
            $assert('SV-08', $updBlocked, 'Trigger PostgreSQL mengunci UPDATE skrining_visual_awal setelah pasien dipanggil.' . ($updBlocked ? '' : " [msg={$updMsg}]"));
        } catch (Throwable $e) {
            $assert('SV-ERR', false, 'Exception selama uji transaksi: ' . $e->getMessage());
        } finally {
            $db->transRollback();
        }

        CLI::write("=== HASIL QA SKRINING VISUAL: {$pass} PASS | {$fail} FAIL ===", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
