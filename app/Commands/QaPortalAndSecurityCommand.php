<?php

namespace App\Commands;

use App\Services\AccountSecurityService;
use App\Services\PatientSelfService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class QaPortalAndSecurityCommand extends BaseCommand
{
    protected $group       = 'SIMRS';
    protected $name        = 'qa:portal-security';
    protected $description = 'Uji otomatis Reset Sandi Admin, Wajib Ganti Sandi, Aktivasi/Pra-Registrasi Pasien, Verifikasi Admisi, & Trigger Anti-Delete Pasien';

    public function run(array $params)
    {
        $db   = Database::connect();
        $sec  = new AccountSecurityService();
        $self = new PatientSelfService();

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

        $admin  = $db->table('users u')->select('u.*, r.kode_role')->join('roles r', 'r.id = u.role_id')->where('r.kode_role', 'ADMIN')->get()->getRowArray();
        $admisi = $db->table('users u')->select('u.*, r.kode_role')->join('roles r', 'r.id = u.role_id')->where('r.kode_role', 'ADMISI')->get()->getRowArray();

        if (! $admin || ! $admisi) {
            CLI::error('Akun ADMIN / ADMISI tidak ditemukan.');
            return EXIT_ERROR;
        }

        // 1. Pra-Registrasi Pasien Baru Mandiri
        $suffix = (string) random_int(100000, 999999);
        $nik    = '3402010101' . $suffix;
        $uname  = 'pasien_qa_' . $suffix;
        $pre    = $self->preRegisterNewPatient([
            'nik'              => $nik,
            'nama_lengkap'     => 'Pasien Uji Mandiri ' . $suffix,
            'tgl_lahir'        => '1998-05-12',
            'jenis_kelamin'    => 'L',
            'no_hp'            => '08123456' . substr($suffix, 0, 4),
            'alamat'           => 'Jl. Bantul KM 8, Yogyakarta',
            'username'         => $uname,
            'password'         => 'Rahasia123!',
            'password_confirm' => 'Rahasia123!',
        ], '127.0.0.1');
        $assert('PS-01', ($pre['status_verifikasi'] ?? '') === 'BELUM_VERIFIKASI_LOKET', 'Pra-registrasi mandiri membuat No. RM & akun BELUM_VERIFIKASI_LOKET.');

        // 2. Verifikasi KTP & General Consent oleh ADMISI
        $ver = $self->verifyAtAdmissionDesk((int) $pre['pasien_id'], 'KTP cocok', $admisi, '127.0.0.1');
        $assert('PS-02', ($ver['status_verifikasi'] ?? '') === 'TERVERIFIKASI_LOKET', 'Admisi memverifikasi pasien menjadi TERVERIFIKASI_LOKET.');

        // 3. Admin Reset Sandi 1x Tampil + Flag Wajib Ganti Password
        $rst        = $sec->adminResetPassword((int) $pre['user_id'], $admin, '127.0.0.1');
        $mustBefore = $sec->mustChangePassword((int) $pre['user_id']);
        $assert('PS-03', ! empty($rst['temporary_password']) && $mustBefore === true, 'Admin reset sandi menghasilkan sandi sementara 1x tampil & wajib_ganti_password=TRUE.');

        // 4. User Ganti Sandi Sendiri -> Flag Kembali FALSE
        $sec->changeOwnPassword((int) $pre['user_id'], $rst['temporary_password'], 'SandiBaru99!', 'SandiBaru99!', '127.0.0.1');
        $mustAfter = $sec->mustChangePassword((int) $pre['user_id']);
        $assert('PS-04', $mustAfter === false, 'Penggantian sandi mandiri membuka kunci wajib_ganti_password=FALSE.');

        // 5. Koreksi Admin Tanpa Alasan Ditolak; Dengan Alasan Diterima
        $noReasonBlocked = false;
        try {
            $self->adminCorrectPatient((int) $pre['pasien_id'], ['alamat' => 'Baru', 'alasan_koreksi' => ''], $admin, '127.0.0.1');
        } catch (\Throwable) {
            $noReasonBlocked = true;
        }
        $corrOk = $self->adminCorrectPatient((int) $pre['pasien_id'], ['alamat' => 'Jl. Parangtritis KM 5', 'alasan_koreksi' => 'Koreksi sesuai KTP asli'], $admin, '127.0.0.1');
        $assert('PS-05', $noReasonBlocked && ($corrOk['updated'] ?? false), 'Koreksi admin mewajibkan alasan_koreksi untuk audit PMK 24/2022.');

        // 6. Trigger PostgreSQL Menolak Hard DELETE pada Tabel Pasien
        $delBlocked = false;
        try {
            $db->query('DELETE FROM pasien WHERE id = ?', [(int) $pre['pasien_id']]);
        } catch (\Throwable $e) {
            $delBlocked = str_contains($e->getMessage(), 'dilarang');
        }
        $assert('PS-06', $delBlocked, 'Trigger PostgreSQL menolak DELETE fisik pada tabel pasien (PMK 24/2022).');

        // 7. Arsip/Nonaktifkan Pasien (Pengganti Delete)
        $arch = $self->adminToggleArchive((int) $pre['pasien_id'], false, 'Data uji otomatis QA selesai', $admin, '127.0.0.1');
        $assert('PS-07', ($arch['status_aktif'] ?? true) === false, 'Arsip nonaktif pasien + akun portal berhasil tanpa DELETE.');

        CLI::write("=== HASIL QA PORTAL & SECURITY: {$pass} PASS | {$fail} FAIL ===", $fail === 0 ? 'green' : 'red');

        return $fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
