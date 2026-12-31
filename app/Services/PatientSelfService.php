<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;

class PatientSelfService
{
    private BaseConnection $db;
    private AuditTrailService $audit;
    private AccountSecurityService $security;

    public function __construct()
    {
        $this->db       = Database::connect();
        $this->audit    = new AuditTrailService();
        $this->security = new AccountSecurityService();
    }

    /**
     * Tab 1 (/daftar-pasien): Aktivasi portal untuk PASIEN LAMA (No. RM + NIK + Tgl Lahir).
     * Catatan skema aktual: users 7 kolom (tanpa pasien_id/created_at/updated_at), pasien tanpa updated_at.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function activateExistingPatient(array $input, string $ipAddress): array
    {
        $noRm     = strtoupper(trim((string) ($input['no_rm'] ?? '')));
        $nik      = preg_replace('/\D/', '', (string) ($input['nik'] ?? '')) ?? '';
        $tglLahir = trim((string) ($input['tgl_lahir'] ?? ''));
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['password_confirm'] ?? '');

        if ($noRm === '' || strlen($nik) !== 16 || $tglLahir === '') {
            throw new DomainException('No. RM, NIK 16 digit, dan Tanggal Lahir wajib diisi.');
        }
        $this->assertValidUsername($username);
        if ($password !== $confirm) {
            throw new DomainException('Konfirmasi kata sandi tidak cocok.');
        }
        $this->security->assertPasswordStrength($password);

        $genericErr = 'Data pasien tidak cocok atau akun portal sudah pernah diaktifkan. Hubungi loket admisi bila butuh bantuan.';
        $pasien     = $this->db->table('pasien')
            ->where('UPPER(no_rm)', $noRm)
            ->where('nik', $nik)
            ->where('tgl_lahir', $tglLahir)
            ->where('merged_to_id IS NULL', null, false)
            ->get()->getRowArray();

        if (! $pasien) {
            throw new DomainException($genericErr);
        }

        $pasienId = (int) $pasien['id'];
        if ($this->findUserIdLinkedToPatient($pasienId) !== null) {
            throw new DomainException($genericErr);
        }

        $this->assertUsernameAvailable($username);
        $roleId = $this->getPatientRoleId();
        $algo   = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash   = password_hash($password, $algo);
        $now    = date('Y-m-d H:i:sP');

        $this->db->transBegin();
        try {
            $this->db->table('users')->insert([
                'role_id'       => $roleId,
                'username'      => $username,
                'password_hash' => $hash,
                'nama_lengkap'  => $pasien['nama_lengkap'],
                'status_aktif'  => true,
            ]);
            $userId = (int) $this->db->insertID();

            $this->db->query(
                "INSERT INTO pasien_portal_verifikasi
                    (pasien_id, user_id, status_verifikasi, sumber_daftar, general_consent_signed, verified_at, updated_at)
                 VALUES (?, ?, 'TERVERIFIKASI_LOKET', 'AKTIVASI_LAMA', TRUE, ?, ?)
                 ON CONFLICT (pasien_id) DO UPDATE SET
                    user_id           = EXCLUDED.user_id,
                    status_verifikasi = 'TERVERIFIKASI_LOKET',
                    sumber_daftar     = 'AKTIVASI_LAMA',
                    updated_at        = EXCLUDED.updated_at",
                [$pasienId, $userId, $now, $now]
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal mengaktifkan akun portal.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            $userId,
            'PORTAL_ACTIVATE',
            'pasien_portal_verifikasi',
            $pasienId,
            null,
            ['no_rm' => $pasien['no_rm'], 'username' => $username],
            $ipAddress
        );

        return [
            'user_id'           => $userId,
            'pasien_id'         => $pasienId,
            'no_rm'             => $pasien['no_rm'],
            'username'          => $username,
            'status_verifikasi' => 'TERVERIFIKASI_LOKET',
        ];
    }

    /**
     * Tab 2 (/daftar-pasien): Pra-Registrasi mandiri PASIEN BARU (status BELUM_VERIFIKASI_LOKET).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function preRegisterNewPatient(array $input, string $ipAddress): array
    {
        $nik      = preg_replace('/\D/', '', (string) ($input['nik'] ?? '')) ?? '';
        $nama     = trim((string) ($input['nama_lengkap'] ?? ''));
        $tglLahir = trim((string) ($input['tgl_lahir'] ?? ''));
        $jk       = strtoupper(trim((string) ($input['jenis_kelamin'] ?? '')));
        $noHp     = preg_replace('/[^0-9+]/', '', (string) ($input['no_hp'] ?? '')) ?? '';
        $alamat   = trim((string) ($input['alamat'] ?? ''));
        $noBpjs   = preg_replace('/\D/', '', (string) ($input['no_bpjs'] ?? '')) ?? '';
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['password_confirm'] ?? '');

        if (strlen($nik) !== 16) {
            throw new DomainException('NIK wajib 16 digit angka.');
        }
        if (mb_strlen($nama) < 3) {
            throw new DomainException('Nama lengkap minimal 3 karakter.');
        }
        if ($tglLahir === '' || strtotime($tglLahir) === false || strtotime($tglLahir) > time()) {
            throw new DomainException('Tanggal lahir tidak valid.');
        }
        if (! in_array($jk, ['L', 'P'], true)) {
            throw new DomainException('Jenis kelamin wajib L atau P.');
        }
        if (strlen($noHp) < 9 || strlen($noHp) > 16) {
            throw new DomainException('Nomor HP aktif wajib 9-16 digit.');
        }
        if ($noBpjs !== '' && strlen($noBpjs) !== 13) {
            throw new DomainException('Nomor kartu BPJS harus 13 digit bila diisi.');
        }
        $this->assertValidUsername($username);
        if ($password !== $confirm) {
            throw new DomainException('Konfirmasi kata sandi tidak cocok.');
        }
        $this->security->assertPasswordStrength($password);

        if ($this->db->table('pasien')->select('id')->where('nik', $nik)->get()->getRowArray()) {
            throw new DomainException('NIK sudah terdaftar di RS. Silakan gunakan tab Aktivasi Pasien Lama.');
        }

        $this->assertUsernameAvailable($username);
        $roleId = $this->getPatientRoleId();
        $algo   = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash   = password_hash($password, $algo);
        $now    = date('Y-m-d H:i:sP');
        $noRm   = $this->generateUniqueNoRm();

        $this->db->transBegin();
        try {
            $this->db->table('pasien')->insert([
                'no_rm'         => $noRm,
                'nik'           => $nik,
                'nama_lengkap'  => mb_substr($nama, 0, 150),
                'tgl_lahir'     => $tglLahir,
                'jenis_kelamin' => $jk,
                'no_hp'         => $noHp,
                'alamat'        => $alamat !== '' ? mb_substr($alamat, 0, 255) : '-',
                'no_bpjs'       => $noBpjs !== '' ? $noBpjs : null,
                'status_pasien' => 'AKTIF',
            ]);
            $pasienId = (int) $this->db->insertID();

            $this->db->table('users')->insert([
                'role_id'       => $roleId,
                'username'      => $username,
                'password_hash' => $hash,
                'nama_lengkap'  => mb_substr($nama, 0, 150),
                'status_aktif'  => true,
            ]);
            $userId = (int) $this->db->insertID();

            $this->db->table('pasien_portal_verifikasi')->insert([
                'pasien_id'              => $pasienId,
                'user_id'                => $userId,
                'status_verifikasi'      => 'BELUM_VERIFIKASI_LOKET',
                'sumber_daftar'          => 'PRA_REGISTRASI_BARU',
                'general_consent_signed' => false,
                'created_at'             => $now,
                'updated_at'             => $now,
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new DomainException('Gagal memproses pra-registrasi pasien baru.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $this->audit->record(
            $userId,
            'PORTAL_PREREG',
            'pasien',
            $pasienId,
            null,
            ['no_rm' => $noRm, 'username' => $username, 'status_verifikasi' => 'BELUM_VERIFIKASI_LOKET'],
            $ipAddress
        );

        return [
            'user_id'           => $userId,
            'pasien_id'         => $pasienId,
            'no_rm'             => $noRm,
            'username'          => $username,
            'status_verifikasi' => 'BELUM_VERIFIKASI_LOKET',
        ];
    }

    /**
     * Petugas ADMISI 1-klik Verifikasi KTP & General Consent pasien pra-registrasi di /admisi.
     *
     * @param array<string, mixed> $admisiUser
     *
     * @return array<string, mixed>
     */
    public function verifyAtAdmissionDesk(int $pasienId, string $catatan, array $admisiUser, string $ipAddress): array
    {
        $row = $this->db->table('pasien_portal_verifikasi')->where('pasien_id', $pasienId)->get()->getRowArray();
        if (! $row) {
            throw new DomainException('Data pra-registrasi pasien tidak ditemukan.');
        }

        $now = date('Y-m-d H:i:sP');
        $this->db->table('pasien_portal_verifikasi')
            ->where('pasien_id', $pasienId)
            ->update([
                'status_verifikasi'      => 'TERVERIFIKASI_LOKET',
                'general_consent_signed' => true,
                'verified_by'            => (int) $admisiUser['id'],
                'verified_at'            => $now,
                'catatan_verifikasi'     => trim($catatan) !== '' ? mb_substr(trim($catatan), 0, 255) : 'KTP & General Consent terverifikasi di loket',
                'updated_at'             => $now,
            ]);

        $this->audit->record(
            (int) $admisiUser['id'],
            'ADMISI_VERIFY_PT',
            'pasien_portal_verifikasi',
            $pasienId,
            ['status_verifikasi' => $row['status_verifikasi']],
            ['status_verifikasi' => 'TERVERIFIKASI_LOKET', 'general_consent_signed' => true],
            $ipAddress
        );

        return ['pasien_id' => $pasienId, 'status_verifikasi' => 'TERVERIFIKASI_LOKET'];
    }

