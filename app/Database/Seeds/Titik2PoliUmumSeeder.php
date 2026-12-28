<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class Titik2PoliUmumSeeder extends Seeder
{
    public function run()
    {
        $db = $this->db;
        $hash = password_hash('Password123!', PASSWORD_BCRYPT);

        // 1. Akun uji 5 role baru
        $accounts = [
            ['PERAWAT',     'perawat_01',   'Ns. Rina Kartika, S.Kep'],
            ['DOKTER',      'dokter_01',    'dr. Hendra Wijaya'],
            ['APOTEKER',    'apoteker_01',  'apt. Dewi Lestari, S.Farm'],
            ['ADMIN_KFT',   'kft_01',       'apt. Budi Hartono (KFT)'],
            ['ADMIN_TARIF', 'tarif_01',     'Siti Rahayu (Casemix)'],
        ];
        foreach ($accounts as [$kodeRole, $username, $nama]) {
            $role = $db->table('roles')->where('kode_role', $kodeRole)->get()->getRowArray();
            if ($role) {
                $db->query("
                    INSERT INTO users (role_id, username, password_hash, nama_lengkap, status_aktif)
                    VALUES (?, ?, ?, ?, TRUE)
                    ON CONFLICT (username) DO NOTHING
                ", [$role['id'], $username, $hash, $nama]);
            }
        }

        // 2. Mapping nakes ke poliklinik & dokter pertama yang aktif
        $poli   = $db->table('poliklinik')->where('status_aktif', true)->orderBy('id', 'ASC')->get()->getRowArray();
        $dokter = $db->table('dokter')->where('status_aktif', true)->orderBy('id', 'ASC')->get()->getRowArray();
        $uPrw   = $db->table('users')->where('username', 'perawat_01')->get()->getRowArray();
        $uDok   = $db->table('users')->where('username', 'dokter_01')->get()->getRowArray();
        $uApt   = $db->table('users')->where('username', 'apoteker_01')->get()->getRowArray();
        $uKft   = $db->table('users')->where('username', 'kft_01')->get()->getRowArray();

        if ($uPrw && $poli) {
            $db->query("INSERT INTO user_klinis_mapping (user_id, poliklinik_id) VALUES (?, ?) ON CONFLICT (user_id) DO NOTHING", [$uPrw['id'], $poli['id']]);
        }
        if ($uDok && $poli && $dokter) {
            $db->query("INSERT INTO user_klinis_mapping (user_id, dokter_id, poliklinik_id) VALUES (?, ?, ?) ON CONFLICT (user_id) DO NOTHING", [$uDok['id'], $dokter['id'], $poli['id']]);
        }
        if ($uApt) {
            $db->query("INSERT INTO user_klinis_mapping (user_id, depo_id) VALUES (?, 1) ON CONFLICT (user_id) DO NOTHING", [$uApt['id']]);
        }

        // 3. Master Referensi TTV Berbasis Usia (hari)
        $db->query("
            INSERT INTO master_referensi_ttv (parameter, usia_min_hari, usia_max_hari, kritis_rendah, normal_min, normal_max, kritis_tinggi) VALUES
                ('SPO2',    0,    45000, 90,   95,  100, NULL),
                ('SISTOL',  6570, 45000, 80,   90,  139, 180),
                ('DIASTOL', 6570, 45000, 50,   60,  89,  120),
                ('NADI',    6570, 45000, 45,   60,  100, 140),
                ('SUHU',    0,    45000, 35.0, 36.1,37.5,40.0),
                ('RR',      6570, 45000, 10,   12,  20,  30),
                ('SISTOL',  365,  6569,  70,   85,  115, 140),
                ('NADI',    365,  6569,  60,   75,  130, 170)
            ON CONFLICT DO NOTHING;
        ");

        // 4. Master ICD-10 (INA-CBG + IM) & ICD-9-CM
        $db->query("
            INSERT INTO master_icd10 (kode_icd10, versi_kode, is_im, nama_en, nama_id) VALUES
                ('J06.9', 'ICD10_2010', FALSE, 'Acute upper respiratory infection, unspecified', 'Infeksi saluran pernapasan akut (ISPA)'),
                ('I10',   'ICD10_2010', FALSE, 'Essential (primary) hypertension', 'Hipertensi esensial primer'),
                ('E11.9', 'ICD10_IM',   TRUE,  'Type 2 diabetes mellitus without complications (IM)', 'Diabetes melitus tipe 2 tanpa komplikasi (IM)')
            ON CONFLICT (kode_icd10, versi_kode) DO NOTHING;

            INSERT INTO master_icd9cm (kode_icd9, versi_kode, is_im, deskripsi) VALUES
                ('89.03', 'ICD9_2010', FALSE, 'Konsultasi dan evaluasi medis komprehensif'),
                ('93.94', 'ICD9_2010', FALSE, 'Terapi inhalasi / Nebulizer')
            ON CONFLICT (kode_icd9, versi_kode) DO NOTHING;
        ");

        // 5. Master Tarif Layanan (Jasa Konsul, Tindakan, BHP)
        $icdNeb = $db->table('master_icd9cm')->where('kode_icd9', '93.94')->get()->getRowArray();
        $db->query("
            INSERT INTO master_tarif_layanan (kode_layanan, nama_layanan, kategori, icd9_id, jenis_penjamin, tarif_jasa_rs, tarif_jasa_medis) VALUES
                ('KONSUL-UMUM-UMUM', 'Jasa Konsultasi Dokter Umum (Umum)', 'JASA_KONSUL', NULL, 'UMUM', 25000, 50000),
                ('KONSUL-UMUM-BPJS', 'Jasa Konsultasi Dokter Umum (BPJS)', 'JASA_KONSUL', NULL, 'BPJS', 20000, 40000),
                ('TIND-NEBU-UMUM',   'Tindakan Nebulizer Rawat Jalan',      'TINDAKAN',    ?,    'UMUM', 30000, 35000),
                ('BHP-SPUIT-3CC',    'Spuit Disposable 3 cc',               'BHP',         NULL, 'UMUM', 5000,  0)
            ON CONFLICT (kode_layanan) DO NOTHING;
        ", [$icdNeb['icd9_id'] ?? null]);

        // 6. Master Zat Aktif KFT, Obat, Komposisi, Dosis, Interaksi & Batch FEFO
        $kftId = $uKft['id'] ?? null;
        $db->query("
            INSERT INTO master_zat_aktif (nama_zat, kode_atc, kelompok_alergi_silang, kategori_hamil, kategori_menyusui, verified_by_kft) VALUES
                ('Amoxicillin',   'J01CA04', 'BETA_LAKTAM_PENISILIN', 'AMAN_B', 'AMAN', ?),
                ('Penicillin V',  'J01CE02', 'BETA_LAKTAM_PENISILIN', 'AMAN_B', 'AMAN', ?),
                ('Paracetamol',   'N02BE01', 'PARA_AMINOFENOL',       'AMAN_B', 'AMAN', ?),
                ('Ibuprofen',     'M01AE01', 'NSAID',                 'KONTRAINDIKASI_T3', 'HATI_HATI', ?),
                ('Warfarin',      'B01AA03', 'KUMARIN',               'KONTRAINDIKASI', 'HATI_HATI', ?),
                ('Vitamin Uji',   'A11XX01', NULL,                    NULL, NULL, NULL)
            ON CONFLICT (nama_zat) DO NOTHING;
        ", [$kftId, $kftId, $kftId, $kftId, $kftId]);

        $db->query("
            INSERT INTO master_obat (kategori_item, kode_kfa, nama_generik, nama_dagang, bentuk_sediaan, kekuatan, satuan, is_fornas, harga_jual) VALUES
                ('OBAT', '93000101', 'Amoxicillin 500 mg Kaplet',   'Amoxsan 500',   'Kaplet', '500 mg', 'Tablet', TRUE,  1500),
                ('OBAT', '93000102', 'Paracetamol 500 mg Tablet',   'Sanmol 500',    'Tablet', '500 mg', 'Tablet', TRUE,  800),
                ('OBAT', '93000103', 'Ibuprofen 400 mg Tablet',     'Proris 400',    'Tablet', '400 mg', 'Tablet', TRUE,  1200),
                ('OBAT', '93000104', 'Warfarin 2 mg Tablet',        'Simarc 2',      'Tablet', '2 mg',   'Tablet', TRUE,  2500),
                ('OBAT', '93000199', 'Suplemen Tanpa Aturan Dosis', 'VitTanpaMaster','Kapsul', '100 mg', 'Kapsul', FALSE, 3000),
                ('BHP',  NULL,       'Spuit Disposable 3 cc',       'OneMed 3cc',    'Alkes',  '3 cc',   'Pcs',    FALSE, 5000)
            ON CONFLICT DO NOTHING;
        ");

        $getObat = fn(string $gen) => $db->table('master_obat')->where('nama_generik', $gen)->get()->getRowArray()['obat_id'] ?? null;
        $getZat  = fn(string $nm)  => $db->table('master_zat_aktif')->where('nama_zat', $nm)->get()->getRowArray()['zat_aktif_id'] ?? null;

        $pairs = [
            ['Amoxicillin 500 mg Kaplet',   'Amoxicillin', 500],
            ['Paracetamol 500 mg Tablet',   'Paracetamol', 500],
            ['Ibuprofen 400 mg Tablet',     'Ibuprofen',   400],
            ['Warfarin 2 mg Tablet',        'Warfarin',    2],
            ['Suplemen Tanpa Aturan Dosis', 'Vitamin Uji', 100],
        ];
        foreach ($pairs as [$oName, $zName, $kadar]) {
            $oid = $getObat($oName);
            $zid = $getZat($zName);
            if ($oid && $zid) {
                $db->query("INSERT INTO obat_zat_aktif (obat_id, zat_aktif_id, kadar_per_satuan) VALUES (?, ?, ?) ON CONFLICT DO NOTHING", [$oid, $zid, $kadar]);
            }
        }

        // Aturan dosis (sengaja tidak diisi untuk Vitamin Uji agar uji TC-T2-02B memunculkan "TIDAK DIPERIKSA")
        $zPara = $getZat('Paracetamol');
        $zAmox = $getZat('Amoxicillin');
        $zIbu  = $getZat('Ibuprofen');
        $zWarf = $getZat('Warfarin');

        if ($zPara) {
            $db->query("INSERT INTO master_aturan_dosis (zat_aktif_id, usia_min_hari, usia_max_hari, dosis_max_mg_kg_hari, dosis_max_absolut_hari, sumber_referensi, verified_by_kft) VALUES (?, 0, 45000, 60, 4000, 'PIO Nas Kemenkes', ?) ON CONFLICT DO NOTHING", [$zPara, $kftId]);
        }
        if ($zAmox) {
            $db->query("INSERT INTO master_aturan_dosis (zat_aktif_id, usia_min_hari, usia_max_hari, dosis_max_mg_kg_hari, dosis_max_absolut_hari, sumber_referensi, verified_by_kft) VALUES (?, 0, 45000, 90, 3000, 'PIO Nas Kemenkes', ?) ON CONFLICT DO NOTHING", [$zAmox, $kftId]);
        }
        if ($zIbu && $zWarf) {
            $a = min($zIbu, $zWarf);
            $b = max($zIbu, $zWarf);
            $db->query("
                INSERT INTO master_interaksi_obat (zat_aktif_a_id, zat_aktif_b_id, tingkat_keparahan, ringkasan_klinis, sumber_referensi, verified_by_kft)
                VALUES (?, ?, 'MAJOR', 'NSAID meningkatkan risiko perdarahan saluran cerna berat bersama Warfarin.', 'BNF / Stockley', ?)
                ON CONFLICT (zat_aktif_a_id, zat_aktif_b_id) DO NOTHING
            ", [$a, $b, $kftId]);
        }

        // Batch FEFO awal untuk Paracetamol & Amoxicillin
        $oPara = $getObat('Paracetamol 500 mg Tablet');
        $oAmox = $getObat('Amoxicillin 500 mg Kaplet');
        if ($oPara) {
            $db->query("
                INSERT INTO obat_stok_batch (obat_id, depo_id, no_batch, tgl_kadaluarsa, stok_fisik, stok_terkunci) VALUES
                    (?, 1, 'PCM-BATCH-A', CURRENT_DATE + INTERVAL '45 days',  50, 0),
                    (?, 1, 'PCM-BATCH-B', CURRENT_DATE + INTERVAL '180 days', 100, 0)
                ON CONFLICT (obat_id, depo_id, no_batch) DO NOTHING
            ", [$oPara, $oPara]);
        }
        if ($oAmox) {
            $db->query("
                INSERT INTO obat_stok_batch (obat_id, depo_id, no_batch, tgl_kadaluarsa, stok_fisik, stok_terkunci) VALUES
                    (?, 1, 'AMX-BATCH-A', CURRENT_DATE + INTERVAL '90 days', 60, 0)
                ON CONFLICT (obat_id, depo_id, no_batch) DO NOTHING
            ", [$oAmox]);
        }
    }
}
