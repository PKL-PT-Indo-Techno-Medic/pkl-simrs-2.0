<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeder idempoten layanan klinis rawat jalan non-linier:
 * - Role PENUNJANG_MEDIS & akun demo penunjang_01 (Password123!)
 * - Tarif pemeriksaan Lab, Radiologi, Rehab Medik
 * - Katalog master_pemeriksaan_penunjang
 * - Contoh template_soap_dokter untuk dokter yang tersedia
 */
class NonLinearClinicalMasterSeeder extends Seeder
{
    public function run(): void
    {
        $db = $this->db;

        // 1. Pastikan role PENUNJANG_MEDIS tersedia
        $role = $db->table('roles')->where('kode_role', 'PENUNJANG_MEDIS')->get()->getRowArray();
        if (! $role) {
            $db->table('roles')->insert([
                'kode_role' => 'PENUNJANG_MEDIS',
                'nama_role' => 'Petugas Penunjang Medis',
                'deskripsi' => 'Instalasi Laboratorium, Radiologi, dan Rehabilitasi Medik',
            ]);
            $roleId = (int) $db->insertID();
        } else {
            $roleId = (int) $role['id'];
        }

        // 2. Akun demo penunjang_01 (Password123!)
        $existingUser = $db->table('users')->where('username', 'penunjang_01')->get()->getRowArray();
        if (! $existingUser) {
            $hash = password_hash('Password123!', defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT);
            $db->table('users')->insert([
                'role_id'       => $roleId,
                'username'      => 'penunjang_01',
                'password_hash' => $hash,
                'nama_lengkap'  => 'Analis Lab & Penunjang Medis',
                'status_aktif'  => true,
            ]);
        }

        // 3. Tarif layanan penunjang (idempoten via ON CONFLICT)
        $tarifs = [
            ['PNJ-LAB-DL', 'Laboratorium Darah Lengkap (CBC)', 'PENUNJANG_LAB', '90.59', 'UMUM', 65000, 20000, 85000],
            ['PNJ-LAB-GDS', 'Laboratorium Gula Darah Sewaktu (GDS)', 'PENUNJANG_LAB', '90.59', 'UMUM', 25000, 10000, 35000],
            ['PNJ-LAB-UR', 'Laboratorium Urine Rutin / Lengkap', 'PENUNJANG_LAB', '91.39', 'UMUM', 35000, 10000, 45000],
            ['PNJ-LAB-CR', 'Laboratorium Kreatinin & Ureum', 'PENUNJANG_LAB', '90.59', 'UMUM', 55000, 15000, 70000],
            ['PNJ-RAD-THX', 'Radiologi Foto Thorax PA', 'PENUNJANG_RAD', '87.44', 'UMUM', 110000, 40000, 150000],
            ['PNJ-RAD-USG', 'Radiologi USG Abdomen Lengkap', 'PENUNJANG_RAD', '88.76', 'UMUM', 210000, 90000, 300000],
            ['PNJ-RHB-IR', 'Rehab Medik Fisioterapi Inframerah', 'PENUNJANG_REHAB', '93.35', 'UMUM', 60000, 30000, 90000],
            ['PNJ-RHB-ROM', 'Rehab Medik Latihan ROM & Mobilisasi', 'PENUNJANG_REHAB', '93.12', 'UMUM', 75000, 35000, 110000],
        ];

        $tarifMap = [];
        foreach ($tarifs as [$kode, $nama, $kat, $icd9, $penj, $jrs, $jmed, $tot]) {
            $db->query(
                "INSERT INTO master_tarif_layanan (
                    kode_layanan, nama_layanan, kategori, kode_icd9_ref, jenis_penjamin,
                    kelas_rawat, tarif_jasa_rs, tarif_jasa_medis, tarif_total, berlaku_mulai
                 ) VALUES (?, ?, ?, ?, ?, 'RAWAT_JALAN', ?, ?, ?, CURRENT_DATE)
                 ON CONFLICT (kode_layanan) DO NOTHING",
                [$kode, $nama, $kat, $icd9, $penj, $jrs, $jmed, $tot]
            );
            $tRow = $db->table('master_tarif_layanan')->select('tarif_id')->where('kode_layanan', $kode)->get()->getRowArray();
            $tarifMap[$kode] = $tRow ? (int) $tRow['tarif_id'] : null;
        }

