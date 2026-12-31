<?php

namespace App\Commands;

use App\Services\Clinical\TtvHistoryService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\AccessPolicy;
use Config\Database;

class QaTtvRiwayatCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'qa:ttv-riwayat';
    protected $description = 'Uji lengkap Riwayat TTV (parameter klinis, antropometri, AVPU/GCS, indikasi admisi, copy-forward, format salin, & immutability PMK 24/2022)';

    public function run(array $params)
    {
        $db  = Database::connect();
        $svc = new TtvHistoryService();

        $pass   = 0;
        $fail   = 0;
        $assert = static function (string $code, bool $ok, string $msg) use (&$pass, &$fail): void {
            if ($ok) {
                $pass++;
                CLI::write("[PASS] {$code} — {$msg}", 'green');
            } else {
                $fail++;
                CLI::write("[FAIL] {$code} — {$msg}", 'red');
            }
        };

        $perawat = $db->table('users u')->select('u.*, r.kode_role')->join('roles r', 'r.id = u.role_id')->where('r.kode_role', 'PERAWAT')->get()->getRowArray();
        $pasien  = $db->table('pasien')->where('merged_to_id IS NULL', null, false)->orderBy('id', 'ASC')->get()->getRowArray();
        if (! $perawat || ! $pasien) {
            CLI::error('Data PERAWAT atau PASIEN tidak ditemukan.');
            return EXIT_ERROR;
        }
        $pid = (int) $pasien['id'];

        // 1. Validasi tolak data tidak fisiologis (diastolik >= sistolik & O2 tanpa flow)
        $badRejected = false;
        try {
            $svc->recordValidatedTtv([
                'pasien_id' => $pid, 'td_sistolik' => 90, 'td_diastolik' => 110,
                'nadi_bpm' => 80, 'rr_per_menit' => 18, 'suhu_c' => 36.6, 'spo2_persen' => 98,
            ], $perawat, '127.0.0.1');
        } catch (\Throwable) {
            $badRejected = true;
        }
        $o2Rejected = false;
        try {
            $svc->recordValidatedTtv([
                'pasien_id' => $pid, 'td_sistolik' => 120, 'td_diastolik' => 80,
                'nadi_bpm' => 80, 'rr_per_menit' => 18, 'suhu_c' => 36.6, 'spo2_persen' => 96,
                'status_oksigen' => 'NASAL_KANUL', 'o2_flow_lpm' => '',
            ], $perawat, '127.0.0.1');
        } catch (\Throwable) {
            $o2Rejected = true;
        }
        $assert('TTV-01', $badRejected && $o2Rejected, 'Validasi klinis menolak input TTV tidak fisiologis (diastolik >= sistolik & O2 tanpa flow L/mnt).');

        // 2. Simpan TTV lengkap (parameter utama + antropometri + nyeri + AVPU/GCS + LK/LILA + metadata)
        $rec = $svc->recordValidatedTtv([
            'pasien_id'         => $pid,
            'td_sistolik'       => 128,
            'td_diastolik'      => 82,
            'posisi_td'         => 'DUDUK',
            'nadi_bpm'          => 84,
            'irama_nadi'        => 'TERATUR',
            'kekuatan_nadi'     => 'KUAT',
            'rr_per_menit'      => 18,
            'suhu_c'            => 36.8,
            'lokasi_suhu'       => 'AKSILA',
            'spo2_persen'       => 98,
            'status_oksigen'    => 'NASAL_KANUL',
            'o2_flow_lpm'       => 2.0,
            'bb_kg'             => 65.0,
            'tb_cm'             => 170.0,
            'skor_nyeri'        => 3,
            'metode_nyeri'      => 'NRS',
            'lokasi_nyeri'      => 'Ulu hati',
            'kesadaran_avpu'    => 'ALERT',
            'gcs_e'             => 4,
            'gcs_v'             => 5,
            'gcs_m'             => 6,
            'lingkar_lengan_cm' => 27.5,
            'unit_layanan'      => 'Poli Penyakit Dalam',
            'indikasi_admisi'   => '[REGULER / JALAN_SENDIRI] Kontrol rutin hipertensi',
            'catatan_kondisi'   => 'Pasien baru saja berjalan cepat menuju nurse station',
        ], $perawat, '127.0.0.1');

        $ttvId = (int) ($rec['ttv_id'] ?? 0);
        $assert('TTV-02', $ttvId > 0 && abs((float) $rec['imt'] - 22.49) < 0.05 && (int) $rec['gcs_total'] === 15, 'Penyimpanan TTV lengkap otomatis menghitung IMT (22.49) & GCS total (15).');

        // 3. Endpoint Copy-Forward mengembalikan tombol label (Nama · Tanggal) & payload valid
        $cf = $svc->getLatestValidForCopyForward($pid);
        $assert(
            'TTV-03',
            ($cf['has_valid_history'] ?? false) === true
                && str_contains((string) ($cf['latest']['button_label'] ?? ''), (string) $pasien['nama_lengkap'])
                && str_contains((string) ($cf['latest']['copy_text'] ?? ''), '=== RIWAYAT TANDA-TANDA VITAL (TTV) ==='),
            'Copy-Forward aktif hanya untuk data valid, menyertakan label Nama · Tanggal & format teks salin.'
        );

        // 4. Trigger PostgreSQL menolak UPDATE dan DELETE (Immutability PMK 24/2022)
        $updBlocked = false;
        $delBlocked = false;
        try {
            $db->query('UPDATE ttv_riwayat_log SET td_sistolik = 120 WHERE ttv_id = ?', [$ttvId]);
        } catch (\Throwable) {
            $updBlocked = true;
        }
        try {
            $db->query('DELETE FROM ttv_riwayat_log WHERE ttv_id = ?', [$ttvId]);
        } catch (\Throwable) {
            $delBlocked = true;
        }
        $assert('TTV-04', $updBlocked && $delBlocked, 'Trigger PostgreSQL menolak UPDATE dan DELETE pada ttv_riwayat_log (PMK 24/2022).');

        // 5. Menu Aside /riwayat-ttv & RBAC terdaftar untuk PERAWAT, DOKTER, APOTEKER, ADMIN dan diblokir untuk PASIEN
        $rule     = AccessPolicy::matchRule('/riwayat-ttv');
        $ruleInd  = AccessPolicy::matchRule('/api/loket/indikasi');
        $ruleLast = AccessPolicy::matchRule('/api/ttv/terakhir/1');
        $roles    = $rule['roles'] ?? [];
        $methods  = $rule['methods'] ?? [];
        $policyOk = in_array('PERAWAT', $roles, true)
            && in_array('DOKTER', $roles, true)
            && in_array('APOTEKER', $roles, true)
            && in_array('ADMIN', $roles, true)
            && ! in_array('PASIEN', $roles, true)
            && $methods === ['GET', 'HEAD']
            && ($ruleInd['roles'] ?? []) === ['ADMISI']
            && in_array('PERAWAT', $ruleLast['roles'] ?? [], true)
            && in_array('DOKTER', $ruleLast['roles'] ?? [], true);
        $assert('TTV-05', $policyOk, 'RBAC /riwayat-ttv (read-only), /api/ttv/terakhir, dan /api/loket/indikasi sesuai matriks keamanan.');

        // 6. Bersihkan entri QA khusus (non-production) agar tabel bersih pasca-uji otomatis
        if (defined('ENVIRONMENT') && ENVIRONMENT !== 'production' && $ttvId > 0) {
            $db->query('ALTER TABLE ttv_riwayat_log DISABLE TRIGGER trg_immutable_ttv_riwayat;');
            $db->query('DELETE FROM ttv_riwayat_log WHERE ttv_id = ?', [$ttvId]);
            $db->query('ALTER TABLE ttv_riwayat_log ENABLE TRIGGER trg_immutable_ttv_riwayat;');
            if ($db->tableExists('audit_logs')) {
                $db->query("DELETE FROM audit_logs WHERE nama_tabel = 'ttv_riwayat_log' AND record_id = ?", [$ttvId]);
            }
        }

        CLI::write("=== HASIL QA RIWAYAT TTV: {$pass} PASS | {$fail} FAIL ===", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
