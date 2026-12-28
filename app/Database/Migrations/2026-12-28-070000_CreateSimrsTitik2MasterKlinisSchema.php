<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSimrsTitik2MasterKlinisSchema extends Migration
{
    public function up()
    {
        $sql = <<<'SQL'
-- =====================================================================
-- TITIK 2 KELOMPOK A: MASTER REFERENSI KLINIS, CDSS (KFT) & TARIF (10 TABEL)
-- + USER KLINIS MAPPING (TAUTAN AKUN NAKES KE POLIKLINIK / DOKTER)
-- Ekstensi aditif murni: 17 tabel / 154 kolom Titik 1 tidak diubah.
-- =====================================================================

-- 1. MASTER_REFERENSI_TTV
CREATE TABLE master_referensi_ttv (
    ref_ttv_id BIGSERIAL PRIMARY KEY,
    parameter VARCHAR(20) NOT NULL,
    usia_min_hari INT NOT NULL,
    usia_max_hari INT NOT NULL,
    kritis_rendah NUMERIC(8,2) NULL,
    normal_min NUMERIC(8,2) NOT NULL,
    normal_max NUMERIC(8,2) NOT NULL,
    kritis_tinggi NUMERIC(8,2) NULL,
    satuan VARCHAR(20) NOT NULL,
    status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT chk_ttv_usia CHECK (usia_min_hari >= 0 AND usia_max_hari >= usia_min_hari)
);
CREATE INDEX idx_ref_ttv_param_usia ON master_referensi_ttv (parameter, usia_min_hari, usia_max_hari);

-- 2. MASTER_ICD10 (INA-CBG & iDRG Indonesia Modification)
CREATE TABLE master_icd10 (
    icd10_id BIGSERIAL PRIMARY KEY,
    kode_icd10 VARCHAR(20) NOT NULL,
    versi_kode VARCHAR(30) NOT NULL DEFAULT 'ICD10_2010',
    is_im BOOLEAN NOT NULL DEFAULT FALSE,
    nama_en VARCHAR(255) NOT NULL,
    nama_id VARCHAR(255) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    search_vector TSVECTOR NULL,
    CONSTRAINT uq_icd10_kode_versi UNIQUE (kode_icd10, versi_kode)
);

-- 3. MASTER_ICD9CM (Klasifikasi Klinis Tindakan)
CREATE TABLE master_icd9cm (
    icd9_id BIGSERIAL PRIMARY KEY,
    kode_icd9 VARCHAR(20) NOT NULL,
    versi_kode VARCHAR(30) NOT NULL DEFAULT 'ICD9_2010',
    is_im BOOLEAN NOT NULL DEFAULT FALSE,
    deskripsi VARCHAR(255) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    search_vector TSVECTOR NULL,
    CONSTRAINT uq_icd9_kode_versi UNIQUE (kode_icd9, versi_kode)
);

-- 4. MASTER_TARIF_LAYANAN (Sumber Kebenaran Tunggal Harga Tindakan, Jasa Konsul, BHP)
CREATE TABLE master_tarif_layanan (
    tarif_id BIGSERIAL PRIMARY KEY,
    kode_layanan VARCHAR(30) NOT NULL UNIQUE,
    nama_layanan VARCHAR(150) NOT NULL,
    kategori VARCHAR(30) NOT NULL,
    kode_icd9_ref VARCHAR(20) NULL,
    jenis_penjamin VARCHAR(20) NOT NULL,
    kelas_rawat VARCHAR(20) NOT NULL DEFAULT 'RAWAT_JALAN',
    tarif_jasa_rs NUMERIC(14,2) NOT NULL DEFAULT 0,
    tarif_jasa_medis NUMERIC(14,2) NOT NULL DEFAULT 0,
    tarif_total NUMERIC(14,2) NOT NULL DEFAULT 0,
    berlaku_mulai DATE NOT NULL,
    berlaku_sampai DATE NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
);

-- 5. MASTER_ZAT_AKTIF (Normalisasi CDSS: ATC, Alergi Silang, Hamil/Menyusui)
CREATE TABLE master_zat_aktif (
    zat_aktif_id BIGSERIAL PRIMARY KEY,
    nama_zat VARCHAR(150) NOT NULL UNIQUE,
    kode_atc VARCHAR(15) NULL,
    kelompok_alergi_silang VARCHAR(100) NULL,
    kategori_hamil VARCHAR(30) NULL,
    kategori_menyusui VARCHAR(30) NULL,
    verified_by_kft BOOLEAN NOT NULL DEFAULT FALSE,
    verified_by_user_id BIGINT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_zat_verified_user FOREIGN KEY (verified_by_user_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- 6. MASTER_OBAT (Opsi A: kategori_item = OBAT / BHP; tanpa MASTER_BHP terpisah)
CREATE TABLE master_obat (
    obat_id BIGSERIAL PRIMARY KEY,
    kode_kfa VARCHAR(50) NULL UNIQUE,
    nama_generik VARCHAR(150) NOT NULL,
    nama_dagang VARCHAR(150) NOT NULL,
    bentuk_sediaan VARCHAR(60) NOT NULL,
    kekuatan VARCHAR(60) NULL,
    satuan VARCHAR(30) NOT NULL,
    kategori_item VARCHAR(10) NOT NULL DEFAULT 'OBAT',
    is_fornas BOOLEAN NOT NULL DEFAULT TRUE,
    restriksi_fornas TEXT NULL,
    harga_jual NUMERIC(14,2) NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT chk_obat_kategori CHECK (kategori_item IN ('OBAT', 'BHP'))
);

-- 7. OBAT_ZAT_AKTIF (Komposisi Relasional Obat -> Zat Aktif)
CREATE TABLE obat_zat_aktif (
    obat_id BIGINT NOT NULL,
    zat_aktif_id BIGINT NOT NULL,
    kadar_per_satuan NUMERIC(12,4) NOT NULL,
    satuan_kadar VARCHAR(30) NOT NULL,
    CONSTRAINT pk_obat_zat_aktif PRIMARY KEY (obat_id, zat_aktif_id),
    CONSTRAINT fk_oza_obat FOREIGN KEY (obat_id) REFERENCES master_obat(obat_id) ON DELETE CASCADE,
    CONSTRAINT fk_oza_zat FOREIGN KEY (zat_aktif_id) REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT
);

-- 8. MASTER_ATURAN_DOSIS (Pediatri/Geriatri/Dewasa berdasar Usia & BB)
CREATE TABLE master_aturan_dosis (
    aturan_id BIGSERIAL PRIMARY KEY,
    zat_aktif_id BIGINT NOT NULL,
    usia_min_hari INT NOT NULL DEFAULT 0,
    usia_max_hari INT NOT NULL DEFAULT 36500,
    bb_min_kg NUMERIC(6,2) NOT NULL DEFAULT 0,
    bb_max_kg NUMERIC(6,2) NOT NULL DEFAULT 300,
    dosis_min_mg_kg_hari NUMERIC(10,4) NULL,
    dosis_max_mg_kg_hari NUMERIC(10,4) NULL,
    dosis_max_absolut_hari NUMERIC(12,4) NOT NULL,
    sumber_referensi VARCHAR(150) NULL,
    versi VARCHAR(30) NULL,
    verified_by_kft BOOLEAN NOT NULL DEFAULT FALSE,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_aturan_zat FOREIGN KEY (zat_aktif_id) REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT
);

-- 9. MASTER_INTERAKSI_OBAT (Pasangan Zat Aktif Terverifikasi KFT)
CREATE TABLE master_interaksi_obat (
    interaksi_id BIGSERIAL PRIMARY KEY,
    zat_aktif_a_id BIGINT NOT NULL,
    zat_aktif_b_id BIGINT NOT NULL,
    tingkat_keparahan VARCHAR(25) NOT NULL,
    ringkasan_klinis TEXT NOT NULL,
    sumber_referensi VARCHAR(150) NULL,
    versi VARCHAR(30) NULL,
    verified_by_kft BOOLEAN NOT NULL DEFAULT FALSE,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_interaksi_a FOREIGN KEY (zat_aktif_a_id) REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
    CONSTRAINT fk_interaksi_b FOREIGN KEY (zat_aktif_b_id) REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
    CONSTRAINT chk_interaksi_order CHECK (zat_aktif_a_id < zat_aktif_b_id),
    CONSTRAINT uq_interaksi_pair UNIQUE (zat_aktif_a_id, zat_aktif_b_id)
);

-- 10. OBAT_STOK_BATCH (Batch FEFO & Soft-Lock)
CREATE TABLE obat_stok_batch (
    batch_id BIGSERIAL PRIMARY KEY,
    obat_id BIGINT NOT NULL,
    depo_id BIGINT NOT NULL DEFAULT 1,
    no_batch VARCHAR(60) NOT NULL,
    tgl_kadaluarsa DATE NOT NULL,
    stok_fisik INT NOT NULL DEFAULT 0,
    stok_terkunci INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_batch_obat FOREIGN KEY (obat_id) REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
    CONSTRAINT chk_batch_stok CHECK (stok_fisik >= stok_terkunci AND stok_terkunci >= 0),
    CONSTRAINT uq_batch_obat_depo_no UNIQUE (obat_id, depo_id, no_batch)
);
CREATE INDEX idx_batch_fefo ON obat_stok_batch (obat_id, depo_id, tgl_kadaluarsa ASC, batch_id ASC);

-- 11. USER_KLINIS_MAPPING (Tautan Akun Nakes ke Poliklinik / Dokter / Depo untuk Anti-IDOR)
CREATE TABLE user_klinis_mapping (
    mapping_id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL UNIQUE,
    poliklinik_id BIGINT NULL,
    dokter_id BIGINT NULL,
    depo_id BIGINT NULL DEFAULT 1,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ukm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ukm_poli FOREIGN KEY (poliklinik_id) REFERENCES poliklinik(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ukm_dokter FOREIGN KEY (dokter_id) REFERENCES dokter(id) ON DELETE RESTRICT
);
SQL;

        if ($this->db->DBDriver === 'SQLite3') {
            $sqliteSql = str_replace(
                ['BIGSERIAL PRIMARY KEY', 'TSVECTOR'],
                ['INTEGER PRIMARY KEY AUTOINCREMENT', 'TEXT'],
                $sql
            );
            $sqliteSql = preg_replace('/^\s*--.*$/m', '', $sqliteSql) ?? $sqliteSql;

            $prefix = $this->db->DBPrefix;
            if ($prefix !== '') {
                $tablesRegex = 'users|poliklinik|dokter|master_referensi_ttv|master_icd10|master_icd9cm|master_tarif_layanan|master_zat_aktif|master_obat|obat_zat_aktif|master_aturan_dosis|master_interaksi_obat|obat_stok_batch|user_klinis_mapping';
                $sqliteSql   = preg_replace(
                    '/\b(CREATE TABLE|REFERENCES|ON)\s+(' . $tablesRegex . ')\b/',
                    '$1 ' . $prefix . '$2',
                    $sqliteSql
                ) ?? $sqliteSql;
            }

            foreach (explode(';', $sqliteSql) as $stmt) {
                $stmt = trim($stmt);
                if ($stmt !== '') {
                    $this->db->query($stmt);
                }
            }
            $this->db->resetDataCache();

            return;
        }

        $this->db->query($sql);

        // Indeks pencarian cepat PostgreSQL (GIN tsvector untuk ICD-10/9-CM + opsional pg_trgm)
        $this->db->query('CREATE INDEX IF NOT EXISTS idx_icd10_search_vec ON master_icd10 USING GIN (search_vector)');
        $this->db->query('CREATE INDEX IF NOT EXISTS idx_icd9_search_vec ON master_icd9cm USING GIN (search_vector)');
        $this->db->resetDataCache();
    }

    public function down()
    {
        $tables = [
            'user_klinis_mapping',
            'obat_stok_batch',
            'master_interaksi_obat',
            'master_aturan_dosis',
            'obat_zat_aktif',
            'master_obat',
            'master_zat_aktif',
            'master_tarif_layanan',
            'master_icd9cm',
            'master_icd10',
            'master_referensi_ttv',
        ];

        $prefix = $this->db->DBDriver === 'SQLite3' ? $this->db->DBPrefix : '';
        $suffix = $this->db->DBDriver === 'SQLite3' ? '' : ' CASCADE';
        foreach ($tables as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$prefix}{$table}{$suffix}");
        }
    }
}
