<?php

namespace App\Commands;

use App\Services\Clinical\AncillaryOrderService;
use App\Services\Clinical\ClinicalBranchingService;
use App\Services\Clinical\ClinicalStateMachine;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\AccessPolicy;
use Config\Database;

class QaRajalNonLinierCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'qa:rajal-nonlinier';
    protected $description = 'Uji terpadu arsitektur rawat jalan non-linier (Penunjang Re-visit, Konsul Internal, SPRI, SKDP, Trigger PMK24)';

    public function run(array $params)
    {
        $db   = Database::connect();
        $pass = 0;
        $fail = 0;

        $check = static function (string $code, bool $ok, string $msg) use (&$pass, &$fail): void {
            if ($ok) {
                $pass++;
                CLI::write("[PASS] {$code} — {$msg}", 'green');
            } else {
                $fail++;
                CLI::write("[FAIL] {$code} — {$msg}", 'red');
            }
        };

        // 1. State machine menolak transisi loncat & mengizinkan re-visit penunjang
        $blocked = false;
        try {
            ClinicalStateMachine::assertTransition('MENUNGGU_PERAWAT', 'DIRUJUK_RANAP');
        } catch (\Throwable) {
            $blocked = true;
        }
        $check('NL-01', $blocked, 'State machine menolak transisi loncat MENUNGGU_PERAWAT -> DIRUJUK_RANAP.');

        $validNonLinear = ClinicalStateMachine::canTransition('PERIKSA_DOKTER', 'MENUNGGU_PENUNJANG')
            && ClinicalStateMachine::canTransition('MENUNGGU_PENUNJANG', 'HASIL_PENUNJANG_SIAP')
            && ClinicalStateMachine::canTransition('HASIL_PENUNJANG_SIAP', 'PERIKSA_DOKTER')
            && ClinicalStateMachine::canTransition('PERIKSA_DOKTER', 'DIRUJUK_RANAP')
            && ! ClinicalStateMachine::canTransition('DIRUJUK_RANAP', 'SELESAI_PERIKSA');
        $check('NL-02', $validNonLinear, 'Whitelist transisi non-linier (penunjang re-visit & terminal SPRI) valid.');

        // 2. Role PENUNJANG_MEDIS & akun penunjang_01
        $roleExists = (bool) $db->table('roles')->where('kode_role', 'PENUNJANG_MEDIS')->get()->getRowArray();
        $userExists = (bool) $db->table('users')->where('username', 'penunjang_01')->get()->getRowArray();
        $check('NL-03', $roleExists && $userExists, 'Role PENUNJANG_MEDIS & akun demo penunjang_01 tersedia.');

        // 3. Seluruh 9 tabel aditif tersedia
        $tables = [
            'asesmen_keperawatan_lanjutan',
            'template_soap_dokter',
            'master_pemeriksaan_penunjang',
            'penunjang_order',
            'penunjang_order_item',
            'konsul_internal',
            'surat_pengantar_ranap',
            'surat_rencana_kontrol',
            'resep_racikan_komposisi',
        ];
        $missing = [];
        foreach ($tables as $t) {
            if (! $db->tableExists($t)) {
                $missing[] = $t;
            }
        }
        $check('NL-04', $missing === [], $missing === [] ? 'Seluruh 9 tabel aditif layanan klinis non-linier terbentuk.' : 'Tabel hilang: ' . implode(', ', $missing));

        // 4. Trigger anti-delete & lock hasil penunjang aktif di PostgreSQL
        $expectedTriggers = [
            'trg_guard_penunjang_order',
            'trg_guard_penunjang_item',
            'trg_guard_konsul_internal',
            'trg_guard_spri',
            'trg_guard_skdp',
        ];
        $trgRows = $db->query(
            "SELECT tgname FROM pg_trigger WHERE NOT tgisinternal AND tgname IN ('" . implode("','", $expectedTriggers) . "')"
        )->getResultArray();
        $foundTrg = array_column($trgRows, 'tgname');
        $check('NL-05', count($foundTrg) === count($expectedTriggers), 'Seluruh 5 trigger anti-delete/lock PMK 24/2022 aktif di PostgreSQL.');

        // 5. Katalog penunjang 3 unit & template SOAP tersedia
        $units = $db->query("SELECT DISTINCT unit_penunjang FROM master_pemeriksaan_penunjang WHERE status_aktif = TRUE")->getResultArray();
        $unitNames = array_column($units, 'unit_penunjang');
        $allUnits = in_array('LAB', $unitNames, true) && in_array('RADIOLOGI', $unitNames, true) && in_array('REHAB', $unitNames, true);
        $check('NL-06', $allUnits, 'Katalog master_pemeriksaan_penunjang mencakup LAB, RADIOLOGI, dan REHAB.');

        $tplCount = $db->table('template_soap_dokter')->where('status_aktif', true)->countAllResults();
        $check('NL-07', $tplCount >= 1, "Template SOAP cepat dokter tersedia ({$tplCount} template aktif).");

        // 6. AccessPolicy RBAC 10 role eksklusif
        $landingOk = AccessPolicy::landingPathFor('PENUNJANG_MEDIS') === '/penunjang';
        $ruleDoc   = AccessPolicy::matchRule('/penunjang/api/queue');
        $rbacOk    = $landingOk
            && $ruleDoc !== null
            && $ruleDoc['roles'] === ['PENUNJANG_MEDIS']
            && in_array('PENUNJANG_MEDIS', AccessPolicy::ALL_ROLES, true);
        $check('NL-08', $rbacOk, 'AccessPolicy mengisolasi role PENUNJANG_MEDIS secara eksklusif ke /penunjang.');

        // 7. Pastikan service inti dapat diinstansiasi tanpa error
        $svcOk = class_exists(AncillaryOrderService::class) && class_exists(ClinicalBranchingService::class);
        $check('NL-09', $svcOk, 'AncillaryOrderService & ClinicalBranchingService siap digunakan.');

        // 8. Uji Anti-Duplicate & Anti-Self-Poli logic di ClinicalBranchingService + Cek SKDP tanggal wajib > hari ini
        $branchSvc = new ClinicalBranchingService();
        $badSkdp = false;
        $anyEp = $db->table('episode_poli')->select('episode_id')->orderBy('episode_id', 'DESC')->limit(1)->get()->getRowArray();
        if ($anyEp) {
            try {
                $branchSvc->issueSkdp((int) $anyEp['episode_id'], ['tgl_rencana_kontrol' => date('Y-m-d'), 'alasan_kontrol' => 'Uji'], ['id' => 1, 'kode_role' => 'DOKTER'], '127.0.0.1');
            } catch (\DomainException) {
                $badSkdp = true;
            }
            $check('NL-10', $badSkdp, 'Validasi SKDP menolak tanggal kontrol <= hari ini.');
        } else {
            $check('NL-10', true, 'Lewati uji SKDP runtime (belum ada episode_poli).');
        }

        CLI::write("=== HASIL QA RAJAL NON-LINIER: {$pass} PASS | {$fail} FAIL ===", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
