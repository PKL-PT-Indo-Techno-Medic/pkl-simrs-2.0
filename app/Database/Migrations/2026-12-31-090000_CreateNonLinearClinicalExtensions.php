<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ekstensi Aditif Layanan Klinis Rawat Jalan Non-Linier (PMK 24/2022).
 * Tidak menambah kolom apa pun pada 17 tabel Titik 1.
 */
class CreateNonLinearClinicalExtensions extends Migration
{
    public function up()
    {
        $db = $this->db;

        if ($db->DBDriver === 'SQLite3') {
            $prefix = $db->DBPrefix;
            $db->query("INSERT INTO {$prefix}roles (kode_role, nama_role, deskripsi) SELECT 'PENUNJANG_MEDIS', 'Petugas Penunjang Medis', 'Instalasi Laboratorium, Radiologi, dan Rehabilitasi Medik' WHERE NOT EXISTS (SELECT 1 FROM {$prefix}roles WHERE kode_role = 'PENUNJANG_MEDIS')");
            return;
        }

        $db->query("
            -- 0. Tambah role PENUNJANG_MEDIS secara idempoten (Lab, Radiologi, Rehab Medik)
            INSERT INTO roles (kode_role, nama_role, deskripsi)
            SELECT 'PENUNJANG_MEDIS', 'Petugas Penunjang Medis', 'Instalasi Laboratorium, Radiologi, dan Rehabilitasi Medik'
            WHERE NOT EXISTS (SELECT 1 FROM roles WHERE kode_role = 'PENUNJANG_MEDIS');

            -- 1. Perluas episode_poli (tabel Titik 2, BUKAN Titik 1)
            ALTER TABLE episode_poli
                ADD COLUMN IF NOT EXISTS parent_episode_id BIGINT NULL REFERENCES episode_poli(episode_id) ON DELETE RESTRICT;

            ALTER TABLE episode_poli DROP CONSTRAINT IF EXISTS episode_poli_status_episode_check;
            ALTER TABLE episode_poli
                ADD CONSTRAINT episode_poli_status_episode_check CHECK (
                    status_episode IN (
                        'MENUNGGU_PERAWAT','TIDAK_HADIR','ASESMEN_PERAWAT','ESKALASI_IGD',
                        'SIAP_DOKTER','PERIKSA_DOKTER','MENUNGGU_PENUNJANG','HASIL_PENUNJANG_SIAP',
                        'DIRUJUK_RANAP','SELESAI_PERIKSA'
                    )
                );

            -- 2. Pengkajian Keperawatan Lanjutan (Morse Fall, Nyeri, Psikologis, Antropometri Anak, PPI)
            CREATE TABLE IF NOT EXISTS asesmen_keperawatan_lanjutan (
                lanjutan_id BIGSERIAL PRIMARY KEY,
                asesmen_id BIGINT NOT NULL UNIQUE REFERENCES asesmen_perawat(asesmen_id) ON DELETE RESTRICT,
                skor_risiko_jatuh SMALLINT NOT NULL DEFAULT 0 CHECK (skor_risiko_jatuh BETWEEN 0 AND 125),
                kategori_risiko_jatuh VARCHAR(20) NOT NULL DEFAULT 'RENDAH' CHECK (kategori_risiko_jatuh IN ('RENDAH','SEDANG','TINGGI')),
                skor_nyeri SMALLINT NOT NULL DEFAULT 0 CHECK (skor_nyeri BETWEEN 0 AND 10),
                lokasi_nyeri VARCHAR(120) NULL,
                status_psikologis VARCHAR(40) NOT NULL DEFAULT 'TENANG' CHECK (status_psikologis IN ('TENANG','CEMAS','TAKUT','MARAH','SEDIH','LAINNYA')),
                status_fungsional VARCHAR(40) NOT NULL DEFAULT 'MANDIRI' CHECK (status_fungsional IN ('MANDIRI','PERLU_BANTUAN','KETERGANTUNGAN_TOTAL')),
                lingkar_kepala_cm NUMERIC(5,2) NULL,
                lingkar_lengan_cm NUMERIC(5,2) NULL,
                kewaspadaan_ppi VARCHAR(25) NOT NULL DEFAULT 'STANDAR' CHECK (kewaspadaan_ppi IN ('STANDAR','DROPLET','AIRBORNE','KONTAK')),
                catatan_keperawatan TEXT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            -- 3. Status Lokalis & Template SOAP Cepat Dokter
            ALTER TABLE pemeriksaan_dokter
                ADD COLUMN IF NOT EXISTS status_lokalis TEXT NULL;

            CREATE TABLE IF NOT EXISTS template_soap_dokter (
                template_id BIGSERIAL PRIMARY KEY,
                dokter_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                nama_template VARCHAR(120) NOT NULL,
                kode_icd10_default VARCHAR(20) NULL,
                subjective_tpl TEXT NULL,
                objective_tpl TEXT NULL,
                status_lokalis_tpl TEXT NULL,
                assessment_tpl TEXT NULL,
                plan_tpl TEXT NULL,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            -- 4. Percabangan 1: E-Order Penunjang (Lab, Radiologi, Rehab Medik)
            CREATE TABLE IF NOT EXISTS master_pemeriksaan_penunjang (
                pemeriksaan_id BIGSERIAL PRIMARY KEY,
                kode_pemeriksaan VARCHAR(30) NOT NULL UNIQUE,
                nama_pemeriksaan VARCHAR(180) NOT NULL,
                unit_penunjang VARCHAR(20) NOT NULL CHECK (unit_penunjang IN ('LAB','RADIOLOGI','REHAB')),
                tarif_id BIGINT NULL REFERENCES master_tarif_layanan(tarif_id) ON DELETE RESTRICT,
                satuan VARCHAR(40) NULL,
                nilai_rujukan VARCHAR(120) NULL,
                kode_loinc VARCHAR(30) NULL,
                status_aktif BOOLEAN NOT NULL DEFAULT TRUE
            );

            CREATE TABLE IF NOT EXISTS penunjang_order (
                order_penunjang_id BIGSERIAL PRIMARY KEY,
                no_order VARCHAR(40) NOT NULL UNIQUE,
                episode_id BIGINT NOT NULL REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                kunjungan_id BIGINT NOT NULL REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                pasien_id BIGINT NOT NULL REFERENCES pasien(id) ON DELETE RESTRICT,
                dokter_pengirim_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                unit_penunjang VARCHAR(20) NOT NULL CHECK (unit_penunjang IN ('LAB','RADIOLOGI','REHAB')),
                prioritas VARCHAR(10) NOT NULL DEFAULT 'RUTIN' CHECK (prioritas IN ('RUTIN','CITO')),
                indikasi_klinis TEXT NOT NULL,
                status_order VARCHAR(25) NOT NULL DEFAULT 'DIMINTA'
                    CHECK (status_order IN ('DIMINTA','DITERIMA','DIPROSES','TERVALIDASI','BATAL')),
                petugas_validasi_id BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                catatan_hasil_baca_nanti BOOLEAN NOT NULL DEFAULT FALSE,
                waktu_diminta TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                waktu_tervalidasi TIMESTAMPTZ NULL,
                is_locked BOOLEAN NOT NULL DEFAULT FALSE
            );
            CREATE INDEX IF NOT EXISTS idx_penunjang_order_unit_status
                ON penunjang_order (unit_penunjang, status_order, waktu_diminta ASC);
            CREATE INDEX IF NOT EXISTS idx_penunjang_order_episode
                ON penunjang_order (episode_id);

            CREATE TABLE IF NOT EXISTS penunjang_order_item (
                item_penunjang_id BIGSERIAL PRIMARY KEY,
                order_penunjang_id BIGINT NOT NULL REFERENCES penunjang_order(order_penunjang_id) ON DELETE RESTRICT,
                pemeriksaan_id BIGINT NOT NULL REFERENCES master_pemeriksaan_penunjang(pemeriksaan_id) ON DELETE RESTRICT,
                hasil_nilai TEXT NULL,
                satuan VARCHAR(40) NULL,
                nilai_rujukan VARCHAR(120) NULL,
                flag_abnormal VARCHAR(15) NOT NULL DEFAULT 'NORMAL' CHECK (flag_abnormal IN ('NORMAL','TINGGI','RENDAH','KRITIS')),
                kesan_expertise TEXT NULL,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            -- 5. Percabangan 2: Konsul Antar-Poli / Rujuk Internal Hari Sama
            CREATE TABLE IF NOT EXISTS konsul_internal (
                konsul_id BIGSERIAL PRIMARY KEY,
                episode_asal_id BIGINT NOT NULL REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                episode_tujuan_id BIGINT NOT NULL UNIQUE REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                poli_asal_id BIGINT NOT NULL REFERENCES poliklinik(id) ON DELETE RESTRICT,
                poli_tujuan_id BIGINT NOT NULL REFERENCES poliklinik(id) ON DELETE RESTRICT,
                dokter_pengirim_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                dokter_tujuan_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                alasan_konsul TEXT NOT NULL,
                ringkasan_klinis TEXT NULL,
                jawaban_konsul TEXT NULL,
                status_konsul VARCHAR(20) NOT NULL DEFAULT 'MENUNGGU' CHECK (status_konsul IN ('MENUNGGU','DIJAWAB','BATAL')),
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                answered_at TIMESTAMPTZ NULL
            );

            -- 6. Percabangan 3: SPRI Digital (Rawat Inap / Cito IGD) & Antrean TPPRI
            CREATE TABLE IF NOT EXISTS surat_pengantar_ranap (
                spri_id BIGSERIAL PRIMARY KEY,
                no_spri_lokal VARCHAR(40) NOT NULL UNIQUE,
                no_spri_bpjs VARCHAR(40) NULL,
                episode_id BIGINT NOT NULL UNIQUE REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                kunjungan_id BIGINT NOT NULL REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                pasien_id BIGINT NOT NULL REFERENCES pasien(id) ON DELETE RESTRICT,
                dokter_dpjp_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                kode_icd10_masuk VARCHAR(20) NOT NULL,
                indikasi_rawat TEXT NOT NULL,
                ruang_target VARCHAR(40) NOT NULL CHECK (ruang_target IN ('BANGSAL_BIASA','HCU','ICU','ISOLASI','VK_OBGYN','PERINATOLOGI','CITO_IGD')),
                rencana_tgl_masuk DATE NOT NULL,
                status_tppri VARCHAR(25) NOT NULL DEFAULT 'MENUNGGU_TPPRI'
                    CHECK (status_tppri IN ('MENUNGGU_TPPRI','KAMAR_DIALOKASIKAN','MASUK_RANAP','BATAL')),
                catatan_tppri TEXT NULL,
                petugas_tppri_id BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            -- 7. Percabangan 4: SKDP / Surat Rencana Kontrol (Integrasi VClaim BPJS)
            CREATE TABLE IF NOT EXISTS surat_rencana_kontrol (
                skdp_id BIGSERIAL PRIMARY KEY,
                no_skdp_lokal VARCHAR(40) NOT NULL UNIQUE,
                no_surat_kontrol_bpjs VARCHAR(40) NULL,
                episode_id BIGINT NOT NULL REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                kunjungan_id BIGINT NOT NULL REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                pasien_id BIGINT NOT NULL REFERENCES pasien(id) ON DELETE RESTRICT,
                poli_tujuan_id BIGINT NOT NULL REFERENCES poliklinik(id) ON DELETE RESTRICT,
                dokter_tujuan_id BIGINT NOT NULL REFERENCES dokter(id) ON DELETE RESTRICT,
                tgl_rencana_kontrol DATE NOT NULL,
                alasan_kontrol TEXT NOT NULL,
                rencana_tindak_lanjut TEXT NULL,
                status_skdp VARCHAR(20) NOT NULL DEFAULT 'TERBIT' CHECK (status_skdp IN ('TERBIT','DIGUNAKAN','BATAL')),
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_skdp_pasien_tgl
                ON surat_rencana_kontrol (pasien_id, tgl_rencana_kontrol DESC);

            -- 8. E-Resep Racikan & Skema Kronis / PRB BPJS (7 + 23 Hari)
            -- Catatan: resep_order_item sudah memiliki PK item_id, kolom jenis_item & group_racikan.
            ALTER TABLE resep_order
                ADD COLUMN IF NOT EXISTS is_kronis_prb BOOLEAN NOT NULL DEFAULT FALSE;

            ALTER TABLE resep_order_item
                ADD COLUMN IF NOT EXISTS nama_racikan VARCHAR(120) NULL,
                ADD COLUMN IF NOT EXISTS metode_racik VARCHAR(30) NULL,
                ADD COLUMN IF NOT EXISTS jumlah_bungkus SMALLINT NULL,
                ADD COLUMN IF NOT EXISTS qty_hari_7 NUMERIC(10,2) NULL,
                ADD COLUMN IF NOT EXISTS qty_hari_23 NUMERIC(10,2) NULL;

            CREATE TABLE IF NOT EXISTS resep_racikan_komposisi (
                komposisi_id BIGSERIAL PRIMARY KEY,
                item_id BIGINT NOT NULL REFERENCES resep_order_item(item_id) ON DELETE RESTRICT,
                obat_id BIGINT NOT NULL REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
                dosis_per_bungkus_mg NUMERIC(10,2) NOT NULL,
                total_qty_obat NUMERIC(10,2) NOT NULL CHECK (total_qty_obat > 0)
            );

            -- 9. Trigger Anti-Delete PMK 24/2022 & Immutability Hasil Penunjang Tervalidasi
            CREATE OR REPLACE FUNCTION fn_guard_nonlinier_rme() RETURNS TRIGGER AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Penghapusan data klinis % dilarang (PMK 24/2022)', TG_TABLE_NAME USING ERRCODE = '55000';
                END IF;
                IF TG_TABLE_NAME = 'penunjang_order' AND TG_OP = 'UPDATE' AND OLD.is_locked = TRUE THEN
                    RAISE EXCEPTION 'Order penunjang % sudah tervalidasi & terkunci permanen', OLD.no_order USING ERRCODE = '55000';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_guard_penunjang_order ON penunjang_order;
            CREATE TRIGGER trg_guard_penunjang_order
                BEFORE UPDATE OR DELETE ON penunjang_order
                FOR EACH ROW EXECUTE FUNCTION fn_guard_nonlinier_rme();

            DROP TRIGGER IF EXISTS trg_guard_konsul_internal ON konsul_internal;
            CREATE TRIGGER trg_guard_konsul_internal
                BEFORE DELETE ON konsul_internal
                FOR EACH ROW EXECUTE FUNCTION fn_guard_nonlinier_rme();

            DROP TRIGGER IF EXISTS trg_guard_spri ON surat_pengantar_ranap;
            CREATE TRIGGER trg_guard_spri
                BEFORE DELETE ON surat_pengantar_ranap
                FOR EACH ROW EXECUTE FUNCTION fn_guard_nonlinier_rme();

            DROP TRIGGER IF EXISTS trg_guard_skdp ON surat_rencana_kontrol;
            CREATE TRIGGER trg_guard_skdp
                BEFORE DELETE ON surat_rencana_kontrol
                FOR EACH ROW EXECUTE FUNCTION fn_guard_nonlinier_rme();

            CREATE OR REPLACE FUNCTION fn_guard_locked_penunjang_item() RETURNS TRIGGER AS $$
            DECLARE
                v_locked BOOLEAN;
                v_oid BIGINT;
            BEGIN
                v_oid := COALESCE(NEW.order_penunjang_id, OLD.order_penunjang_id);
                SELECT is_locked INTO v_locked FROM penunjang_order WHERE order_penunjang_id = v_oid;
                IF COALESCE(v_locked, FALSE) = TRUE THEN
                    RAISE EXCEPTION 'Item order penunjang % sudah tervalidasi & terkunci permanen', v_oid USING ERRCODE = '55000';
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_guard_penunjang_item ON penunjang_order_item;
            CREATE TRIGGER trg_guard_penunjang_item
                BEFORE UPDATE OR DELETE ON penunjang_order_item
                FOR EACH ROW EXECUTE FUNCTION fn_guard_locked_penunjang_item();
        ");

        $db->resetDataCache();
    }

    public function down()
    {
        $db = $this->db;
        if ($db->DBDriver === 'SQLite3') {
            return;
        }

        $db->query('DROP TRIGGER IF EXISTS trg_guard_penunjang_item ON penunjang_order_item;');
        $db->query('DROP TRIGGER IF EXISTS trg_guard_penunjang_order ON penunjang_order;');
        $db->query('DROP TRIGGER IF EXISTS trg_guard_konsul_internal ON konsul_internal;');
        $db->query('DROP TRIGGER IF EXISTS trg_guard_spri ON surat_pengantar_ranap;');
        $db->query('DROP TRIGGER IF EXISTS trg_guard_skdp ON surat_rencana_kontrol;');
        $db->query('DROP FUNCTION IF EXISTS fn_guard_locked_penunjang_item();');
        $db->query('DROP FUNCTION IF EXISTS fn_guard_nonlinier_rme();');

        foreach ([
            'resep_racikan_komposisi',
            'surat_rencana_kontrol',
            'surat_pengantar_ranap',
            'konsul_internal',
            'penunjang_order_item',
            'penunjang_order',
            'master_pemeriksaan_penunjang',
            'template_soap_dokter',
            'asesmen_keperawatan_lanjutan',
        ] as $tbl) {
            $db->query("DROP TABLE IF EXISTS {$tbl} CASCADE;");
        }

        $db->resetDataCache();
    }
}
