<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Seeder Awal Titik 2 Langkah 1 (S1):
 * - 5 Role Baru (PERAWAT, DOKTER, APOTEKER, ADMIN_KFT, ADMIN_TARIF) + akun demo (Password123!)
 * - Poliklinik Umum + Dokter Umum + user_klinis_mapping
 * - Katalog awal Master Referensi TTV, ICD-10 (IM), ICD-9-CM, Tarif Layanan, Zat Aktif, Obat/BHP, Aturan Dosis, Interaksi & Batch FEFO
 *
 * Idempotent: aman dijalankan berulang kali tanpa merusak data Titik 1.
 */
class Titik2MasterS1Seeder extends Seeder
{
    public function run(): void
    {
        $tz    = new DateTimeZone('Asia/Jakarta');
        $now   = new DateTimeImmutable('now', $tz);
        $nowTs = $now->format('Y-m-d H:i:s');
        $today = $now->format('Y-m-d');

        $passwordHash = password_hash(
            'Password123!',
            defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT
        );

        // 1. Roles Klinis & Master (5 Role Baru)
        $roles = [
            ['PERAWAT', 'Perawat Nurse Station', 'Skrining TTV berbasis usia, alergi, status hamil/menyusui, dan eskalasi IGD'],
            ['DOKTER', 'Dokter Poliklinik', 'Pemeriksaan SOAP, diagnosa ICD-10, tindakan/BHP, e-prescribing, dan sign RME'],
            ['APOTEKER', 'Apoteker Farmasi', 'Telaah 3 aspek, dispensing FEFO, klarifikasi, beli luar, dan retur obat'],
            ['ADMIN_KFT', 'Admin KFT & CDSS', 'Tata kelola zat aktif, ATC, alergi silang, obat/BHP, aturan dosis, interaksi, dan batch'],
            ['ADMIN_TARIF', 'Admin Tarif & Koding', 'Tata kelola master tarif layanan, ICD-10/ICD-9-CM versi IM, dan referensi TTV'],
        ];

        $roleIds = [];
        foreach ($roles as [$kode, $nama, $desc]) {
            $existing = $this->db->table('roles')->where('kode_role', $kode)->get()->getRowArray();
            if ($existing) {
                $roleIds[$kode] = (int) $existing['id'];
            } else {
                $this->db->table('roles')->insert([
                    'kode_role' => $kode,
                    'nama_role' => $nama,
                    'deskripsi' => $desc,
                ]);
                $roleIds[$kode] = (int) $this->db->insertID();
            }
        }

        // 2. Akun Demo 5 Role (Password: Password123!)
        $accounts = [
            ['PERAWAT', 'perawat_umum', 'Ns. Rina Kartika, S.Kep'],
            ['DOKTER', 'dokter_umum', 'dr. Andi Pratama (Poli Umum)'],
            ['APOTEKER', 'apoteker_01', 'apt. Maya Sari, S.Farm'],
            ['ADMIN_KFT', 'admin_kft', 'Admin KFT & Farmakologi'],
            ['ADMIN_TARIF', 'admin_tarif', 'Admin Tarif & Koding Casemix'],
        ];

        $userIds = [];
        foreach ($accounts as [$roleKode, $username, $namaLengkap]) {
            $u = $this->db->table('users')->where('username', $username)->get()->getRowArray();
            if ($u) {
                $userIds[$username] = (int) $u['id'];
            } else {
                $this->db->table('users')->insert([
                    'role_id'       => $roleIds[$roleKode],
                    'username'      => $username,
                    'password_hash' => $passwordHash,
                    'nama_lengkap'  => $namaLengkap,
                    'status_aktif'  => true,
                ]);
                $userIds[$username] = (int) $this->db->insertID();
            }
        }

        // 3. Pastikan Poli Umum & Dokter Umum ada di Master Titik 1 untuk mapping nakes
        $poliUmum = $this->db->table('poliklinik')->where('kode_poli_rs', 'UMU')->get()->getRowArray();
        if (! $poliUmum) {
            $this->db->table('poliklinik')->insert([
                'kode_poli_rs'    => 'UMU',
                'kode_poli_bpjs'  => 'UMU',
                'ihs_location_id' => 'loc-umu-001',
                'nama_poli'       => 'Poli Umum',
                'zona_layanan'    => 'ZONA_1',
                'status_aktif'    => true,
            ]);
            $poliUmumId = (int) $this->db->insertID();
        } else {
            $poliUmumId = (int) $poliUmum['id'];
        }

        $dokterUmum = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-UMU-01')->get()->getRowArray();
        if (! $dokterUmum) {
            $this->db->table('dokter')->insert([
                'kode_dokter_rs'      => 'DR-UMU-01',
                'kode_dokter_bpjs'    => '10001',
                'ihs_practitioner_id' => 'prac-10001',
                'nama_dokter'         => 'dr. Andi Pratama',
                'spesialisasi'        => 'Dokter Umum',
                'no_sip'              => 'SIP/UMU/2026/001',
                'status_aktif'        => true,
            ]);
            $dokterUmumId = (int) $this->db->insertID();
        } else {
            $dokterUmumId = (int) $dokterUmum['id'];
        }

        // 4. User Klinis Mapping (Perawat, Dokter, Apoteker)
        $mappings = [
            [$userIds['perawat_umum'], $poliUmumId, null, 1],
            [$userIds['dokter_umum'], $poliUmumId, $dokterUmumId, 1],
            [$userIds['apoteker_01'], null, null, 1],
        ];
        foreach ($mappings as [$uId, $pId, $dId, $depoId]) {
            $m = $this->db->table('user_klinis_mapping')->where('user_id', $uId)->get()->getRowArray();
            if (! $m) {
                $this->db->table('user_klinis_mapping')->insert([
                    'user_id'       => $uId,
                    'poliklinik_id' => $pId,
                    'dokter_id'     => $dId,
                    'depo_id'       => $depoId,
                    'is_active'     => true,
                    'created_at'    => $nowTs,
                    'updated_at'    => $nowTs,
                ]);
            }
        }

        // 5. Master Referensi TTV Berbasis Usia (hari)
        if ((int) $this->db->table('master_referensi_ttv')->countAllResults() === 0) {
            $ttvRows = [
                // Dewasa (6570 - 21900 hari ~ 18-60 thn) & Lansia (>21900)
                ['SISTOL', 6570, 36500, 80, 90, 129, 180, 'mmHg'],
                ['DIASTOL', 6570, 36500, 50, 60, 84, 120, 'mmHg'],
                ['NADI', 6570, 36500, 45, 60, 100, 130, 'x/menit'],
                ['SUHU', 0, 36500, 35.0, 36.1, 37.5, 39.5, 'C'],
                ['RR', 6570, 36500, 10, 12, 20, 30, 'x/menit'],
                ['SPO2', 0, 36500, 90, 95, 100, null, '%'],
                // Neonatus (0 - 28 hari) & Bayi (29 - 365 hari)
                ['SISTOL', 0, 28, 50, 60, 85, 100, 'mmHg'],
                ['NADI', 0, 28, 90, 110, 160, 190, 'x/menit'],
                ['RR', 0, 28, 25, 30, 60, 70, 'x/menit'],
                ['NADI', 29, 365, 80, 100, 150, 180, 'x/menit'],
                ['RR', 29, 365, 20, 25, 45, 60, 'x/menit'],
                // Anak (366 - 6569 hari)
                ['SISTOL', 366, 6569, 70, 85, 115, 150, 'mmHg'],
                ['NADI', 366, 6569, 60, 70, 120, 150, 'x/menit'],
                ['RR', 366, 6569, 14, 18, 30, 45, 'x/menit'],
            ];
            foreach ($ttvRows as [$p, $minH, $maxH, $kr, $nMin, $nMax, $kt, $sat]) {
                $this->db->table('master_referensi_ttv')->insert([
                    'parameter'     => $p,
                    'usia_min_hari' => $minH,
                    'usia_max_hari' => $maxH,
                    'kritis_rendah' => $kr,
                    'normal_min'    => $nMin,
                    'normal_max'    => $nMax,
                    'kritis_tinggi' => $kt,
                    'satuan'        => $sat,
                    'status_aktif'  => true,
                ]);
            }
        }

        // 6. Master ICD-10 (Standar & IM) & ICD-9-CM
        $icd10Rows = [
            ['I10', 'ICD10_2010', false, 'Essential (primary) hypertension', 'Hipertensi esensial (primer)'],
            ['J06.9', 'ICD10_2010', false, 'Acute upper respiratory infection, unspecified', 'Infeksi saluran pernapasan atas akut (ISPA)'],
            ['E11.9', 'ICD10_2010', false, 'Type 2 diabetes mellitus without complications', 'Diabetes melitus tipe 2 tanpa komplikasi'],
            ['A09', 'ICD10_IM', true, 'Infectious gastroenteritis and colitis, unspecified', 'Gastroenteritis dan kolitis infeksius (IM)'],
            ['K29.7', 'ICD10_2010', false, 'Gastritis, unspecified', 'Gastritis tidak spesifik'],
        ];
        foreach ($icd10Rows as [$kode, $versi, $isIm, $en, $id]) {
            $exists = $this->db->table('master_icd10')->where(['kode_icd10' => $kode, 'versi_kode' => $versi])->get()->getRowArray();
            if (! $exists) {
                $this->db->table('master_icd10')->insert([
                    'kode_icd10' => $kode,
                    'versi_kode' => $versi,
                    'is_im'      => $isIm,
                    'nama_en'    => $en,
                    'nama_id'    => $id,
                    'is_active'  => true,
                ]);
            }
        }
        if ($this->db->DBDriver === 'Postgre') {
            $this->db->query("UPDATE master_icd10 SET search_vector = to_tsvector('simple', coalesce(kode_icd10,'') || ' ' || coalesce(nama_en,'') || ' ' || coalesce(nama_id,'')) WHERE search_vector IS NULL");
        }

        $icd9Rows = [
            ['89.03', 'ICD9_2010', false, 'Interview and evaluation, described as comprehensive'],
            ['93.94', 'ICD9_2010', false, 'Respiratory medication administered by nebulizer'],
            ['93.57', 'ICD9_IM', true, 'Application of other wound dressing (Perawatan Luka IM)'],
        ];
        foreach ($icd9Rows as [$kode, $versi, $isIm, $desc]) {
            $exists = $this->db->table('master_icd9cm')->where(['kode_icd9' => $kode, 'versi_kode' => $versi])->get()->getRowArray();
            if (! $exists) {
                $this->db->table('master_icd9cm')->insert([
                    'kode_icd9'  => $kode,
                    'versi_kode' => $versi,
                    'is_im'      => $isIm,
                    'deskripsi'  => $desc,
                    'is_active'  => true,
                ]);
            }
        }
        if ($this->db->DBDriver === 'Postgre') {
            $this->db->query("UPDATE master_icd9cm SET search_vector = to_tsvector('simple', coalesce(kode_icd9,'') || ' ' || coalesce(deskripsi,'')) WHERE search_vector IS NULL");
        }

        // 7. Master Tarif Layanan
        $tarifRows = [
            ['KONSUL-UMU-BPJS', 'Jasa Konsultasi Dokter Poli Umum (BPJS)', 'JASA_KONSUL', '89.03', 'BPJS', 'RAWAT_JALAN', 15000, 35000, 50000],
            ['KONSUL-UMU-UMUM', 'Jasa Konsultasi Dokter Poli Umum (Umum)', 'JASA_KONSUL', '89.03', 'UMUM', 'RAWAT_JALAN', 20000, 45000, 65000],
            ['TIND-NEBU-UMUM', 'Tindakan Nebulizer Poli Umum', 'TINDAKAN', '93.94', 'UMUM', 'RAWAT_JALAN', 35000, 25000, 60000],
            ['TIND-LUKA-BPJS', 'Perawatan Luka Ringan', 'TINDAKAN', '93.57', 'BPJS', 'RAWAT_JALAN', 25000, 20000, 45000],
            ['BHP-SPUIT-3CC', 'Pemakaian BHP Spuit 3 cc', 'BHP', null, 'UMUM', 'RAWAT_JALAN', 5000, 0, 5000],
        ];
        foreach ($tarifRows as [$kode, $nama, $kat, $icd9, $penj, $kelas, $jrs, $jmed, $tot]) {
            if (! $this->db->table('master_tarif_layanan')->where('kode_layanan', $kode)->get()->getRowArray()) {
                $this->db->table('master_tarif_layanan')->insert([
                    'kode_layanan'     => $kode,
                    'nama_layanan'     => $nama,
                    'kategori'         => $kat,
                    'kode_icd9_ref'    => $icd9,
                    'jenis_penjamin'   => $penj,
                    'kelas_rawat'      => $kelas,
                    'tarif_jasa_rs'    => $jrs,
                    'tarif_jasa_medis' => $jmed,
                    'tarif_total'      => $tot,
                    'berlaku_mulai'    => $today,
                    'berlaku_sampai'   => null,
                    'is_active'        => true,
                ]);
            }
        }

        // 8. Master Zat Aktif (CDSS)
        $kftUserId = $userIds['admin_kft'];
        $zatRows   = [
            ['Paracetamol', 'N02BE01', null, 'AMAN', 'AMAN', true],
            ['Amoxicillin', 'J01CA04', 'BETA_LAKTAM_PENISILIN', 'AMAN', 'AMAN', true],
            ['Ibuprofen', 'M01AE01', 'NSAID', 'HINDARI_TRIMESTER_3', 'HATI_HATI', true],
            ['Amlodipine', 'C08CA01', null, 'HATI_HATI', 'HATI_HATI', true],
            ['Metformin', 'A10BA02', null, 'HATI_HATI', 'AMAN', true],
        ];
        $zatIds = [];
        foreach ($zatRows as [$nama, $atc, $alergi, $hamil, $menyusui, $ver]) {
            $z = $this->db->table('master_zat_aktif')->where('nama_zat', $nama)->get()->getRowArray();
            if ($z) {
                $zatIds[$nama] = (int) $z['zat_aktif_id'];
            } else {
                $this->db->table('master_zat_aktif')->insert([
                    'nama_zat'               => $nama,
                    'kode_atc'               => $atc,
                    'kelompok_alergi_silang' => $alergi,
                    'kategori_hamil'         => $hamil,
                    'kategori_menyusui'      => $menyusui,
                    'verified_by_kft'        => $ver,
                    'verified_by_user_id'    => $kftUserId,
                    'updated_at'             => $nowTs,
                ]);
                $zatIds[$nama] = (int) $this->db->insertID();
            }
        }

        // 9. Master Obat & BHP (Opsi A: kategori_item = OBAT / BHP)
        $obatRows = [
            ['KFA-PCT-500', 'Paracetamol', 'Sanmol 500 mg Tablet', 'Tablet', '500 mg', 'Tablet', 'OBAT', true, null, 500, 'Paracetamol', 500, 'mg'],
            ['KFA-AMX-500', 'Amoxicillin', 'Amoxicillin 500 mg Kaplet', 'Kaplet', '500 mg', 'Kaplet', 'OBAT', true, 'Infeksi bakteri terindikasi', 800, 'Amoxicillin', 500, 'mg'],
            ['KFA-IBU-400', 'Ibuprofen', 'Proris 400 mg Tablet', 'Tablet', '400 mg', 'Tablet', 'OBAT', true, null, 900, 'Ibuprofen', 400, 'mg'],
            ['KFA-AML-5', 'Amlodipine', 'Amlodipine 5 mg Tablet', 'Tablet', '5 mg', 'Tablet', 'OBAT', true, 'Maks 30 tablet/bulan', 1200, 'Amlodipine', 5, 'mg'],
            ['KFA-MET-500', 'Metformin', 'Glucophage 500 mg Tablet', 'Tablet', '500 mg', 'Tablet', 'OBAT', true, null, 1100, 'Metformin', 500, 'mg'],
            ['KFA-BHP-SP3', 'Spuit 3 cc', 'Spuit Steril 3 cc', 'Alat Suntik', '3 ml', 'Pcs', 'BHP', false, null, 5000, null, 0, ''],
            ['KFA-BHP-KASA', 'Kasa Steril', 'Kasa Hidrofil Steril 16x16', 'Kasa', '16x16 cm', 'Pack', 'BHP', false, null, 7500, null, 0, ''],
        ];
        $obatIds = [];
        foreach ($obatRows as [$kfa, $gen, $dag, $bentuk, $kek, $sat, $kat, $fornas, $rest, $harga, $zatNama, $kadar, $satKadar]) {
            $o = $this->db->table('master_obat')->where('kode_kfa', $kfa)->get()->getRowArray();
            if ($o) {
                $obatIds[$kfa] = (int) $o['obat_id'];
            } else {
                $this->db->table('master_obat')->insert([
                    'kode_kfa'         => $kfa,
                    'nama_generik'     => $gen,
                    'nama_dagang'      => $dag,
                    'bentuk_sediaan'   => $bentuk,
                    'kekuatan'         => $kek,
                    'satuan'           => $sat,
                    'kategori_item'    => $kat,
                    'is_fornas'        => $fornas,
                    'restriksi_fornas' => $rest,
                    'harga_jual'       => $harga,
                    'is_active'        => true,
                ]);
                $obatIds[$kfa] = (int) $this->db->insertID();
            }

            if ($zatNama !== null && isset($zatIds[$zatNama])) {
                $link = $this->db->table('obat_zat_aktif')->where([
                    'obat_id'      => $obatIds[$kfa],
                    'zat_aktif_id' => $zatIds[$zatNama],
                ])->get()->getRowArray();
                if (! $link) {
                    $this->db->table('obat_zat_aktif')->insert([
                        'obat_id'          => $obatIds[$kfa],
                        'zat_aktif_id'     => $zatIds[$zatNama],
                        'kadar_per_satuan' => $kadar,
                        'satuan_kadar'     => $satKadar,
                    ]);
                }
            }
        }

        // 10. Master Aturan Dosis & Interaksi Obat
        if ((int) $this->db->table('master_aturan_dosis')->countAllResults() === 0) {
            $dosisRows = [
                [$zatIds['Paracetamol'], 6570, 36500, 35, 300, 10, 60, 4000, 'Fornas & PIONAS BPOM', '2026.1', true],
                [$zatIds['Paracetamol'], 366, 6569, 8, 60, 40, 60, 2000, 'IDAI Formularium', '2026.1', true],
                [$zatIds['Amoxicillin'], 6570, 36500, 35, 300, 20, 50, 3000, 'PIONAS BPOM', '2026.1', true],
                [$zatIds['Ibuprofen'], 6570, 36500, 35, 300, 10, 40, 2400, 'PIONAS BPOM', '2026.1', true],
            ];
            foreach ($dosisRows as [$zId, $uMin, $uMax, $bMin, $bMax, $dMin, $dMax, $dAbs, $ref, $ver, $kft]) {
                $this->db->table('master_aturan_dosis')->insert([
                    'zat_aktif_id'           => $zId,
                    'usia_min_hari'          => $uMin,
                    'usia_max_hari'          => $uMax,
                    'bb_min_kg'              => $bMin,
                    'bb_max_kg'              => $bMax,
                    'dosis_min_mg_kg_hari'   => $dMin,
                    'dosis_max_mg_kg_hari'   => $dMax,
                    'dosis_max_absolut_hari' => $dAbs,
                    'sumber_referensi'       => $ref,
                    'versi'                  => $ver,
                    'verified_by_kft'        => $kft,
                    'updated_at'             => $nowTs,
                ]);
            }
        }

        // Interaksi: Ibuprofen + Amlodipine (MODERATE)
        $aId = min($zatIds['Ibuprofen'], $zatIds['Amlodipine']);
        $bId = max($zatIds['Ibuprofen'], $zatIds['Amlodipine']);
        if (! $this->db->table('master_interaksi_obat')->where(['zat_aktif_a_id' => $aId, 'zat_aktif_b_id' => $bId])->get()->getRowArray()) {
            $this->db->table('master_interaksi_obat')->insert([
                'zat_aktif_a_id'    => $aId,
                'zat_aktif_b_id'    => $bId,
                'tingkat_keparahan' => 'MODERATE',
                'ringkasan_klinis'  => 'NSAID (Ibuprofen) dapat menurunkan efek antihipertensi Amlodipine dan meningkatkan risiko gangguan ginjal.',
                'sumber_referensi'  => 'Lexicomp / PIONAS',
                'versi'             => '2026.1',
                'verified_by_kft'   => true,
                'updated_at'        => $nowTs,
            ]);
        }

        // 11. Batch Stok FEFO Awal (Depo 1)
        if ((int) $this->db->table('obat_stok_batch')->countAllResults() === 0) {
            $batches = [
                [$obatIds['KFA-PCT-500'], 1, 'PCT-2026-A', $now->modify('+60 days')->format('Y-m-d'), 100, 0],
                [$obatIds['KFA-PCT-500'], 1, 'PCT-2026-B', $now->modify('+240 days')->format('Y-m-d'), 250, 0],
                [$obatIds['KFA-AMX-500'], 1, 'AMX-2026-A', $now->modify('+90 days')->format('Y-m-d'), 120, 0],
                [$obatIds['KFA-IBU-400'], 1, 'IBU-2026-A', $now->modify('+180 days')->format('Y-m-d'), 80, 0],
                [$obatIds['KFA-AML-5'], 1, 'AML-2026-A', $now->modify('+210 days')->format('Y-m-d'), 150, 0],
                [$obatIds['KFA-MET-500'], 1, 'MET-2026-A', $now->modify('+200 days')->format('Y-m-d'), 150, 0],
                [$obatIds['KFA-BHP-SP3'], 1, 'SP3-2026-A', $now->modify('+365 days')->format('Y-m-d'), 200, 0],
                [$obatIds['KFA-BHP-KASA'], 1, 'KASA-2026-A', $now->modify('+365 days')->format('Y-m-d'), 100, 0],
            ];
            foreach ($batches as [$oId, $depo, $noBatch, $exp, $fisik, $terkunci]) {
                $this->db->table('obat_stok_batch')->insert([
                    'obat_id'        => $oId,
                    'depo_id'        => $depo,
                    'no_batch'       => $noBatch,
                    'tgl_kadaluarsa' => $exp,
                    'stok_fisik'     => $fisik,
                    'stok_terkunci'  => $terkunci,
                    'updated_at'     => $nowTs,
                ]);
            }
        }

        echo "\n[TITIK 2 S1 SEEDER SELESAI] 5 Role & Akun (Password123!): perawat_umum, dokter_umum, apoteker_01, admin_kft, admin_tarif\n";
    }
}
