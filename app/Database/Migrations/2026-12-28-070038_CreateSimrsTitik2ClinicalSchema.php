<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSimrsTitik2ClinicalSchema extends Migration
{
    public function up()
    {
        $db = $this->db;

        // 1. Ekstensi pencarian cepat trigram (< 100 ms)
        $db->query('CREATE EXTENSION IF NOT EXISTS pg_trgm;');

        // 2. Insert 5 Role baru Titik 2 (Idempoten, 0 ALTER pada tabel roles)
        $db->query("
            INSERT INTO roles (kode_role, nama_role, deskripsi) VALUES
                ('PERAWAT', 'Perawat Poliklinik', 'Asesmen awal TTV, skrining alergi, eskalasi IGD'),
                ('DOKTER', 'Dokter Poliklinik', 'Pemeriksaan SOAP, ICD-10/9, BHP, E-Prescribing'),
                ('APOTEKER', 'Apoteker Farmasi', 'Telaah resep, alokasi FEFO, penyerahan & retur'),
                ('ADMIN_KFT', 'Admin Komite Farmasi & Terapi', 'Pemilik data master zat aktif, ATC, dosis & interaksi'),
                ('ADMIN_TARIF', 'Admin Tarif & Casemix', 'Pengelola tarif layanan & master ICD INA-CBG/iDRG')
            ON CONFLICT (kode_role) DO NOTHING;
        ");

        // 3. Mapping User Nakes ke Dokter / Poliklinik / Depo (menjaga tabel users tetap 7 kolom)
        $db->query("
            CREATE TABLE user_klinis_mapping (
                mapping_id BIGSERIAL PRIMARY KEY,
                user_id BIGINT NOT NULL UNIQUE REFERENCES users(id) ON DELETE RESTRICT,
                dokter_id BIGINT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                poliklinik_id BIGINT NULL REFERENCES poliklinik(id) ON DELETE RESTRICT,
                depo_id BIGINT NULL DEFAULT 1,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
        ");

        // =========================================================================
        // KELOMPOK A: MASTER REFERENSI KLINIS, KFT CDSS & TARIF (10 TABEL)
        // =========================================================================
        $db->query("
            CREATE TABLE master_referensi_ttv (
                ref_ttv_id BIGSERIAL PRIMARY KEY,
                parameter VARCHAR(20) NOT NULL CHECK (parameter IN ('SISTOL','DIASTOL','NADI','SUHU','RR','SPO2')),
                usia_min_hari INT NOT NULL CHECK (usia_min_hari >= 0),
                usia_max_hari INT NOT NULL CHECK (usia_max_hari >= usia_min_hari),
                kritis_rendah NUMERIC(8,2) NULL,
                normal_min NUMERIC(8,2) NOT NULL,
                normal_max NUMERIC(8,2) NOT NULL,
                kritis_tinggi NUMERIC(8,2) NULL,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE
            );
            CREATE INDEX idx_ref_ttv_usia ON master_referensi_ttv (parameter, usia_min_hari, usia_max_hari);

            CREATE TABLE master_icd10 (
                icd10_id BIGSERIAL PRIMARY KEY,
                kode_icd10 VARCHAR(20) NOT NULL,
                versi_kode VARCHAR(30) NOT NULL DEFAULT 'ICD10_2010',
                is_im BOOLEAN NOT NULL DEFAULT FALSE,
                nama_en TEXT NOT NULL,
                nama_id TEXT NOT NULL,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
                search_vector TSVECTOR GENERATED ALWAYS AS (
                    to_tsvector('simple', coalesce(kode_icd10,'') || ' ' || coalesce(nama_id,'') || ' ' || coalesce(nama_en,''))
                ) STORED,
                UNIQUE (kode_icd10, versi_kode)
            );
            CREATE INDEX idx_icd10_fts ON master_icd10 USING GIN (search_vector);
            CREATE INDEX idx_icd10_trgm_kode ON master_icd10 USING GIN (kode_icd10 gin_trgm_ops);
            CREATE INDEX idx_icd10_trgm_nama ON master_icd10 USING GIN (nama_id gin_trgm_ops);

            CREATE TABLE master_icd9cm (
                icd9_id BIGSERIAL PRIMARY KEY,
                kode_icd9 VARCHAR(20) NOT NULL,
                versi_kode VARCHAR(30) NOT NULL DEFAULT 'ICD9_2010',
                is_im BOOLEAN NOT NULL DEFAULT FALSE,
                deskripsi TEXT NOT NULL,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
                search_vector TSVECTOR GENERATED ALWAYS AS (
                    to_tsvector('simple', coalesce(kode_icd9,'') || ' ' || coalesce(deskripsi,''))
                ) STORED,
                UNIQUE (kode_icd9, versi_kode)
            );
            CREATE INDEX idx_icd9_fts ON master_icd9cm USING GIN (search_vector);
            CREATE INDEX idx_icd9_trgm ON master_icd9cm USING GIN (deskripsi gin_trgm_ops);

            CREATE TABLE master_tarif_layanan (
                tarif_id BIGSERIAL PRIMARY KEY,
                kode_layanan VARCHAR(40) NOT NULL UNIQUE,
                nama_layanan VARCHAR(200) NOT NULL,
                kategori VARCHAR(20) NOT NULL CHECK (kategori IN ('JASA_KONSUL','TINDAKAN','BHP','PENUNJANG')),
                icd9_id BIGINT NULL REFERENCES master_icd9cm(icd9_id) ON DELETE RESTRICT,
                jenis_penjamin VARCHAR(20) NOT NULL CHECK (jenis_penjamin IN ('BPJS','UMUM','ASURANSI')),
                kelas_rawat VARCHAR(20) NOT NULL DEFAULT 'RAWAT_JALAN',
                tarif_jasa_rs NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (tarif_jasa_rs >= 0),
                tarif_jasa_medis NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (tarif_jasa_medis >= 0),
                tarif_total NUMERIC(14,2) GENERATED ALWAYS AS (tarif_jasa_rs + tarif_jasa_medis) STORED,
                berlaku_mulai DATE NOT NULL DEFAULT CURRENT_DATE,
                berlaku_sampai DATE NULL,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE
            );
            CREATE INDEX idx_tarif_trgm ON master_tarif_layanan USING GIN (nama_layanan gin_trgm_ops);

            CREATE TABLE master_zat_aktif (
                zat_aktif_id BIGSERIAL PRIMARY KEY,
                nama_zat VARCHAR(150) NOT NULL UNIQUE,
                kode_atc VARCHAR(10) NOT NULL,
                kelompok_alergi_silang VARCHAR(60) NULL,
                kategori_hamil VARCHAR(30) NULL,
                kategori_menyusui VARCHAR(30) NULL,
                verified_by_kft BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX idx_zat_atc ON master_zat_aktif (kode_atc);
            CREATE INDEX idx_zat_silang ON master_zat_aktif (kelompok_alergi_silang);

            CREATE TABLE master_obat (
                obat_id BIGSERIAL PRIMARY KEY,
                kategori_item VARCHAR(10) NOT NULL DEFAULT 'OBAT' CHECK (kategori_item IN ('OBAT','BHP')),
                kode_kfa VARCHAR(30) NULL,
                nama_generik VARCHAR(200) NOT NULL,
                nama_dagang VARCHAR(200) NULL,
                bentuk_sediaan VARCHAR(60) NOT NULL,
                kekuatan VARCHAR(60) NULL,
                satuan VARCHAR(30) NOT NULL,
                is_fornas BOOLEAN NOT NULL DEFAULT FALSE,
                restriksi_fornas TEXT NULL,
                harga_jual NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (harga_jual >= 0),
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE
            );
            CREATE INDEX idx_obat_trgm_gen ON master_obat USING GIN (nama_generik gin_trgm_ops);
            CREATE INDEX idx_obat_trgm_dag ON master_obat USING GIN (nama_dagang gin_trgm_ops);

            CREATE TABLE obat_zat_aktif (
                obat_id BIGINT NOT NULL REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
                zat_aktif_id BIGINT NOT NULL REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
                kadar_per_satuan NUMERIC(12,3) NOT NULL CHECK (kadar_per_satuan > 0),
                satuan_kadar VARCHAR(20) NOT NULL DEFAULT 'mg',
                PRIMARY KEY (obat_id, zat_aktif_id)
            );

            CREATE TABLE master_aturan_dosis (
                aturan_id BIGSERIAL PRIMARY KEY,
                zat_aktif_id BIGINT NOT NULL REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
                usia_min_hari INT NOT NULL DEFAULT 0,
                usia_max_hari INT NOT NULL DEFAULT 45000,
                bb_min_kg NUMERIC(6,2) NOT NULL DEFAULT 0,
                bb_max_kg NUMERIC(6,2) NOT NULL DEFAULT 300,
                dosis_min_mg_kg_hari NUMERIC(10,3) NULL,
                dosis_max_mg_kg_hari NUMERIC(10,3) NULL,
                dosis_max_absolut_hari NUMERIC(10,2) NOT NULL CHECK (dosis_max_absolut_hari > 0),
                sumber_referensi VARCHAR(200) NOT NULL,
                versi VARCHAR(30) NOT NULL DEFAULT 'v1.0',
                verified_by_kft BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE master_interaksi_obat (
                interaksi_id BIGSERIAL PRIMARY KEY,
                zat_aktif_a_id BIGINT NOT NULL REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
                zat_aktif_b_id BIGINT NOT NULL REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
                tingkat_keparahan VARCHAR(20) NOT NULL CHECK (tingkat_keparahan IN ('MINOR','MODERATE','MAJOR','CONTRAINDICATED')),
                ringkasan_klinis TEXT NOT NULL,
                sumber_referensi VARCHAR(200) NOT NULL,
                versi VARCHAR(30) NOT NULL DEFAULT 'v1.0',
                verified_by_kft BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CHECK (zat_aktif_a_id < zat_aktif_b_id),
                UNIQUE (zat_aktif_a_id, zat_aktif_b_id)
            );

            CREATE TABLE obat_stok_batch (
                batch_id BIGSERIAL PRIMARY KEY,
                obat_id BIGINT NOT NULL REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
                depo_id BIGINT NOT NULL DEFAULT 1,
                no_batch VARCHAR(60) NOT NULL,
                tgl_kadaluarsa DATE NOT NULL,
                stok_fisik NUMERIC(12,2) NOT NULL DEFAULT 0,
                stok_terkunci NUMERIC(12,2) NOT NULL DEFAULT 0,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (obat_id, depo_id, no_batch),
                CHECK (stok_fisik >= stok_terkunci AND stok_terkunci >= 0)
            );
            CREATE INDEX idx_batch_fefo ON obat_stok_batch (obat_id, depo_id, tgl_kadaluarsa ASC, batch_id ASC);
        ");

        // =========================================================================
        // KELOMPOK B: EPISODE POLI, ALERGI & RME IMMUTABLE (9 TABEL)
        // =========================================================================
        $db->query("
            CREATE TABLE episode_poli (
                episode_id BIGSERIAL PRIMARY KEY,
                registrasi_id BIGINT NOT NULL REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                poliklinik_id BIGINT NOT NULL REFERENCES poliklinik(id) ON DELETE RESTRICT,
                dokter_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                jenis_episode VARCHAR(25) NOT NULL DEFAULT 'UTAMA' CHECK (jenis_episode IN ('UTAMA','KONSUL_INTERNAL')),
                status_episode VARCHAR(30) NOT NULL DEFAULT 'MENUNGGU_PERAWAT' CHECK (status_episode IN (
                    'MENUNGGU_PERAWAT','TIDAK_HADIR','ASESMEN_PERAWAT','ESKALASI_IGD',
                    'SIAP_DOKTER','PERIKSA_DOKTER','ESKALASI_IGD_RANAP','TUNGGU_PENUNJANG','SELESAI_PERIKSA'
                )),
                jumlah_panggil SMALLINT NOT NULL DEFAULT 0,
                waktu_panggil_awal TIMESTAMPTZ NULL,
                alasan_eskalasi_igd TEXT NULL,
                waktu_eskalasi_igd TIMESTAMPTZ NULL,
                waktu_selesai_poli TIMESTAMPTZ NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE UNIQUE INDEX uq_episode_utama_per_reg ON episode_poli (registrasi_id) WHERE jenis_episode = 'UTAMA';
            CREATE INDEX idx_episode_poli_status ON episode_poli (poliklinik_id, dokter_id, status_episode);

            CREATE TABLE klinis_status_history (
                history_id BIGSERIAL PRIMARY KEY,
                domain VARCHAR(20) NOT NULL CHECK (domain IN ('EPISODE','RESEP','DISPENSING','BILLING')),
                ref_id BIGINT NOT NULL,
                from_state VARCHAR(40) NULL,
                to_state VARCHAR(40) NOT NULL,
                actor_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                actor_role VARCHAR(30) NOT NULL,
                reason TEXT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX idx_klinis_hist_ref ON klinis_status_history (domain, ref_id, created_at);

            CREATE TABLE pasien_alergi (
                alergi_id BIGSERIAL PRIMARY KEY,
                pasien_id BIGINT NOT NULL REFERENCES pasien(id) ON DELETE RESTRICT,
                kategori VARCHAR(20) NOT NULL CHECK (kategori IN ('OBAT','MAKANAN','LAINNYA')),
                zat_aktif_id BIGINT NULL REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
                kelompok_alergi_silang VARCHAR(60) NULL,
                deskripsi_alergen VARCHAR(200) NOT NULL,
                tingkat_reaksi VARCHAR(100) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'AKTIF' CHECK (status IN ('AKTIF','TIDAK_AKTIF')),
                dicatat_oleh BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX idx_pasien_alergi_aktif ON pasien_alergi (pasien_id, status);

            CREATE TABLE asesmen_perawat (
                asesmen_id BIGSERIAL PRIMARY KEY,
                episode_id BIGINT NOT NULL UNIQUE REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                perawat_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                sistol SMALLINT NOT NULL,
                diastol SMALLINT NOT NULL,
                nadi SMALLINT NOT NULL,
                suhu NUMERIC(4,1) NOT NULL,
                rr SMALLINT NOT NULL,
                spo2 SMALLINT NOT NULL,
                bb_kg NUMERIC(5,2) NOT NULL,
                tb_cm NUMERIC(5,2) NOT NULL,
                imt NUMERIC(5,2) NOT NULL,
                keluhan_utama TEXT NOT NULL,
                skala_nyeri SMALLINT NOT NULL DEFAULT 0 CHECK (skala_nyeri BETWEEN 0 AND 10),
                risiko_jatuh VARCHAR(20) NOT NULL DEFAULT 'RENDAH' CHECK (risiko_jatuh IN ('RENDAH','SEDANG','TINGGI')),
                status_konfirmasi_alergi VARCHAR(30) NOT NULL CHECK (status_konfirmasi_alergi IN ('ADA_ALERGI','TIDAK_ADA_ALERGI','TIDAK_DIKETAHUI_PASIEN')),
                status_hamil VARCHAR(20) NOT NULL DEFAULT 'TIDAK' CHECK (status_hamil IN ('YA','TIDAK','TIDAK_DIKETAHUI')),
                status_menyusui VARCHAR(20) NOT NULL DEFAULT 'TIDAK' CHECK (status_menyusui IN ('YA','TIDAK','TIDAK_DIKETAHUI')),
                evaluasi_ttv_jsonb JSONB NULL,
                is_locked BOOLEAN NOT NULL DEFAULT FALSE,
                locked_at TIMESTAMPTZ NULL,
                integrity_hash CHAR(64) NULL,
                tte_provider VARCHAR(40) NULL,
                tte_certificate_sn VARCHAR(100) NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE pemeriksaan_dokter (
                pemeriksaan_id BIGSERIAL PRIMARY KEY,
                episode_id BIGINT NOT NULL UNIQUE REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                dokter_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                subjektif TEXT NOT NULL DEFAULT '',
                objektif TEXT NOT NULL DEFAULT '',
                asesmen TEXT NOT NULL DEFAULT '',
                plan TEXT NOT NULL DEFAULT '',
                status_sign VARCHAR(25) NOT NULL DEFAULT 'DRAFT' CHECK (status_sign IN ('DRAFT','MENUNGGU_SIGN_SOAP','SIGNED')),
                sla_sign_deadline TIMESTAMPTZ NULL,
                is_locked BOOLEAN NOT NULL DEFAULT FALSE,
                locked_at TIMESTAMPTZ NULL,
                integrity_hash CHAR(64) NULL,
                tte_provider VARCHAR(40) NULL,
                tte_certificate_sn VARCHAR(100) NULL,
                tte_signature_payload TEXT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE kunjungan_diagnosa (
                diag_id BIGSERIAL PRIMARY KEY,
                pemeriksaan_id BIGINT NOT NULL REFERENCES pemeriksaan_dokter(pemeriksaan_id) ON DELETE RESTRICT,
                icd10_id BIGINT NOT NULL REFERENCES master_icd10(icd10_id) ON DELETE RESTRICT,
                jenis VARCHAR(15) NOT NULL CHECK (jenis IN ('PRIMER','SEKUNDER')),
                catatan TEXT NULL
            );
            CREATE UNIQUE INDEX uq_diagnosa_primer ON kunjungan_diagnosa (pemeriksaan_id) WHERE jenis = 'PRIMER';

            CREATE TABLE kunjungan_tindakan (
                tindakan_id BIGSERIAL PRIMARY KEY,
                pemeriksaan_id BIGINT NOT NULL REFERENCES pemeriksaan_dokter(pemeriksaan_id) ON DELETE RESTRICT,
                tarif_id BIGINT NOT NULL REFERENCES master_tarif_layanan(tarif_id) ON DELETE RESTRICT,
                icd9_id BIGINT NULL REFERENCES master_icd9cm(icd9_id) ON DELETE RESTRICT,
                qty NUMERIC(8,2) NOT NULL DEFAULT 1 CHECK (qty > 0),
                tarif_snapshot NUMERIC(14,2) NOT NULL CHECK (tarif_snapshot >= 0),
                pelaksana_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE kunjungan_bhp (
                bhp_id BIGSERIAL PRIMARY KEY,
                pemeriksaan_id BIGINT NOT NULL REFERENCES pemeriksaan_dokter(pemeriksaan_id) ON DELETE RESTRICT,
                tarif_id BIGINT NOT NULL REFERENCES master_tarif_layanan(tarif_id) ON DELETE RESTRICT,
                obat_bhp_id BIGINT NULL REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
                qty NUMERIC(8,2) NOT NULL DEFAULT 1 CHECK (qty > 0),
                harga_snapshot NUMERIC(14,2) NOT NULL CHECK (harga_snapshot >= 0),
                pelaksana_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE rme_addendum (
                addendum_id BIGSERIAL PRIMARY KEY,
                entity_type VARCHAR(30) NOT NULL CHECK (entity_type IN ('ASESMEN_PERAWAT','PEMERIKSAAN_DOKTER')),
                entity_id BIGINT NOT NULL,
                user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                user_role VARCHAR(30) NOT NULL,
                alasan_perubahan TEXT NOT NULL,
                isi_addendum TEXT NOT NULL,
                integrity_hash CHAR(64) NOT NULL,
                tte_certificate_sn VARCHAR(100) NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
        ");

        // =========================================================================
        // KELOMPOK C: RESEP BERVERSI, CDSS, DISPENSING & KARTU STOK (7 TABEL)
        // =========================================================================
        $db->query("
            CREATE TABLE resep_order (
                resep_id BIGSERIAL PRIMARY KEY,
                no_resep VARCHAR(40) NOT NULL UNIQUE,
                episode_id BIGINT NOT NULL REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                dokter_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                versi_ke SMALLINT NOT NULL DEFAULT 1 CHECK (versi_ke >= 1),
                parent_resep_id BIGINT NULL REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
                status_order VARCHAR(25) NOT NULL DEFAULT 'DRAFT' CHECK (status_order IN (
                    'DRAFT','DIKIRIM','KLARIFIKASI','DIREVISI','BATAL'
                )),
                tipe_antrean_bpjs VARCHAR(20) NOT NULL DEFAULT 'NON_RACIKAN' CHECK (tipe_antrean_bpjs IN ('NON_RACIKAN','RACIKAN')),
                no_antrean_farmasi VARCHAR(20) NULL,
                is_locked BOOLEAN NOT NULL DEFAULT FALSE,
                signed_at TIMESTAMPTZ NULL,
                integrity_hash CHAR(64) NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE resep_order_item (
                item_id BIGSERIAL PRIMARY KEY,
                resep_id BIGINT NOT NULL REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
                jenis_item VARCHAR(15) NOT NULL DEFAULT 'NON_RACIKAN' CHECK (jenis_item IN ('NON_RACIKAN','RACIKAN')),
                group_racikan VARCHAR(20) NULL,
                obat_id BIGINT NOT NULL REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
                dosis_per_pakai_mg NUMERIC(10,3) NOT NULL CHECK (dosis_per_pakai_mg > 0),
                frekuensi_per_hari NUMERIC(5,2) NOT NULL CHECK (frekuensi_per_hari > 0),
                signa_terstruktur VARCHAR(150) NOT NULL,
                durasi_hari SMALLINT NOT NULL DEFAULT 3 CHECK (durasi_hari > 0),
                qty_diminta NUMERIC(10,2) NOT NULL CHECK (qty_diminta > 0),
                is_fornas_override BOOLEAN NOT NULL DEFAULT FALSE,
                alasan_fornas_override TEXT NULL
            );

            CREATE TABLE cdss_override_log (
                override_id BIGSERIAL PRIMARY KEY,
                resep_id BIGINT NOT NULL REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
                item_id BIGINT NULL REFERENCES resep_order_item(item_id) ON DELETE RESTRICT,
                jenis_peringatan VARCHAR(30) NOT NULL CHECK (jenis_peringatan IN (
                    'ALERGI','ALERGI_SILANG','DUPLIKASI_ATC','INTERAKSI','DOSIS','HAMIL_MENYUSUI','TIDAK_DIPERIKSA'
                )),
                tingkat VARCHAR(15) NOT NULL CHECK (tingkat IN ('INFO','WARNING','HARD_STOP')),
                detail_jsonb JSONB NOT NULL,
                dokter_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                alasan_override TEXT NOT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE resep_klarifikasi (
                klarifikasi_id BIGSERIAL PRIMARY KEY,
                resep_id BIGINT NOT NULL REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
                pengirim_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                pengirim_role VARCHAR(20) NOT NULL CHECK (pengirim_role IN ('APOTEKER','DOKTER')),
                kategori VARCHAR(25) NOT NULL CHECK (kategori IN ('DOSIS','ALERGI','INTERAKSI','STOK_KOSONG','FORNAS','LAINNYA')),
                pesan TEXT NOT NULL,
                status_tindak_lanjut VARCHAR(25) NOT NULL DEFAULT 'OPEN' CHECK (status_tindak_lanjut IN ('OPEN','RESOLVED_REVISI','RESOLVED_BATAL')),
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE farmasi_dispensing (
                dispensing_id BIGSERIAL PRIMARY KEY,
                resep_id BIGINT NOT NULL UNIQUE REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
                depo_id BIGINT NOT NULL DEFAULT 1,
                apoteker_id BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                status_dispensing VARCHAR(30) NOT NULL DEFAULT 'DITELAAH' CHECK (status_dispensing IN (
                    'DITELAAH','KLARIFIKASI','DISIAPKAN','SIAP_SERAH',
                    'DISERAHKAN','DISERAHKAN_SEBAGIAN','BELI_LUAR','RETUR','KEDALUWARSA','BATAL'
                )),
                telaah_jsonb JSONB NULL,
                waktu_mulai_telaah TIMESTAMPTZ NULL,
                lock_expires_at TIMESTAMPTZ NULL,
                obat_siap_at TIMESTAMPTZ NULL,
                diserahkan_at TIMESTAMPTZ NULL,
                catatan_kie TEXT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE farmasi_dispensing_detail (
                disp_detail_id BIGSERIAL PRIMARY KEY,
                dispensing_id BIGINT NOT NULL REFERENCES farmasi_dispensing(dispensing_id) ON DELETE RESTRICT,
                resep_item_id BIGINT NOT NULL REFERENCES resep_order_item(item_id) ON DELETE RESTRICT,
                batch_id BIGINT NULL REFERENCES obat_stok_batch(batch_id) ON DELETE RESTRICT,
                qty_terkunci NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (qty_terkunci >= 0),
                qty_diserahkan NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (qty_diserahkan >= 0),
                qty_beli_luar NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (qty_beli_luar >= 0),
                qty_retur NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (qty_retur >= 0),
                harga_snapshot NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (harga_snapshot >= 0)
            );

            CREATE TABLE mutasi_stok (
                mutasi_id BIGSERIAL PRIMARY KEY,
                batch_id BIGINT NOT NULL REFERENCES obat_stok_batch(batch_id) ON DELETE RESTRICT,
                obat_id BIGINT NOT NULL REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
                depo_id BIGINT NOT NULL DEFAULT 1,
                jenis_mutasi VARCHAR(25) NOT NULL CHECK (jenis_mutasi IN (
                    'RESERVE','RELEASE_EXPIRED','RELEASE_CANCEL','DISPENSE_OUT','RETUR_IN','ADJUSTMENT'
                )),
                qty_delta NUMERIC(12,2) NOT NULL,
                stok_fisik_sesudah NUMERIC(12,2) NOT NULL,
                stok_terkunci_sesudah NUMERIC(12,2) NOT NULL,
                ref_type VARCHAR(30) NOT NULL,
                ref_id BIGINT NOT NULL,
                actor_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX idx_mutasi_stok_batch ON mutasi_stok (batch_id, created_at);
        ");

        // =========================================================================
        // KELOMPOK D: BILLING STAGING & BRIDGING OUTBOX TERENKRIPSI (2 TABEL)
        // =========================================================================
        $db->query("
            CREATE TABLE billing_charges_draft (
                charge_id BIGSERIAL PRIMARY KEY,
                registrasi_id BIGINT NOT NULL REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                episode_id BIGINT NOT NULL REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                sumber_modul VARCHAR(20) NOT NULL CHECK (sumber_modul IN ('JASA_KONSUL','TINDAKAN_POLI','BHP_POLI','OBAT_FARMASI')),
                ref_id BIGINT NOT NULL,
                tarif_id BIGINT NULL REFERENCES master_tarif_layanan(tarif_id) ON DELETE RESTRICT,
                jenis_penjamin VARCHAR(20) NOT NULL DEFAULT 'UMUM',
                deskripsi VARCHAR(255) NOT NULL,
                qty NUMERIC(10,2) NOT NULL,
                harga_satuan NUMERIC(14,2) NOT NULL,
                subtotal NUMERIC(14,2) GENERATED ALWAYS AS (qty * harga_satuan) STORED,
                status VARCHAR(25) NOT NULL DEFAULT 'DRAFT' CHECK (status IN ('DRAFT','READY_FOR_CASHIER','POSTED','VOID')),
                void_of_charge_id BIGINT NULL REFERENCES billing_charges_draft(charge_id) ON DELETE RESTRICT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX idx_billing_reg ON billing_charges_draft (registrasi_id, status);

            CREATE TABLE bridging_outbox (
                outbox_id BIGSERIAL PRIMARY KEY,
                registrasi_id BIGINT NOT NULL REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                kode_booking VARCHAR(40) NOT NULL,
                sequence_no INT NOT NULL,
                target_sistem VARCHAR(20) NOT NULL CHECK (target_sistem IN ('BPJS_ANTROL','BPJS_VCLAIM','SATUSEHAT')),
                endpoint_action VARCHAR(50) NOT NULL,
                payload_encrypted BYTEA NOT NULL,
                payload_nonce BYTEA NOT NULL,
                payload_tag BYTEA NOT NULL,
                payload_masked_preview JSONB NOT NULL,
                idempotency_key VARCHAR(120) NOT NULL UNIQUE,
                status VARCHAR(25) NOT NULL DEFAULT 'PENDING' CHECK (status IN (
                    'PENDING','BLOCKED_DEPENDENCY','SENT','FAILED','DEAD_LETTER'
                )),
                retry_count SMALLINT NOT NULL DEFAULT 0,
                next_retry_at TIMESTAMPTZ NULL,
                last_http_code INT NULL,
                last_error_masked TEXT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (kode_booking, target_sistem, sequence_no)
            );
            CREATE INDEX idx_outbox_fifo ON bridging_outbox (status, kode_booking, sequence_no);
        ");

        // =========================================================================
        // TRIGGER IMMUTABILITY INDUK+ANAK RME, APPEND-ONLY & WHITELIST RESEP
        // =========================================================================
        $db->query("
            -- A. Trigger Append-Only (tolak UPDATE & DELETE mutlak)
            CREATE OR REPLACE FUNCTION fn_deny_update_delete() RETURNS TRIGGER AS \$\$
            BEGIN
                RAISE EXCEPTION 'Operasi % pada tabel append-only % dilarang (PMK 24/2022)', TG_OP, TG_TABLE_NAME
                    USING ERRCODE = '55000';
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_append_klinis_history BEFORE UPDATE OR DELETE ON klinis_status_history FOR EACH ROW EXECUTE FUNCTION fn_deny_update_delete();
            CREATE TRIGGER trg_append_rme_addendum BEFORE UPDATE OR DELETE ON rme_addendum FOR EACH ROW EXECUTE FUNCTION fn_deny_update_delete();
            CREATE TRIGGER trg_append_cdss_override BEFORE UPDATE OR DELETE ON cdss_override_log FOR EACH ROW EXECUTE FUNCTION fn_deny_update_delete();
            CREATE TRIGGER trg_append_mutasi_stok BEFORE UPDATE OR DELETE ON mutasi_stok FOR EACH ROW EXECUTE FUNCTION fn_deny_update_delete();

            -- B. Trigger Lock Induk (asesmen_perawat & pemeriksaan_dokter)
            CREATE OR REPLACE FUNCTION fn_guard_locked_parent_rme() RETURNS TRIGGER AS \$\$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Penghapusan RME % dilarang (PMK 24/2022)', TG_TABLE_NAME USING ERRCODE = '55000';
                END IF;
                IF OLD.is_locked = TRUE THEN
                    RAISE EXCEPTION 'RME % sudah terkunci permanen. Gunakan rme_addendum untuk koreksi.', TG_TABLE_NAME USING ERRCODE = '55000';
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_lock_asesmen_perawat BEFORE UPDATE OR DELETE ON asesmen_perawat FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_parent_rme();
            CREATE TRIGGER trg_lock_pemeriksaan_dokter BEFORE UPDATE OR DELETE ON pemeriksaan_dokter FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_parent_rme();

            -- C. Trigger Lock Tabel Anak pemeriksaan_dokter (diagnosa, tindakan, bhp)
            CREATE OR REPLACE FUNCTION fn_guard_locked_dokter_child() RETURNS TRIGGER AS \$\$
            DECLARE
                v_locked BOOLEAN;
                v_parent_id BIGINT;
            BEGIN
                v_parent_id := COALESCE(OLD.pemeriksaan_id, NEW.pemeriksaan_id);
                SELECT is_locked INTO v_locked FROM pemeriksaan_dokter WHERE pemeriksaan_id = v_parent_id;
                IF v_locked = TRUE THEN
                    RAISE EXCEPTION 'Tabel anak % terkunci karena pemeriksaan_dokter #% sudah is_locked = TRUE', TG_TABLE_NAME, v_parent_id USING ERRCODE = '55000';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_lock_diagnosa BEFORE INSERT OR UPDATE OR DELETE ON kunjungan_diagnosa FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_dokter_child();
            CREATE TRIGGER trg_lock_tindakan BEFORE INSERT OR UPDATE OR DELETE ON kunjungan_tindakan FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_dokter_child();
            CREATE TRIGGER trg_lock_bhp BEFORE INSERT OR UPDATE OR DELETE ON kunjungan_bhp FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_dokter_child();

            -- D. Trigger Whitelist khusus resep_order (izinkan hanya transisi status_order sah)
            CREATE OR REPLACE FUNCTION fn_guard_locked_resep_order() RETURNS TRIGGER AS \$\$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Penghapusan resep_order dilarang (PMK 24/2022)' USING ERRCODE = '55000';
                END IF;
                IF OLD.is_locked = TRUE THEN
                    IF NEW.no_resep IS DISTINCT FROM OLD.no_resep
                       OR NEW.episode_id IS DISTINCT FROM OLD.episode_id
                       OR NEW.dokter_id IS DISTINCT FROM OLD.dokter_id
                       OR NEW.versi_ke IS DISTINCT FROM OLD.versi_ke
                       OR NEW.parent_resep_id IS DISTINCT FROM OLD.parent_resep_id
                       OR NEW.tipe_antrean_bpjs IS DISTINCT FROM OLD.tipe_antrean_bpjs
                       OR NEW.signed_at IS DISTINCT FROM OLD.signed_at
                       OR NEW.integrity_hash IS DISTINCT FROM OLD.integrity_hash
                       OR NEW.is_locked IS DISTINCT FROM OLD.is_locked THEN
                        RAISE EXCEPTION 'Kolom klinis resep_order terkunci permanen; buat versi baru untuk revisi' USING ERRCODE = '55000';
                    END IF;
                    IF NOT (
                        (OLD.status_order = 'DIKIRIM' AND NEW.status_order IN ('KLARIFIKASI','BATAL')) OR
                        (OLD.status_order = 'KLARIFIKASI' AND NEW.status_order IN ('DIREVISI','BATAL')) OR
                        (OLD.status_order = NEW.status_order)
                    ) THEN
                        RAISE EXCEPTION 'Transisi status_order % -> % tidak sah', OLD.status_order, NEW.status_order USING ERRCODE = '55000';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_lock_resep_order BEFORE UPDATE OR DELETE ON resep_order FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_resep_order();

            -- E. Trigger Lock Anak resep_order_item
            CREATE OR REPLACE FUNCTION fn_guard_locked_resep_item() RETURNS TRIGGER AS \$\$
            DECLARE
                v_locked BOOLEAN;
                v_resep_id BIGINT;
            BEGIN
                v_resep_id := COALESCE(OLD.resep_id, NEW.resep_id);
                SELECT is_locked INTO v_locked FROM resep_order WHERE resep_id = v_resep_id;
                IF v_locked = TRUE THEN
                    RAISE EXCEPTION 'resep_order_item terkunci karena resep_order #% sudah is_locked = TRUE', v_resep_id USING ERRCODE = '55000';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_lock_resep_item BEFORE INSERT OR UPDATE OR DELETE ON resep_order_item FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_resep_item();
        ");
    }

    public function down()
    {
        $tables = [
            'bridging_outbox', 'billing_charges_draft', 'mutasi_stok', 'farmasi_dispensing_detail',
            'farmasi_dispensing', 'resep_klarifikasi', 'cdss_override_log', 'resep_order_item',
            'resep_order', 'rme_addendum', 'kunjungan_bhp', 'kunjungan_tindakan', 'kunjungan_diagnosa',
            'pemeriksaan_dokter', 'asesmen_perawat', 'pasien_alergi', 'klinis_status_history',
            'episode_poli', 'obat_stok_batch', 'master_interaksi_obat', 'master_aturan_dosis',
            'obat_zat_aktif', 'master_obat', 'master_zat_aktif', 'master_tarif_layanan',
            'master_icd9cm', 'master_icd10', 'master_referensi_ttv', 'user_klinis_mapping',
        ];
        foreach ($tables as $t) {
            $this->db->query("DROP TABLE IF EXISTS {$t} CASCADE;");
        }
        $this->db->query('DROP FUNCTION IF EXISTS fn_deny_update_delete, fn_guard_locked_parent_rme, fn_guard_locked_dokter_child, fn_guard_locked_resep_order, fn_guard_locked_resep_item CASCADE;');
    }
}
