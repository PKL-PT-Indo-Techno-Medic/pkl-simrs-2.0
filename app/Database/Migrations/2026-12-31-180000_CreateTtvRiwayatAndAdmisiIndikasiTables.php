<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTtvRiwayatAndAdmisiIndikasiTables extends Migration
{
    public function up()
    {
        $this->db->query("
            -- 1. Indikasi Awal Kunjungan dari Loket Admisi (Aditif, 0 perubahan pada 17 tabel Titik 1)
            CREATE TABLE IF NOT EXISTS admisi_indikasi_kunjungan (
                indikasi_id BIGSERIAL PRIMARY KEY,
                registrasi_id BIGINT NOT NULL UNIQUE REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                pasien_id BIGINT NOT NULL REFERENCES pasien(id) ON DELETE RESTRICT,
                keluhan_awal VARCHAR(255) NOT NULL,
                indikasi_khusus VARCHAR(40) NOT NULL DEFAULT 'REGULER'
                    CHECK (indikasi_khusus IN ('REGULER','GAWAT_DARURAT','IBU_HAMIL','PENYAKIT_MENULAR','LANSIA_KURSI_RODA','NYERI_HEBAT')),
                kondisi_datang VARCHAR(40) NOT NULL DEFAULT 'JALAN_SENDIRI'
                    CHECK (kondisi_datang IN ('JALAN_SENDIRI','KURSI_RODA','BRANKAR','DIGENDONG')),
                catatan_admisi TEXT NULL,
                petugas_admisi_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_admisi_indikasi_pasien
                ON admisi_indikasi_kunjungan (pasien_id, created_at DESC);

            -- 2. Riwayat TTV Kronologis Lengkap & Immutable (PMK No. 24 Tahun 2022)
            CREATE TABLE IF NOT EXISTS ttv_riwayat_log (
                ttv_id BIGSERIAL PRIMARY KEY,
                pasien_id BIGINT NOT NULL REFERENCES pasien(id) ON DELETE RESTRICT,
                no_rm_snapshot VARCHAR(40) NOT NULL,
                registrasi_id BIGINT NULL REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
                episode_id BIGINT NULL REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
                asesmen_id BIGINT NULL REFERENCES asesmen_perawat(asesmen_id) ON DELETE RESTRICT,

                -- 1. Parameter Klinis Utama
                td_sistolik SMALLINT NOT NULL CHECK (td_sistolik BETWEEN 40 AND 300),
                td_diastolik SMALLINT NOT NULL CHECK (td_diastolik BETWEEN 20 AND 200),
                posisi_td VARCHAR(20) NOT NULL DEFAULT 'DUDUK'
                    CHECK (posisi_td IN ('DUDUK','BERBARING','BERDIRI')),

                nadi_bpm SMALLINT NOT NULL CHECK (nadi_bpm BETWEEN 20 AND 260),
                irama_nadi VARCHAR(20) NOT NULL DEFAULT 'TERATUR'
                    CHECK (irama_nadi IN ('TERATUR','TIDAK_TERATUR')),
                kekuatan_nadi VARCHAR(20) NOT NULL DEFAULT 'KUAT'
                    CHECK (kekuatan_nadi IN ('KUAT','SEDANG','LEMAH','TIDAK_TERABA')),

                rr_per_menit SMALLINT NOT NULL CHECK (rr_per_menit BETWEEN 5 AND 90),

                suhu_c NUMERIC(4,1) NOT NULL CHECK (suhu_c BETWEEN 30.0 AND 44.0),
                lokasi_suhu VARCHAR(20) NOT NULL DEFAULT 'AKSILA'
                    CHECK (lokasi_suhu IN ('AKSILA','ORAL','TIMPANI','REKTAL')),

                spo2_persen SMALLINT NOT NULL CHECK (spo2_persen BETWEEN 40 AND 100),
                status_oksigen VARCHAR(25) NOT NULL DEFAULT 'UDARA_RUANGAN'
                    CHECK (status_oksigen IN ('UDARA_RUANGAN','NASAL_KANUL','SIMPLE_MASK','NRM','VENTILATOR')),
                o2_flow_lpm NUMERIC(4,1) NULL CHECK (o2_flow_lpm IS NULL OR (o2_flow_lpm >= 0 AND o2_flow_lpm <= 60)),

                -- 2. Antropometri & Pengukuran Tambahan
                bb_kg NUMERIC(5,2) NULL CHECK (bb_kg IS NULL OR (bb_kg > 0 AND bb_kg <= 350)),
                tb_cm NUMERIC(5,2) NULL CHECK (tb_cm IS NULL OR (tb_cm > 20 AND tb_cm <= 260)),
                imt NUMERIC(5,2) NULL,

                skor_nyeri SMALLINT NOT NULL DEFAULT 0 CHECK (skor_nyeri BETWEEN 0 AND 10),
                metode_nyeri VARCHAR(20) NOT NULL DEFAULT 'NRS'
                    CHECK (metode_nyeri IN ('NRS','WONG_BAKER')),
                lokasi_nyeri VARCHAR(120) NULL,

                kesadaran_avpu VARCHAR(20) NOT NULL DEFAULT 'ALERT'
                    CHECK (kesadaran_avpu IN ('ALERT','VERBAL','PAIN','UNRESPONSIVE')),
                gcs_e SMALLINT NOT NULL DEFAULT 4 CHECK (gcs_e BETWEEN 1 AND 4),
                gcs_v SMALLINT NOT NULL DEFAULT 5 CHECK (gcs_v BETWEEN 1 AND 5),
                gcs_m SMALLINT NOT NULL DEFAULT 6 CHECK (gcs_m BETWEEN 1 AND 6),
                gcs_total SMALLINT NOT NULL DEFAULT 15 CHECK (gcs_total BETWEEN 3 AND 15),

                lingkar_kepala_cm NUMERIC(5,2) NULL,
                lingkar_lengan_cm NUMERIC(5,2) NULL,

                -- 3. Metadata & Konteks Pemeriksaan
                waktu_pemeriksaan TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                unit_layanan VARCHAR(120) NOT NULL,
                petugas_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                nama_petugas_snapshot VARCHAR(150) NOT NULL,
                indikasi_admisi VARCHAR(255) NULL,
                catatan_kondisi TEXT NULL,
                sumber_copy_ttv_id BIGINT NULL REFERENCES ttv_riwayat_log(ttv_id) ON DELETE RESTRICT,
                status_valid BOOLEAN NOT NULL DEFAULT TRUE,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_ttv_riwayat_pasien_waktu
                ON ttv_riwayat_log (pasien_id, status_valid, waktu_pemeriksaan DESC, ttv_id DESC);
            CREATE INDEX IF NOT EXISTS idx_ttv_riwayat_norm
                ON ttv_riwayat_log (no_rm_snapshot, waktu_pemeriksaan DESC);
            CREATE INDEX IF NOT EXISTS idx_ttv_riwayat_unit
                ON ttv_riwayat_log (unit_layanan, waktu_pemeriksaan DESC);

            -- 3. Trigger Mutlak Anti-Edit & Anti-Delete (Kepatuhan PMK 24/2022)
            CREATE OR REPLACE FUNCTION fn_guard_ttv_riwayat_immutable() RETURNS TRIGGER AS \$\$
            BEGIN
                RAISE EXCEPTION 'Riwayat TTV bersifat permanen (PMK 24/2022) dan tidak dapat diubah atau dihapus. Lakukan pengukuran baru bila terdapat pembaruan.'
                    USING ERRCODE = '55000';
            END;
            \$\$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_immutable_ttv_riwayat ON ttv_riwayat_log;
            CREATE TRIGGER trg_immutable_ttv_riwayat
                BEFORE UPDATE OR DELETE ON ttv_riwayat_log
                FOR EACH ROW EXECUTE FUNCTION fn_guard_ttv_riwayat_immutable();
        ");
    }

    public function down()
    {
        $this->db->query('DROP TRIGGER IF EXISTS trg_immutable_ttv_riwayat ON ttv_riwayat_log;');
        $this->db->query('DROP FUNCTION IF EXISTS fn_guard_ttv_riwayat_immutable();');
        $this->db->query('DROP TABLE IF EXISTS ttv_riwayat_log CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS admisi_indikasi_kunjungan CASCADE;');
    }
}
