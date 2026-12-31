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
     * Resolusi akun login dari 1 kolom bebas:
     * 1. Cek users.username (semua 10 role: staf RS & pasien).
     * 2. Jika tidak ketemu, cari pasien aktif via NIK (16 digit) / No. RM / No. BPJS (13 digit) -> akun role PASIEN.
     *
     * @return array<string, mixed>|null
     */
    public function resolveLoginUserByIdentifier(string $identifier): ?array
    {
        $raw = trim($identifier);
        if ($raw === '') {
            return null;
        }

        // 1. Cek langsung username (case-insensitive) untuk seluruh 10 role
        $direct = $this->db->table('users u')
            ->select('u.*, r.kode_role, r.nama_role')
            ->join('roles r', 'r.id = u.role_id')
            ->where('LOWER(u.username)', strtolower($raw))
            ->get()->getRowArray();

        if ($direct) {
            return $direct;
        }

        // 2. Fallback khusus akun PASIEN via NIK (16 digit) / No. RM / No. BPJS (13 digit)
        // INNER JOIN pasien_portal_verifikasi agar hanya mencocokkan pasien yang sudah punya akun portal aktif
        $digits  = preg_replace('/\D/', '', $raw) ?? '';
        $upperRm = strtoupper($raw);

        $builder = $this->db->table('pasien p')
            ->select('p.id AS pasien_id, u.id AS linked_user_id')
            ->join('pasien_portal_verifikasi pv', 'pv.pasien_id = p.id', 'inner')
            ->join('users u', 'u.id = pv.user_id', 'inner')
            ->join('roles r', 'r.id = u.role_id', 'inner')
            ->where('p.merged_to_id IS NULL', null, false)
            ->where('p.status_pasien', 'AKTIF')
            ->where('r.kode_role', 'PASIEN');

        $builder->groupStart();
        if (strlen($digits) === 16) {
            $builder->where('p.nik', $digits)
                ->orWhere('UPPER(p.no_rm)', $upperRm);
        } elseif (strlen($digits) === 13) {
            $builder->groupStart()
                ->where('p.no_bpjs IS NOT NULL', null, false)
                ->where('p.no_bpjs', $digits)
                ->groupEnd()
                ->orWhere('UPPER(p.no_rm)', $upperRm);
        } else {
            $builder->where('UPPER(p.no_rm)', $upperRm);
        }
        $builder->groupEnd();

        $pasien = $builder->orderBy('p.id', 'DESC')->get()->getRowArray();
        if (! $pasien) {
            return null;
        }

        $user = $this->db->table('users u')
            ->select('u.*, r.kode_role, r.nama_role')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', (int) $pasien['linked_user_id'])
            ->where('r.kode_role', 'PASIEN')
            ->get()->getRowArray();

        if (! $user) {
            return null;
        }

        $user['resolved_pasien_id'] = (int) $pasien['pasien_id'];

        return $user;
    }

    /**
     * Tab 1 (/daftar-pasien): Aktivasi portal untuk PASIEN LAMA disederhanakan:
     * Wajib NIK (16 digit) + Tanggal Lahir. No. RM & Username opsional (backwards-compatible dengan tes lama).
     * Catatan skema aktual: users 7 kolom (tanpa pasien_id/created_at/updated_at), pasien tanpa updated_at.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function activateExistingPatient(array $input, string $ipAddress): array
    {
        $nik      = preg_replace('/\D/', '', (string) ($input['nik'] ?? '')) ?? '';
        $tglLahir = trim((string) ($input['tgl_lahir'] ?? ''));
        $noRmOpt  = strtoupper(trim((string) ($input['no_rm'] ?? '')));
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['password_confirm'] ?? '');

        if (strlen($nik) !== 16 || $tglLahir === '') {
            throw new DomainException('NIK 16 digit dan Tanggal Lahir wajib diisi.');
        }
        if ($password !== $confirm) {
            throw new DomainException('Konfirmasi kata sandi tidak cocok.');
        }
        $this->security->assertPasswordStrength($password);

        $genericErr = 'Data pasien tidak cocok atau akun portal sudah pernah diaktifkan. Hubungi loket admisi bila butuh bantuan.';
        $builder    = $this->db->table('pasien')
            ->where('nik', $nik)
            ->where('tgl_lahir', $tglLahir)
            ->where('merged_to_id IS NULL', null, false);

        if ($noRmOpt !== '') {
            $builder->where('UPPER(no_rm)', $noRmOpt);
        }

        $pasien = $builder->get()->getRowArray();

        if (! $pasien) {
            throw new DomainException($genericErr);
        }

        $pasienId = (int) $pasien['id'];
        if ($this->findUserIdLinkedToPatient($pasienId) !== null) {
            throw new DomainException($genericErr);
        }

        if ($username === '') {
            $username = $this->generateUniquePatientUsername((string) $pasien['no_rm'], $nik);
        } else {
            $this->assertValidUsername($username);
            $this->assertUsernameAvailable($username);
        }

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
            ['no_rm' => $pasien['no_rm'], 'username' => $username, 'metode' => 'NIK_TGL_LAHIR'],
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
     * Cek apakah pasien sudah terverifikasi KTP & General Consent di loket (gerbang Kios APM).
     * Pasien lama yang dibuat langsung di loket (belum punya baris di pasien_portal_verifikasi) dianggap TRUE.
     */
    public function isVerifiedAtLoket(int $pasienId): bool
    {
        if ($pasienId <= 0) {
            return false;
        }
        if (! $this->db->tableExists('pasien_portal_verifikasi')) {
            return true;
        }

        $row = $this->db->table('pasien_portal_verifikasi')
            ->select('status_verifikasi')
            ->where('pasien_id', $pasienId)
            ->get()->getRowArray();

        if (! $row) {
            return true;
        }

        return strtoupper((string) $row['status_verifikasi']) === 'TERVERIFIKASI_LOKET';
    }

    /**
     * 1-Klik Verifikasi KTP & General Consent + (opsional) Check-in kunjungan BOOKED hari ini di Loket ADMISI.
     * Mendelegasikan ke RegistrationService / VClaimService / AntrolTaskService eksisting agar Task ID 3 tunggal & SEP otomatis.
     *
     * @param array<string, mixed> $admisiUser
     *
     * @return array<string, mixed>
     */
    public function verifyAndCheckInAtAdmissionDesk(
        int $pasienId,
        ?int $registrasiId,
        string $catatan,
        array $admisiUser,
        string $ipAddress
    ): array {
        $verified = $this->verifyAtAdmissionDesk($pasienId, $catatan, $admisiUser, $ipAddress);
        $today    = date('Y-m-d');

        $regQuery = $this->db->table('registrasi_antrean r')
            ->select('r.id, r.kode_booking, r.status_antrean, r.antrean_loket_id, r.nomor_antrean_poli, pj.wajib_bridging_vclaim, k.tgl_periksa')
            ->join('kuota_harian k', 'k.id = r.kuota_harian_id', 'inner')
            ->join('penjamin pj', 'pj.id = r.penjamin_id', 'inner')
            ->where('r.pasien_id', $pasienId)
            ->where('r.status_antrean', 'BOOKED');

        if ($registrasiId !== null && $registrasiId > 0) {
            $regQuery->where('r.id', $registrasiId);
        } else {
            $regQuery->where('k.tgl_periksa', $today);
        }

        $reg = $regQuery->orderBy('r.id', 'DESC')->get()->getRowArray();

        $checkedInBooking = null;
        if ($reg) {
            $kodeBooking = (string) $reg['kode_booking'];
            $wajibVclaim = is_bool($reg['wajib_bridging_vclaim'] ?? false)
                ? (bool) $reg['wajib_bridging_vclaim']
                : in_array(strtolower(trim((string) ($reg['wajib_bridging_vclaim'] ?? ''))), ['t', 'true', '1', 'yes', 'on'], true);

            $noSep         = null;
            $statusAntrean = (string) $reg['status_antrean'];

            if ($wajibVclaim && $reg['tgl_periksa'] === $today) {
                $ruj       = $this->db->table('rujukan_bpjs')->where('pasien_id', $pasienId)->orderBy('id', 'DESC')->get()->getRowArray();
                $noRujukan = (string) ($ruj['no_rujukan'] ?? '01230001' . date('my') . 'L' . str_pad((string) $reg['id'], 6, '0', STR_PAD_LEFT));
                $sepRes    = (new VClaimService())->terbitkanSep($kodeBooking, $noRujukan, 'VALID', $admisiUser, $ipAddress, false);
                $sepStatus = (int) ($sepRes['http_status'] ?? 500);

                if ($sepRes['success'] ?? false) {
                    $statusAntrean = 'CHECKED_IN';
                    $noSep         = $sepRes['data']['no_sep'] ?? null;
                } elseif ($sepStatus === 202) {
                    $statusAntrean = 'PENDING_BRIDGING';
                } else {
                    // Fallback check-in lokal bila rujukan BPJS belum siap di lingkungan lokal
                    $ciRes = (new RegistrationService())->checkIn($kodeBooking, $admisiUser, $ipAddress, false);
                    if ($ciRes['success'] ?? false) {
                        $statusAntrean = (string) ($ciRes['data']['status_antrean'] ?? 'CHECKED_IN');
                    }
                }
            } else {
                $ciRes = (new RegistrationService())->checkIn($kodeBooking, $admisiUser, $ipAddress, false);
                if ($ciRes['success'] ?? false) {
                    $statusAntrean = (string) ($ciRes['data']['status_antrean'] ?? 'CHECKED_IN');
                }
            }

            // Push Task ID 3 secara idempoten (hanya jika CHECKED_IN & tanpa antrean loket)
            if ($statusAntrean === 'CHECKED_IN' && $reg['antrean_loket_id'] === null) {
                (new AntrolTaskService())->pushTask($kodeBooking, 3, null, false);
            }

            $checkedInBooking = [
                'registrasi_id'      => (int) $reg['id'],
                'kode_booking'       => $kodeBooking,
                'nomor_antrean_poli' => $reg['nomor_antrean_poli'] ?? null,
                'status_antrean'     => $statusAntrean,
                'no_sep'             => $noSep,
            ];

            $this->audit->record(
                (int) $admisiUser['id'],
                'ADMISI_VER_CHECKIN',
                'registrasi_antrean',
                (int) $reg['id'],
                ['status_antrean' => 'BOOKED'],
                ['status_antrean' => $statusAntrean, 'pasien_id' => $pasienId, 'no_sep' => $noSep],
                $ipAddress
            );
        }

        return [
            'pasien_id'         => $pasienId,
            'status_verifikasi' => $verified['status_verifikasi'],
            'checked_in'        => $checkedInBooking,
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

        $today = date('Y-m-d');

        return $this->db->query(
            "SELECT p.id, p.no_rm, p.nik, p.nama_lengkap, p.tgl_lahir, p.jenis_kelamin,
                    p.no_hp, p.alamat, pv.status_verifikasi, pv.sumber_daftar, pv.created_at,
                    u.username,
                    bk.registrasi_id, bk.kode_booking, bk.nomor_antrean_poli, bk.nama_poli
             FROM pasien_portal_verifikasi pv
             INNER JOIN pasien p ON p.id = pv.pasien_id
             LEFT JOIN users u ON u.id = pv.user_id
             LEFT JOIN LATERAL (
                 SELECT r.id AS registrasi_id, r.kode_booking, r.nomor_antrean_poli, pl.nama_poli
                 FROM registrasi_antrean r
                 INNER JOIN kuota_harian k ON k.id = r.kuota_harian_id
                 INNER JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
                 INNER JOIN poliklinik pl ON pl.id = j.poliklinik_id
                 WHERE r.pasien_id = p.id
                   AND r.status_antrean = 'BOOKED'
                   AND k.tgl_periksa = ?
                 ORDER BY r.id DESC
                 LIMIT 1
             ) bk ON TRUE
             WHERE pv.status_verifikasi = 'BELUM_VERIFIKASI_LOKET'
             ORDER BY (bk.registrasi_id IS NOT NULL) DESC, pv.created_at DESC
             LIMIT 100",
            [$today]
        )->getResultArray();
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

    private function generateUniquePatientUsername(string $noRm, string $nik): string
    {
        $base = 'p_' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $noRm) ?: substr($nik, -6));
        $cand = $base;
        $i    = 1;
        while ($this->db->table('users')->select('id')->where('LOWER(username)', $cand)->get()->getRowArray()) {
            $cand = $base . '_' . $i++;
        }

        return $cand;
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
