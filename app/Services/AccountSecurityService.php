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
}
