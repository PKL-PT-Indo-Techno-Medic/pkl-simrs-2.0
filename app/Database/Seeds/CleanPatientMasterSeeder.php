<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class CleanPatientMasterSeeder extends Seeder
{
    public function run()
    {
        $db   = $this->db;
        $role = $db->table('roles')->select('id')->where('kode_role', 'PASIEN')->get()->getRowArray();
        if (! $role) {
            echo "[ERROR] Role PASIEN tidak ditemukan.\n";
            return;
        }

        $roleId = (int) $role['id'];
        $now    = date('Y-m-d H:i:sP');
        $algo   = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash   = password_hash('Pasien123!', $algo);

        // 1. Pastikan penjamin inti lintas payer tersedia tanpa mengubah data master yang sudah ada
        $this->ensureGuarantors($db);

        // 2. Tepat 8 pasien bersih (<= 10) mewakili BPJS (Mandiri/PBI/PPU), Umum, Asuransi Swasta, & Perusahaan
        $patients = [
            [
                'no_rm'             => 'RM-2026-0001',
                'nik'               => '3402011203890001',
                'no_bpjs'           => '0001458900001',
                'nama_lengkap'      => 'Ahmad Fauzi',
                'tgl_lahir'         => '1989-03-12',
                'jenis_kelamin'     => 'L',
                'no_hp'             => '081234560101',
                'alamat'            => 'Jl. Bantul KM 6, Sewon, Bantul, DIY',
                'username'          => 'ahmad.bpjs',
                'status_verifikasi' => 'TERVERIFIKASI_LOKET',
                'sumber_daftar'     => 'AKTIVASI_LAMA',
                'consent'           => true,
            ],
            [
                'no_rm'             => 'RM-2026-0002',
                'nik'               => '3402025507780002',
                'no_bpjs'           => '0001458900002',
                'nama_lengkap'      => 'Siti Aminah',
                'tgl_lahir'         => '1978-07-15',
                'jenis_kelamin'     => 'P',
                'no_hp'             => '081234560102',
                'alamat'            => 'Jl. Imogiri Barat KM 7, Jetis, Bantul, DIY',
                'username'          => 'siti.pbi',
                'status_verifikasi' => 'TERVERIFIKASI_LOKET',
                'sumber_daftar'     => 'AKTIVASI_LAMA',
                'consent'           => true,
            ],
            [
                'no_rm'             => 'RM-2026-0003',
                'nik'               => '3402030811850003',
                'no_bpjs'           => '0001458900003',
                'nama_lengkap'      => 'Bambang Suryanto',
                'tgl_lahir'         => '1985-11-08',
                'jenis_kelamin'     => 'L',
                'no_hp'             => '081234560103',
                'alamat'            => 'Jl. Parangtritis KM 8, Sewon, Bantul, DIY',
                'username'          => null, // Pasien lama belum aktivasi portal
                'status_verifikasi' => null,
                'sumber_daftar'     => null,
                'consent'           => false,
            ],
            [
                'no_rm'             => 'RM-2026-0004',
                'nik'               => '3471014406930004',
                'no_bpjs'           => null,
                'nama_lengkap'      => 'Rina Kusumawati',
                'tgl_lahir'         => '1993-06-04',
                'jenis_kelamin'     => 'P',
                'no_hp'             => '081234560104',
                'alamat'            => 'Jl. Prawirotaman No. 18, Mergangsan, Yogyakarta',
                'username'          => 'rina.umum',
                'status_verifikasi' => 'TERVERIFIKASI_LOKET',
                'sumber_daftar'     => 'AKTIVASI_LAMA',
                'consent'           => true,
            ],
            [
                'no_rm'             => 'RM-2026-0005',
                'nik'               => '3402042109970005',
                'no_bpjs'           => null,
                'nama_lengkap'      => 'Dimas Pratama',
                'tgl_lahir'         => '1997-09-21',
                'jenis_kelamin'     => 'L',
                'no_hp'             => '081234560105',
                'alamat'            => 'Jl. Kasihan No. 42, Kasihan, Bantul, DIY',
                'username'          => 'dimas.prareg',
                'status_verifikasi' => 'BELUM_VERIFIKASI_LOKET', // Siap uji booking H-1 & verifikasi loket
                'sumber_daftar'     => 'PRA_REGISTRASI_BARU',
                'consent'           => false,
            ],
            [
                'no_rm'             => 'RM-2026-0006',
                'nik'               => '3471026004910006',
                'no_bpjs'           => null,
                'nama_lengkap'      => 'Nadia Kartika',
                'tgl_lahir'         => '1991-04-20',
                'jenis_kelamin'     => 'P',
                'no_hp'             => '081234560106',
                'alamat'            => 'Jl. Kaliurang KM 6, Depok, Sleman, DIY',
                'username'          => 'nadia.prudential',
                'status_verifikasi' => 'TERVERIFIKASI_LOKET',
                'sumber_daftar'     => 'AKTIVASI_LAMA',
                'consent'           => true,
            ],
            [
                'no_rm'             => 'RM-2026-0007',
                'nik'               => '3471031508840007',
                'no_bpjs'           => null,
                'nama_lengkap'      => 'Hendra Gunawan',
                'tgl_lahir'         => '1984-08-15',
                'jenis_kelamin'     => 'L',
                'no_hp'             => '081234560107',
                'alamat'            => 'Jl. Cik Di Tiro No. 25, Gondokusuman, Yogyakarta',
                'username'          => 'hendra.allianz',
                'status_verifikasi' => 'TERVERIFIKASI_LOKET',
                'sumber_daftar'     => 'AKTIVASI_LAMA',
                'consent'           => true,
            ],
            [
                'no_rm'             => 'RM-2026-0008',
                'nik'               => '3402054902940008',
                'no_bpjs'           => null,
                'nama_lengkap'      => 'Dewi Lestari',
                'tgl_lahir'         => '1994-02-09',
                'jenis_kelamin'     => 'P',
                'no_hp'             => '081234560108',
                'alamat'            => 'Jl. Wonosari KM 7, Banguntapan, Bantul, DIY',
                'username'          => null, // Pasien lama perusahaan, siap aktivasi mandiri
                'status_verifikasi' => null,
                'sumber_daftar'     => null,
                'consent'           => false,
            ],
        ];

        foreach ($patients as $p) {
            $existing = $db->table('pasien')->where('nik', $p['nik'])->get()->getRowArray();
            if (! $existing) {
                $db->table('pasien')->insert([
                    'no_rm'         => $p['no_rm'],
                    'nik'           => $p['nik'],
                    'no_bpjs'       => $p['no_bpjs'],
                    'nama_lengkap'  => $p['nama_lengkap'],
                    'tgl_lahir'     => $p['tgl_lahir'],
                    'jenis_kelamin' => $p['jenis_kelamin'],
                    'no_hp'         => $p['no_hp'],
                    'alamat'        => $p['alamat'],
                    'status_pasien' => 'AKTIF',
                ]);
                $pasienId = (int) $db->insertID();
            } else {
                $pasienId = (int) $existing['id'];
            }

            if ($p['username'] === null) {
                continue;
            }

            $user = $db->table('users')->where('LOWER(username)', strtolower($p['username']))->get()->getRowArray();
            if (! $user) {
                $db->table('users')->insert([
                    'role_id'       => $roleId,
                    'username'      => $p['username'],
                    'password_hash' => $hash,
                    'nama_lengkap'  => $p['nama_lengkap'],
                    'status_aktif'  => true,
                ]);
                $userId = (int) $db->insertID();
            } else {
                $userId = (int) $user['id'];
            }

            if ($db->tableExists('pasien_portal_verifikasi')) {
                $db->query(
                    "INSERT INTO pasien_portal_verifikasi
                        (pasien_id, user_id, status_verifikasi, sumber_daftar, general_consent_signed, verified_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON CONFLICT (pasien_id) DO UPDATE SET
                        user_id                = EXCLUDED.user_id,
                        status_verifikasi      = EXCLUDED.status_verifikasi,
                        sumber_daftar          = EXCLUDED.sumber_daftar,
                        general_consent_signed = EXCLUDED.general_consent_signed,
                        updated_at             = EXCLUDED.updated_at",
                    [
                        $pasienId,
                        $userId,
                        $p['status_verifikasi'],
                        $p['sumber_daftar'],
                        $p['consent'] ? 'true' : 'false',
                        $p['consent'] ? $now : null,
                        $now,
                    ]
                );
            }
        }

        echo "[OK] CleanPatientMasterSeeder: 8 pasien bersih (BPJS, Umum, Asuransi Swasta, Perusahaan) siap digunakan. Password portal: Pasien123!\n";
    }

    private function ensureGuarantors($db): void
    {
        if (! $db->tableExists('penjamin')) {
            return;
        }

        $defaults = [
            ['kode_penjamin' => 'BPJS',     'nama_penjamin' => 'BPJS Kesehatan (JKN)',                       'tipe_penjamin' => 'BPJS',     'batas_hari_daftar' => 30, 'wajib_bridging_vclaim' => true],
            ['kode_penjamin' => 'UMUM',     'nama_penjamin' => 'Umum / Mandiri (Pribadi)',                   'tipe_penjamin' => 'UMUM',     'batas_hari_daftar' => 5,  'wajib_bridging_vclaim' => false],
            ['kode_penjamin' => 'ASURANSI', 'nama_penjamin' => 'Asuransi Swasta & TPA (AdMedika / Cashless)','tipe_penjamin' => 'ASURANSI', 'batas_hari_daftar' => 5,  'wajib_bridging_vclaim' => false],
            ['kode_penjamin' => 'KORPORAT', 'nama_penjamin' => 'Jaminan Perusahaan / Instansi (Corporate B2B)','tipe_penjamin' => 'ASURANSI','batas_hari_daftar' => 5,  'wajib_bridging_vclaim' => false],
        ];

        foreach ($defaults as $g) {
            $exists = $db->table('penjamin')
                ->where('UPPER(kode_penjamin)', $g['kode_penjamin'])
                ->get()
                ->getRowArray();

            if (! $exists) {
                $db->table('penjamin')->insert($g);
            }
        }
    }
}
