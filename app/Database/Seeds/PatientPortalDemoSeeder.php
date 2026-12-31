<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class PatientPortalDemoSeeder extends Seeder
{
    public function run()
    {
        $db   = $this->db;
        $role = $db->table('roles')->select('id')->where('kode_role', 'PASIEN')->get()->getRowArray();
        if (! $role) {
            echo "[SKIP] Role PASIEN tidak ditemukan.\n";
            return;
        }
        $roleId = (int) $role['id'];
        $algo   = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash   = password_hash('Pasien123!', $algo);
        $now    = date('Y-m-d H:i:sP');

        // Catatan skema aktual: users hanya 7 kolom (tanpa pasien_id/created_at/updated_at);
        // pasien memakai status_pasien='AKTIF' (tanpa updated_at).
        $fixtures = [
            [
                'no_rm'             => 'RM-PRT-0001',
                'nik'               => '3402011504900001',
                'no_bpjs'           => '0001234567891',
                'nama_lengkap'      => 'Budi Santoso (Portal BPJS)',
                'tgl_lahir'         => '1990-04-15',
                'jenis_kelamin'     => 'L',
                'no_hp'             => '081234560001',
                'alamat'            => 'Jl. Bantul KM 6, Sewon, Bantul, DIY',
                'username'          => 'budi.portal',
                'create_user'       => true,
                'status_verifikasi' => 'TERVERIFIKASI_LOKET',
                'sumber_daftar'     => 'AKTIVASI_LAMA',
                'consent'           => true,
            ],
            [
                'no_rm'             => 'RM-PRT-0002',
                'nik'               => '3402012008950002',
                'no_bpjs'           => null,
                'nama_lengkap'      => 'Siti Rahmawati (Pra-Reg Umum)',
                'tgl_lahir'         => '1995-08-20',
                'jenis_kelamin'     => 'P',
                'no_hp'             => '081234560002',
                'alamat'            => 'Jl. Parangtritis KM 7, Bantul, DIY',
                'username'          => 'siti.prareg',
                'create_user'       => true,
                'status_verifikasi' => 'BELUM_VERIFIKASI_LOKET',
                'sumber_daftar'     => 'PRA_REGISTRASI_BARU',
                'consent'           => false,
            ],
            [
                'no_rm'             => 'RM-PRT-0003',
                'nik'               => '3402011002880003',
                'no_bpjs'           => '0001234567893',
                'nama_lengkap'      => 'Hendra Wijaya (Belum Aktivasi)',
                'tgl_lahir'         => '1988-02-10',
                'jenis_kelamin'     => 'L',
                'no_hp'             => '081234560003',
                'alamat'            => 'Jl. Imogiri Barat KM 5, Bantul, DIY',
                'username'          => null,
                'create_user'       => false,
                'status_verifikasi' => null,
                'sumber_daftar'     => null,
                'consent'           => false,
            ],
        ];

        foreach ($fixtures as $f) {
            $pasien = $db->table('pasien')->where('nik', $f['nik'])->get()->getRowArray();
            if (! $pasien) {
                $db->table('pasien')->insert([
                    'no_rm'         => $f['no_rm'],
                    'nik'           => $f['nik'],
                    'no_bpjs'       => $f['no_bpjs'],
                    'nama_lengkap'  => $f['nama_lengkap'],
                    'tgl_lahir'     => $f['tgl_lahir'],
                    'jenis_kelamin' => $f['jenis_kelamin'],
                    'no_hp'         => $f['no_hp'],
                    'alamat'        => $f['alamat'],
                    'status_pasien' => 'AKTIF',
                ]);
                $pasienId = (int) $db->insertID();
            } else {
                $pasienId = (int) $pasien['id'];
            }

            if (! $f['create_user'] || $f['username'] === null) {
                continue;
            }

            $user = $db->table('users')->where('LOWER(username)', strtolower($f['username']))->get()->getRowArray();
            if (! $user) {
                $db->table('users')->insert([
                    'role_id'       => $roleId,
                    'username'      => $f['username'],
                    'password_hash' => $hash,
                    'nama_lengkap'  => $f['nama_lengkap'],
                    'status_aktif'  => true,
                ]);
                $userId = (int) $db->insertID();
            } else {
                $userId = (int) $user['id'];
            }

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
                    $f['status_verifikasi'],
                    $f['sumber_daftar'],
                    $f['consent'] ? 'true' : 'false',
                    $f['consent'] ? $now : null,
                    $now,
                ]
            );
        }

        echo "[OK] PatientPortalDemoSeeder selesai (3 skenario pasien siap uji, password default: Pasien123!).\n";
    }
}