        // 4. Master pemeriksaan penunjang (Lab, Radiologi, Rehab Medik)
        $pemeriksaan = [
            ['LAB-DL', 'Darah Lengkap (Hb, Leukosit, Trombosit, Ht)', 'LAB', 'PNJ-LAB-DL', 'g/dL', 'Hb 12-16 | Leukosit 4-10 rb | Trombosit 150-400 rb', '58410-2'],
            ['LAB-GDS', 'Gula Darah Sewaktu (GDS)', 'LAB', 'PNJ-LAB-GDS', 'mg/dL', '70 - 140', '2345-7'],
            ['LAB-UR', 'Urine Lengkap / Rutin', 'LAB', 'PNJ-LAB-UR', 'kualitatif', 'Jernih, Kuning, Leukosit <5/LPB', '24356-8'],
            ['LAB-CR', 'Kreatinin Serum', 'LAB', 'PNJ-LAB-CR', 'mg/dL', '0.6 - 1.3', '2160-0'],
            ['RAD-THX', 'Foto Thorax PA', 'RADIOLOGI', 'PNJ-RAD-THX', 'deskriptif', 'Cor & Pulmo dalam batas normal', '36643-5'],
            ['RAD-USG', 'USG Abdomen Lengkap', 'RADIOLOGI', 'PNJ-RAD-USG', 'deskriptif', 'Hepar, GB, Lien, Ren dalam batas normal', '24558-9'],
            ['RHB-IR', 'Fisioterapi Inframerah (IR)', 'REHAB', 'PNJ-RHB-IR', 'sesi', 'Nyeri berkurang / toleransi baik', '72133-2'],
            ['RHB-ROM', 'Latihan ROM & Mobilisasi Sendi', 'REHAB', 'PNJ-RHB-ROM', 'sesi', 'Peningkatan derajat gerak sendi', '72134-0'],
        ];

        foreach ($pemeriksaan as [$kode, $nama, $unit, $tarifKode, $satuan, $rujukan, $loinc]) {
            $exists = $db->table('master_pemeriksaan_penunjang')->where('kode_pemeriksaan', $kode)->get()->getRowArray();
            if (! $exists) {
                $db->table('master_pemeriksaan_penunjang')->insert([
                    'kode_pemeriksaan' => $kode,
                    'nama_pemeriksaan' => $nama,
                    'unit_penunjang'   => $unit,
                    'tarif_id'         => $tarifMap[$tarifKode] ?? null,
                    'satuan'           => $satuan,
                    'nilai_rujukan'    => $rujukan,
                    'kode_loinc'       => $loinc,
                    'status_aktif'     => true,
                ]);
            }
        }

        // 5. Template SOAP Cepat untuk dokter pertama (DR-UMU-01 / dokter aktif pertama)
        $dokter = $db->table('dokter')->where('kode_dokter_rs', 'DR-UMU-01')->get()->getRowArray()
            ?? $db->table('dokter')->where('status_aktif', true)->orderBy('id', 'ASC')->get()->getRowArray();

        if ($dokter) {
            $dokterId = (int) $dokter['id'];
            $templates = [
                [
                    'nama_template'      => 'ISPA Akut Rawat Jalan',
                    'kode_icd10_default' => 'J06.9',
                    'subjective_tpl'     => 'Batuk, pilek, nyeri tenggorokan ringan sejak 2 hari. Demam hilang timbul.',
                    'objective_tpl'      => 'Kesadaran compos mentis. Faring hiperemis ringan, rhonki -/-, wheezing -/-.',
                    'status_lokalis_tpl' => 'THT: Tonsil T1/T1, faring hiperemis minimal.',
                    'assessment_tpl'     => 'Infeksi Saluran Pernapasan Akut (ISPA) non-komplikata.',
                    'plan_tpl'           => 'Edukasi istirahat cukup, hidrasi oral, antipiretik/simptomatik sesuai keluhan.',
                ],
                [
                    'nama_template'      => 'Hipertensi Esensial Kontrol',
                    'kode_icd10_default' => 'I10',
                    'subjective_tpl'     => 'Kontrol rutin hipertensi. Tidak ada nyeri kepala hebat, sesak, atau nyeri dada.',
                    'objective_tpl'      => 'Kesadaran compos mentis. Cor S1/S2 reguler, murmur (-), edema tungkai (-/-).',
                    'status_lokalis_tpl' => 'Kardiopulmonal dalam batas normal.',
                    'assessment_tpl'     => 'Hipertensi esensial terkontrol / evaluasi target tekanan darah.',
                    'plan_tpl'           => 'Lanjutkan antihipertensi rutin, edukasi diet rendah garam, kontrol 30 hari.',
                ],
            ];

            foreach ($templates as $tpl) {
                $exists = $db->table('template_soap_dokter')
                    ->where(['dokter_id' => $dokterId, 'nama_template' => $tpl['nama_template']])
                    ->get()->getRowArray();
                if (! $exists) {
                    $tpl['dokter_id']    = $dokterId;
                    $tpl['status_aktif'] = true;
                    $db->table('template_soap_dokter')->insert($tpl);
                }
            }
        }
    }
}