    /**
     * ADMIN koreksi biodata terbatas (WAJIB alasan_koreksi -> audit_logs, ZERO hard-delete).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $adminUser
     *
     * @return array<string, mixed>
     */
    public function adminCorrectPatient(int $pasienId, array $input, array $adminUser, string $ipAddress): array
    {
        $alasan = trim((string) ($input['alasan_koreksi'] ?? ''));
        if (mb_strlen($alasan) < 5) {
            throw new DomainException('Alasan koreksi minimal 5 karakter wajib diisi (audit PMK 24/2022).');
        }

        $before = $this->db->table('pasien')->where('id', $pasienId)->get()->getRowArray();
        if (! $before) {
            throw new DomainException('Data pasien tidak ditemukan.');
        }
        if (! empty($before['merged_to_id']) || ($before['status_pasien'] ?? '') === 'MERGED') {
            throw new DomainException('Pasien berstatus MERGED terkunci dan tidak dapat diubah.');
        }

        $allowed = ['nama_lengkap', 'tgl_lahir', 'jenis_kelamin', 'no_hp', 'alamat', 'no_bpjs'];
        $update  = [];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $input)) {
                $val          = trim((string) $input[$col]);
                $update[$col] = ($col === 'no_bpjs' && $val === '') ? null : $val;
            }
        }
        if ($update === []) {
            throw new DomainException('Tidak ada kolom yang diperbarui.');
        }

        $this->db->table('pasien')->where('id', $pasienId)->update($update);

        $this->audit->record(
            (int) $adminUser['id'],
            'ADMIN_CORRECT_PT',
            'pasien',
            $pasienId,
            array_intersect_key($before, array_flip($allowed)),
            array_merge($update, ['alasan_koreksi' => $alasan]),
            $ipAddress
        );

        return ['pasien_id' => $pasienId, 'updated' => true];
    }

    /**
     * ADMIN nonaktifkan/aktifkan kembali pasien (memakai pasien.status_pasien & users.status_aktif, ZERO DELETE).
     *
     * @param array<string, mixed> $adminUser
     *
     * @return array<string, mixed>
     */
    public function adminToggleArchive(int $pasienId, bool $aktif, string $alasan, array $adminUser, string $ipAddress): array
    {
        if (mb_strlen(trim($alasan)) < 5) {
            throw new DomainException('Alasan perubahan status minimal 5 karakter wajib diisi.');
        }
        $before = $this->db->table('pasien')->where('id', $pasienId)->get()->getRowArray();
        if (! $before) {
            throw new DomainException('Data pasien tidak ditemukan.');
        }
        if (($before['status_pasien'] ?? '') === 'MERGED') {
            throw new DomainException('Pasien berstatus MERGED tidak dapat diarsipkan atau diaktifkan kembali.');
        }
        if (! $aktif) {
            $activeVisit = $this->db->table('registrasi_antrean')
                ->where('pasien_id', $pasienId)
                ->whereIn('status_antrean', ['BOOKED', 'CHECKED_IN', 'DIPANGGIL'])
                ->countAllResults();
            if ($activeVisit > 0) {
                throw new DomainException('Pasien masih memiliki kunjungan/antrean aktif sehingga belum boleh diarsipkan.');
            }
        }

        $newStatusPasien = $aktif ? 'AKTIF' : 'NONAKTIF';
        $this->db->table('pasien')->where('id', $pasienId)->update(['status_pasien' => $newStatusPasien]);

        $linkedUserId = $this->findUserIdLinkedToPatient($pasienId);
        if ($linkedUserId !== null) {
            $this->db->table('users')->where('id', $linkedUserId)->update(['status_aktif' => $aktif]);
        }

        $this->audit->record(
            (int) $adminUser['id'],
            $aktif ? 'ADMIN_REACTIV_PT' : 'ADMIN_ARCHIVE_PT',
            'pasien',
            $pasienId,
            ['status_pasien' => $before['status_pasien'] ?? 'AKTIF'],
            ['status_pasien' => $newStatusPasien, 'status_aktif' => $aktif, 'alasan' => trim($alasan)],
            $ipAddress
        );

        return ['pasien_id' => $pasienId, 'status_aktif' => $aktif, 'status_pasien' => $newStatusPasien];
    }

    /**
     * PASIEN memperbarui kontak diri sendiri (Anti-IDOR ketat, hanya no_hp & alamat).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function patientUpdateOwnContact(int $pasienId, array $input, int $userId, string $ipAddress): array
    {
        $noHp   = preg_replace('/[^0-9+]/', '', (string) ($input['no_hp'] ?? '')) ?? '';
        $alamat = trim((string) ($input['alamat'] ?? ''));
        if (strlen($noHp) < 9 || strlen($noHp) > 16) {
            throw new DomainException('Nomor HP harus 9-16 digit.');
        }

        $before = $this->db->table('pasien')->select('no_hp, alamat')->where('id', $pasienId)->get()->getRowArray();
        if (! $before) {
            throw new DomainException('Profil pasien tidak ditemukan.');
        }

        $cleanAlamat = mb_substr($alamat !== '' ? $alamat : '-', 0, 255);
        $this->db->table('pasien')->where('id', $pasienId)->update(['no_hp' => $noHp, 'alamat' => $cleanAlamat]);

        $this->audit->record(
            $userId,
            'PT_UPDATE_CONTACT',
            'pasien',
            $pasienId,
            $before,
            ['no_hp' => $noHp, 'alamat' => $cleanAlamat],
            $ipAddress
        );

        return ['pasien_id' => $pasienId, 'no_hp' => $noHp, 'alamat' => $cleanAlamat];
    }

    public function getVerificationStatus(int $pasienId): ?array
    {
        if ($pasienId <= 0 || ! $this->db->tableExists('pasien_portal_verifikasi')) {
            return null;
        }

        return $this->db->table('pasien_portal_verifikasi')
            ->where('pasien_id', $pasienId)
            ->get()->getRowArray() ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPreRegistered(): array
    {
        if (! $this->db->tableExists('pasien_portal_verifikasi')) {
            return [];
        }

        return $this->db->table('pasien_portal_verifikasi pv')
            ->select('p.id, p.no_rm, p.nik, p.nama_lengkap, p.tgl_lahir, p.jenis_kelamin, p.no_hp, p.alamat, pv.status_verifikasi, pv.sumber_daftar, pv.created_at, u.username')
            ->join('pasien p', 'p.id = pv.pasien_id', 'inner')
            ->join('users u', 'u.id = pv.user_id', 'left')
            ->where('pv.status_verifikasi', 'BELUM_VERIFIKASI_LOKET')
            ->orderBy('pv.created_at', 'DESC')
            ->limit(100)
            ->get()->getResultArray();
    }

    public function resolvePatientIdForUser(int $userId): ?int
    {
        if ($userId <= 0 || ! $this->db->tableExists('pasien_portal_verifikasi')) {
            return null;
        }

        $v = $this->db->table('pasien_portal_verifikasi')
            ->select('pasien_id')
            ->where('user_id', $userId)
            ->get()->getRowArray();

        return ! empty($v['pasien_id']) ? (int) $v['pasien_id'] : null;
    }

    public function findUserIdLinkedToPatient(int $pasienId): ?int
    {
        if (! $this->db->tableExists('pasien_portal_verifikasi')) {
            return null;
        }

        $v = $this->db->table('pasien_portal_verifikasi')
            ->select('user_id')
            ->where('pasien_id', $pasienId)
            ->get()->getRowArray();

        return ! empty($v['user_id']) ? (int) $v['user_id'] : null;
    }

    private function generateUniqueNoRm(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $cand = sprintf('RM-%s-%04d', date('ymd'), random_int(1000, 9999));
            if (! $this->db->table('pasien')->select('id')->where('no_rm', $cand)->get()->getRowArray()) {
                return $cand;
            }
        }

        return 'RM-' . date('ymdHis') . random_int(10, 99);
    }

    private function getPatientRoleId(): int
    {
        $role = $this->db->table('roles')->select('id')->where('kode_role', 'PASIEN')->get()->getRowArray();
        if (! $role) {
            throw new DomainException('Role PASIEN tidak ditemukan.');
        }

        return (int) $role['id'];
    }

    private function assertValidUsername(string $username): void
    {
        if (! preg_match('/^[a-z0-9._-]{4,40}$/', $username)) {
            throw new DomainException('Username harus 4-40 karakter (huruf kecil, angka, titik, garis bawah, atau strip).');
        }
    }

    private function assertUsernameAvailable(string $username): void
    {
        if ($this->db->table('users')->select('id')->where('LOWER(username)', $username)->get()->getRowArray()) {
            throw new DomainException('Username sudah digunakan, pilih username lain.');
        }
    }
}
