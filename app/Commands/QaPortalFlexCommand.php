<?php

namespace App\Commands;

use App\Services\AccountSecurityService;
use App\Services\PatientSelfService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class QaPortalFlexCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'qa:portal-flex';
    protected $description = 'Uji terpadu Multi-Identifier Login, Aktivasi NIK+Tgl Lahir, Gerbang APM, 1-Klik Verifikasi Admisi, OTP Mandiri, & Anti-Eskalasi Reset Admisi';

    public function run(array $params)
    {
        $db   = Database::connect();
        $self = new PatientSelfService();
        $sec  = new AccountSecurityService();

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

        // 1. Multi-Identifier Login untuk Ahmad Fauzi (Username, NIK, No. RM, No. BPJS -> 1 user sama)
        $u1     = $self->resolveLoginUserByIdentifier('ahmad.bpjs');
        $u2     = $self->resolveLoginUserByIdentifier('3402011203890001');
        $u3     = $self->resolveLoginUserByIdentifier('RM-2026-0001');
        $u4     = $self->resolveLoginUserByIdentifier('0001458900001');
        $sameId = $u1 && $u2 && $u3 && $u4
            && (int) $u1['id'] === (int) $u2['id']
            && (int) $u2['id'] === (int) $u3['id']
            && (int) $u3['id'] === (int) $u4['id'];
        $assert('PF-01', $sameId, 'Multi-Identifier Login (Username, NIK, No. RM, No. BPJS) mengarah ke 1 akun pasien yang sama.');

        // 2. Multi-Identifier Login untuk staf RS tetap utuh via username
        $adm = $self->resolveLoginUserByIdentifier('admin_rs');
        $assert('PF-02', $adm !== null && strtoupper((string) $adm['kode_role']) === 'ADMIN', 'Login staf RS via username (admin_rs) tetap berjalan normal.');

        // 3. Gerbang Verifikasi APM: Ahmad (TERVERIFIKASI) = TRUE, Dimas (BELUM_VERIFIKASI) = FALSE
        $ahmadP = $db->table('pasien')->where('nik', '3402011203890001')->get()->getRowArray();
        $dimasP = $db->table('pasien')->where('nik', '3402042109970005')->get()->getRowArray();
        $assert(
            'PF-03',
            $ahmadP && $dimasP && $self->isVerifiedAtLoket((int) $ahmadP['id']) === true && $self->isVerifiedAtLoket((int) $dimasP['id']) === false,
            'Gerbang APM meloloskan pasien terverifikasi dan menahan pasien BELUM_VERIFIKASI_LOKET.'
        );

        // 4. Aktivasi Pasien Lama cukup NIK + Tanggal Lahir (tanpa wajib No. RM & username)
        $suf  = (string) random_int(100000, 999999);
        $nikL = '3402090505' . $suf;
        $rmL  = 'RM-QA-' . $suf;
        $db->table('pasien')->insert([
            'no_rm'         => $rmL,
            'nik'           => $nikL,
            'nama_lengkap'  => 'Pasien Lama QA ' . $suf,
            'tgl_lahir'     => '1991-05-05',
            'jenis_kelamin' => 'L',
            'no_hp'         => '081399' . $suf,
            'alamat'        => 'Bantul',
            'status_pasien' => 'AKTIF',
        ]);
        $act = $self->activateExistingPatient([
            'nik'              => $nikL,
            'tgl_lahir'        => '1991-05-05',
            'password'         => 'PasienBaru1!',
            'password_confirm' => 'PasienBaru1!',
        ], '127.0.0.1');
        $assert('PF-04', ! empty($act['user_id']) && ($act['no_rm'] ?? '') === $rmL, 'Aktivasi pasien lama cukup NIK + Tgl Lahir tanpa wajib input No. RM/username.');

        // 5. Lupa Sandi Mandiri via OTP (Normalisasi +62 -> 0, Tolak OTP Salah, Berhasil OTP Benar)
        $otpReq = $sec->requestPatientOtpReset([
            'nik'       => $nikL,
            'tgl_lahir' => '1991-05-05',
            'no_hp'     => '+6281399' . $suf,
        ], '127.0.0.1');
        $devOtp = (string) ($otpReq['dev_otp_preview'] ?? '');

        $wrongRejected = false;
        try {
            $sec->confirmPatientOtpReset([
                'nik'              => $nikL,
                'otp_code'         => $devOtp === '000000' ? '111111' : '000000',
                'new_password'     => 'SandiOtp99!',
                'confirm_password' => 'SandiOtp99!',
            ], '127.0.0.1');
        } catch (\Throwable) {
            $wrongRejected = true;
        }

        $otpDone = $devOtp !== '' ? $sec->confirmPatientOtpReset([
            'nik'              => $nikL,
            'otp_code'         => $devOtp,
            'new_password'     => 'SandiOtp99!',
            'confirm_password' => 'SandiOtp99!',
        ], '127.0.0.1') : ['reset' => false];

        $assert('PF-05', $wrongRejected && ($otpDone['reset'] ?? false) === true, 'OTP lupa sandi mandiri memvalidasi format +62, menolak OTP salah, dan menyimpan sandi baru.');

        // 6. Cadangan Reset Sandi ADMISI: Sukses untuk PASIEN, Ditolak bila non-ADMISI/ADMIN atau target bukan PASIEN
        $admisi     = $db->table('users u')->select('u.*, r.kode_role')->join('roles r', 'r.id = u.role_id')->where('r.kode_role', 'ADMISI')->get()->getRowArray();
        $admResetOk = false;
        $escBlocked = false;
        if ($admisi && ! empty($act['pasien_id'])) {
            $r          = $sec->admisiResetPatientPassword((int) $act['pasien_id'], $admisi, '127.0.0.1');
            $admResetOk = ! empty($r['temporary_password']);
        }
        // Verifikasi anti-eskalasi: role PASIEN tidak boleh memanggil admisiResetPatientPassword
        try {
            $sec->admisiResetPatientPassword((int) $act['pasien_id'], ['id' => (int) $act['user_id'], 'kode_role' => 'PASIEN'], '127.0.0.1');
        } catch (\Throwable) {
            $escBlocked = true;
        }
        // Verifikasi anti-eskalasi: jika mapping sementara menunjuk role ADMIN, admisiResetPatientPassword wajib menolak
        $targetEscBlocked = false;
        if ($admisi && $adm) {
            $db->transBegin();
            try {
                $db->table('pasien_portal_verifikasi')
                    ->where('pasien_id', (int) $act['pasien_id'])
                    ->update(['user_id' => (int) $adm['id']]);
                $sec->admisiResetPatientPassword((int) $act['pasien_id'], $admisi, '127.0.0.1');
            } catch (\Throwable $e) {
                $targetEscBlocked = str_contains($e->getMessage(), 'PASIEN');
            } finally {
                $db->transRollback();
            }
        }
        $assert('PF-06', $admResetOk && $escBlocked && $targetEscBlocked, 'Loket ADMISI dapat reset sandi khusus akun PASIEN & menolak eskalasi ke role lain/ADMIN.');

        // 7. 1-Klik Verifikasi KTP & Check-in di Loket ADMISI
        $preSuf = (string) random_int(100000, 999999);
        $pre    = $self->preRegisterNewPatient([
            'nik'              => '3402080909' . $preSuf,
            'nama_lengkap'     => 'PraReg Uji ' . $preSuf,
            'tgl_lahir'        => '1997-09-09',
            'jenis_kelamin'    => 'P',
            'no_hp'            => '081288' . $preSuf,
            'alamat'           => 'Bantul',
            'username'         => 'prareg_qa_' . $preSuf,
            'password'         => 'PraReg123!',
            'password_confirm' => 'PraReg123!',
        ], '127.0.0.1');
        $verRes = $self->verifyAndCheckInAtAdmissionDesk((int) $pre['pasien_id'], null, 'KTP asli cocok', $admisi, '127.0.0.1');
        $assert(
            'PF-07',
            ($verRes['status_verifikasi'] ?? '') === 'TERVERIFIKASI_LOKET' && $self->isVerifiedAtLoket((int) $pre['pasien_id']) === true,
            '1-Klik Verifikasi Admisi mengubah status menjadi TERVERIFIKASI_LOKET sehingga kunjungan berikutnya lolos APM.'
        );

        CLI::write("=== HASIL QA PORTAL FLEX: {$pass} PASS | {$fail} FAIL ===", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
