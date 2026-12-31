<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class AccountSecurityService
{
    private BaseConnection $db;
    private AuditTrailService $audit;

    public function __construct()
    {
        $this->db    = Database::connect();
        $this->audit = new AuditTrailService();
    }

    public function mustChangePassword(int $userId): bool
    {
        if ($userId <= 0 || ! $this->db->tableExists('user_security_flags')) {
            return false;
        }

        $row = $this->db->table('user_security_flags')
            ->select('wajib_ganti_password')
            ->where('user_id', $userId)
            ->get()->getRowArray();

        if (! $row) {
            return false;
        }

        $val = $row['wajib_ganti_password'];

        return is_bool($val) ? $val : in_array(strtolower((string) $val), ['t', 'true', '1'], true);
    }

    /**
     * Admin me-reset password staf/pasien -> sandi sementara acak 12 char (1x tampil) & wajib ganti saat login.
     * Catatan skema aktual: tabel users hanya memiliki 7 kolom (tanpa updated_at).
     *
     * @param array<string, mixed> $adminUser
     *
     * @return array<string, mixed>
     */
    public function adminResetPassword(int $targetUserId, array $adminUser, string $ipAddress): array
    {
        if ($targetUserId === (int) ($adminUser['id'] ?? 0)) {
            throw new DomainException('Gunakan halaman Ganti Password mandiri untuk mengubah sandi akun Anda sendiri.');
        }

        $target = $this->db->table('users u')
            ->select('u.id, u.username, u.nama_lengkap, r.kode_role')
            ->join('roles r', 'r.id = u.role_id', 'inner')
            ->where('u.id', $targetUserId)
            ->get()->getRowArray();

        if (! $target) {
            throw new DomainException('Akun pengguna tidak ditemukan.');
        }

        $tempPassword = $this->generateStrongTempPassword(12);
        $algo         = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash         = password_hash($tempPassword, $algo);
        $now          = date('Y-m-d H:i:sP');

        $this->db->transBegin();
        try {
            $this->db->table('users')
                ->where('id', $targetUserId)
                ->update(['password_hash' => $hash]);

            $this->db->query(
                "INSERT INTO user_security_flags (user_id, wajib_ganti_password, password_reset_at, password_reset_by, updated_at)
                 VALUES (?, TRUE, ?, ?, ?)
                 ON CONFLICT (user_id) DO UPDATE SET
                    wajib_ganti_password = TRUE,
                    password_reset_at    = EXCLUDED.password_reset_at,
                    password_reset_by    = EXCLUDED.password_reset_by,
                    updated_at           = EXCLUDED.updated_at",
                [$targetUserId, $now, (int) $adminUser['id'], $now]
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal menyimpan reset kata sandi.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            (int) $adminUser['id'],
            'ADMIN_RESET_PWD',
            'users',
            $targetUserId,
            null,
            ['target_username' => $target['username'], 'target_role' => $target['kode_role'], 'wajib_ganti_password' => true],
            $ipAddress
        );

        return [
            'user_id'              => $targetUserId,
            'username'             => $target['username'],
            'nama_lengkap'         => $target['nama_lengkap'],
            'kode_role'            => $target['kode_role'],
            'temporary_password'   => $tempPassword,
            'wajib_ganti_password' => true,
            'notice'               => 'Sandi sementara ini hanya tampil 1 kali. Serahkan ke pemilik akun; sistem akan memaksa penggantian sandi saat login berikutnya.',
        ];
    }

    public function changeOwnPassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword,
        string $ipAddress
    ): void {
        if ($newPassword !== $confirmPassword) {
            throw new DomainException('Konfirmasi kata sandi baru tidak cocok.');
        }
        $this->assertPasswordStrength($newPassword);

        $user = $this->db->table('users')
            ->select('id, username, password_hash')
            ->where('id', $userId)
            ->get()->getRowArray();

        if (! $user || ! password_verify($currentPassword, (string) $user['password_hash'])) {
            throw new DomainException('Kata sandi saat ini tidak sesuai.');
        }
        if (password_verify($newPassword, (string) $user['password_hash'])) {
            throw new DomainException('Kata sandi baru tidak boleh sama dengan kata sandi sebelumnya.');
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash($newPassword, $algo);
        $now  = date('Y-m-d H:i:sP');

        $this->db->transBegin();
        try {
            $this->db->table('users')
                ->where('id', $userId)
                ->update(['password_hash' => $hash]);

            $this->db->query(
                "INSERT INTO user_security_flags (user_id, wajib_ganti_password, password_changed_at, updated_at)
                 VALUES (?, FALSE, ?, ?)
                 ON CONFLICT (user_id) DO UPDATE SET
                    wajib_ganti_password = FALSE,
                    password_changed_at  = EXCLUDED.password_changed_at,
                    updated_at           = EXCLUDED.updated_at",
                [$userId, $now, $now]
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal memperbarui kata sandi.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            $userId,
            'USER_CHANGE_PWD',
            'users',
            $userId,
            null,
            ['username' => $user['username'], 'wajib_ganti_password' => false],
            $ipAddress
        );
    }

    public function assertPasswordStrength(string $password): void
    {
        if (
            strlen($password) < 8
            || ! preg_match('/[A-Z]/', $password)
            || ! preg_match('/[a-z]/', $password)
            || ! preg_match('/[0-9]/', $password)
            || ! preg_match('/[^A-Za-z0-9]/', $password)
        ) {
            throw new DomainException('Kata sandi minimal 8 karakter dan wajib memuat huruf besar, huruf kecil, angka, serta simbol.');
        }
    }

    private function generateStrongTempPassword(int $length = 12): string
    {
        $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower   = 'abcdefghijkmnopqrstuvwxyz';
        $digits  = '23456789';
        $symbols = '!@#$%&*?';
        $all     = $upper . $lower . $digits . $symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];
        for ($i = count($chars); $i < $length; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Cadangan Loket ADMISI: hanya boleh me-reset sandi akun role PASIEN (anti eskalasi hak akses).
     *
     * @param array<string, mixed> $admisiUser
     *
     * @return array<string, mixed>
     */
    public function admisiResetPatientPassword(int $pasienId, array $admisiUser, string $ipAddress): array
    {
        $role = strtoupper((string) ($admisiUser['kode_role'] ?? ''));
        if (! in_array($role, ['ADMISI', 'ADMIN'], true)) {
            throw new DomainException('Akses ditolak.');
        }

        $selfSvc = new PatientSelfService();
        $userId  = $selfSvc->findUserIdLinkedToPatient($pasienId);
        if ($userId === null) {
            throw new DomainException('Pasien ini belum memiliki akun portal aktif.');
        }

        $target = $this->db->table('users u')
            ->select('u.id, u.username, u.nama_lengkap, r.kode_role')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $userId)
            ->get()->getRowArray();

        if (! $target || strtoupper((string) $target['kode_role']) !== 'PASIEN') {
            throw new DomainException('Loket Admisi hanya berwenang me-reset kata sandi akun PASIEN.');
        }

        return $this->adminResetPassword($userId, $admisiUser, $ipAddress);
    }

    /**
     * Langkah 1 Lupa Sandi Mandiri Pasien (/lupa-password):
     * Cocokkan NIK + Tanggal Lahir + No. HP terdaftar -> terbitkan OTP 6 digit (hash di DB, TTL 5 menit).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function requestPatientOtpReset(array $input, string $ipAddress): array
    {
        $nik      = preg_replace('/\D/', '', (string) ($input['nik'] ?? '')) ?? '';
        $tglLahir = trim((string) ($input['tgl_lahir'] ?? ''));
        $noHpIn   = $this->normalizePhone((string) ($input['no_hp'] ?? ''));

        if (strlen($nik) !== 16 || $tglLahir === '' || strlen($noHpIn) < 9) {
            throw new DomainException('NIK 16 digit, Tanggal Lahir, dan Nomor HP terdaftar wajib diisi.');
        }

        $genericErr = 'Data identitas atau nomor HP tidak cocok dengan akun portal aktif. Hubungi loket admisi bila nomor HP sudah berubah.';

        $pasien = $this->db->table('pasien')
            ->where('nik', $nik)
            ->where('tgl_lahir', $tglLahir)
            ->where('status_pasien', 'AKTIF')
            ->where('merged_to_id IS NULL', null, false)
            ->get()->getRowArray();

        if (! $pasien) {
            throw new DomainException($genericErr);
        }

        $storedHp = $this->normalizePhone((string) ($pasien['no_hp'] ?? ''));
        if ($storedHp === '' || $storedHp !== $noHpIn) {
            throw new DomainException($genericErr);
        }

        $pasienId = (int) $pasien['id'];
        $userId   = (new PatientSelfService())->findUserIdLinkedToPatient($pasienId);
        if ($userId === null) {
            throw new DomainException($genericErr);
        }

        $user = $this->db->table('users u')
            ->select('u.id, u.username, u.status_aktif, r.kode_role')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $userId)
            ->get()->getRowArray();

        $userAktif = $user && (is_bool($user['status_aktif']) ? $user['status_aktif'] : in_array(strtolower((string) $user['status_aktif']), ['t', 'true', '1'], true));
        if (! $userAktif || strtoupper((string) $user['kode_role']) !== 'PASIEN') {
            throw new DomainException($genericErr);
        }

        $otpCode   = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash   = password_hash($otpCode, PASSWORD_DEFAULT);
        $now       = date('Y-m-d H:i:sP');
        $expiresAt = date('Y-m-d H:i:sP', time() + 300); // 5 menit
        $maskedHp  = substr($storedHp, 0, 4) . str_repeat('*', max(3, strlen($storedHp) - 7)) . substr($storedHp, -3);

        $this->db->transBegin();
        try {
            // Hanguskan OTP lama yang belum dipakai milik user ini
            $this->db->table('password_reset_otps')
                ->where('user_id', $userId)
                ->where('used_at IS NULL', null, false)
                ->update(['used_at' => $now]);

            $this->db->table('password_reset_otps')->insert([
                'user_id'       => $userId,
                'pasien_id'     => $pasienId,
                'otp_hash'      => $otpHash,
                'channel'       => 'SIMULASI_LOKAL',
                'tujuan_masked' => $maskedHp,
                'attempts'      => 0,
                'expires_at'    => $expiresAt,
                'ip_address'    => $ipAddress,
                'created_at'    => $now,
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal menerbitkan kode OTP.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            $userId,
            'PT_OTP_RESET_REQ',
            'password_reset_otps',
            $pasienId,
            null,
            ['tujuan_masked' => $maskedHp, 'expires_at' => $expiresAt],
            $ipAddress
        );

        $res = [
            'tujuan_masked'   => $maskedHp,
            'expires_seconds' => 300,
        ];

        // Hanya tampilkan preview OTP pada mode development/testing (bukan production)
        if (defined('ENVIRONMENT') && ENVIRONMENT !== 'production') {
            $res['dev_otp_preview'] = $otpCode;
        }

        return $res;
    }

    /**
     * Langkah 2 Lupa Sandi Mandiri Pasien (/lupa-password):
     * Verifikasi OTP 6 digit (maks 5 salah) lalu simpan sandi baru buatan pasien sendiri.
     * Catatan skema aktual: tabel users hanya 7 kolom (tanpa updated_at).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function confirmPatientOtpReset(array $input, string $ipAddress): array
    {
        $nik     = preg_replace('/\D/', '', (string) ($input['nik'] ?? '')) ?? '';
        $otpCode = preg_replace('/\D/', '', (string) ($input['otp_code'] ?? '')) ?? '';
        $newPass = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? '');

        if (strlen($nik) !== 16 || strlen($otpCode) !== 6) {
            throw new DomainException('NIK 16 digit dan kode OTP 6 digit wajib diisi.');
        }
        if ($newPass !== $confirm) {
            throw new DomainException('Konfirmasi kata sandi baru tidak cocok.');
        }
        $this->assertPasswordStrength($newPass);

        $pasien = $this->db->table('pasien')
            ->select('id, no_rm')
            ->where('nik', $nik)
            ->where('status_pasien', 'AKTIF')
            ->where('merged_to_id IS NULL', null, false)
            ->get()->getRowArray();

        if (! $pasien) {
            throw new DomainException('Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        $pasienId = (int) $pasien['id'];
        $userId   = (new PatientSelfService())->findUserIdLinkedToPatient($pasienId);
        if ($userId === null) {
            throw new DomainException('Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        $otpRow = $this->db->table('password_reset_otps')
            ->where('user_id', $userId)
            ->where('used_at IS NULL', null, false)
            ->where('expires_at >=', date('Y-m-d H:i:sP'))
            ->orderBy('otp_id', 'DESC')
            ->get()->getRowArray();

        if (! $otpRow) {
            throw new DomainException('Kode OTP tidak ditemukan atau sudah kedaluwarsa. Silakan minta kode baru.');
        }

        $attempts = (int) $otpRow['attempts'];
        if ($attempts >= 5) {
            throw new DomainException('Batas percobaan OTP terlampaui. Silakan minta kode OTP baru.');
        }

        if (! password_verify($otpCode, (string) $otpRow['otp_hash'])) {
            $nextAttempts = $attempts + 1;
            $upd          = ['attempts' => $nextAttempts];
            if ($nextAttempts >= 5) {
                $upd['used_at'] = date('Y-m-d H:i:sP');
            }
            $this->db->table('password_reset_otps')
                ->where('otp_id', (int) $otpRow['otp_id'])
                ->update($upd);

            throw new DomainException('Kode OTP tidak sesuai. Sisa percobaan: ' . max(0, 5 - $nextAttempts) . '.');
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash($newPass, $algo);
        $now  = date('Y-m-d H:i:sP');

        $this->db->transBegin();
        try {
            $this->db->table('password_reset_otps')
                ->where('otp_id', (int) $otpRow['otp_id'])
                ->update(['used_at' => $now]);

            $this->db->table('users')
                ->where('id', $userId)
                ->update(['password_hash' => $hash]);

            $this->db->query(
                "INSERT INTO user_security_flags (user_id, wajib_ganti_password, password_changed_at, updated_at)
                 VALUES (?, FALSE, ?, ?)
                 ON CONFLICT (user_id) DO UPDATE SET
                    wajib_ganti_password = FALSE,
                    password_changed_at  = EXCLUDED.password_changed_at,
                    updated_at           = EXCLUDED.updated_at",
                [$userId, $now, $now]
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal menyimpan kata sandi baru.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            $userId,
            'PT_SELF_RESET_PWD',
            'users',
            $userId,
            null,
            ['pasien_id' => $pasienId, 'no_rm' => $pasien['no_rm'], 'method' => 'OTP_SELF_SERVICE'],
            $ipAddress
        );

        return ['user_id' => $userId, 'no_rm' => $pasien['no_rm'], 'reset' => true];
    }

    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', trim($raw)) ?? '';
        if (str_starts_with($digits, '62')) {
            $digits = '0' . substr($digits, 2);
        }

        return $digits;
    }
}
