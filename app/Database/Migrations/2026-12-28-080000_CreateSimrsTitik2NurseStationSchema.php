<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSimrsTitik2NurseStationSchema extends Migration
{
    public function up()
    {
        $sql = <<<'SQL'
-- =====================================================================
-- TITIK 2 KELOMPOK B (MODUL 2A NURSE STATION):
-- episode_poli, klinis_status_history, pasien_alergi, asesmen_perawat, rme_addendum
-- + Trigger PostgreSQL Immutability & Append-Only (PMK 24/2022)
-- =====================================================================

-- 1. EPISODE_POLI
CREATE TABLE episode_poli (
    episode_id BIGSERIAL PRIMARY KEY,
    kunjungan_id BIGINT NOT NULL,
    poli_id BIGINT NOT NULL,
    dokter_id BIGINT NOT NULL,
    jenis_episode VARCHAR(30) NOT NULL DEFAULT 'UTAMA',
    status_episode VARCHAR(30) NOT NULL DEFAULT 'MENUNGGU_PERAWAT',
    jumlah_panggil INT NOT NULL DEFAULT 0,
    waktu_panggil_terakhir TIMESTAMP NULL,
    flag_koreksi_admisi BOOLEAN NOT NULL DEFAULT FALSE,
    catatan_koreksi_admisi TEXT NULL,
    alasan_eskalasi_igd TEXT NULL,
    waktu_eskalasi_igd TIMESTAMP NULL,
    waktu_selesai_poli TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ep_kunjungan FOREIGN KEY (kunjungan_id) REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ep_poli FOREIGN KEY (poli_id) REFERENCES poliklinik(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ep_dokter FOREIGN KEY (dokter_id) REFERENCES dokter(id) ON DELETE RESTRICT,
    CONSTRAINT uq_ep_kunjungan_poli UNIQUE (kunjungan_id, poli_id)
);
CREATE INDEX idx_ep_poli_status ON episode_poli (poli_id, status_episode, created_at);

-- 2. KLINIS_STATUS_HISTORY (Append-Only)
CREATE TABLE klinis_status_history (
    history_id BIGSERIAL PRIMARY KEY,
    domain VARCHAR(25) NOT NULL,
    ref_id BIGINT NOT NULL,
    from_state VARCHAR(40) NULL,
    to_state VARCHAR(40) NOT NULL,
    actor_id BIGINT NOT NULL,
    actor_role VARCHAR(30) NOT NULL,
    reason TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ksh_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
);
CREATE INDEX idx_ksh_domain_ref ON klinis_status_history (domain, ref_id, created_at);

-- 3. PASIEN_ALERGI (Anti-Delete)
CREATE TABLE pasien_alergi (
    alergi_id BIGSERIAL PRIMARY KEY,
    pasien_id BIGINT NOT NULL,
    kategori VARCHAR(20) NOT NULL,
    zat_aktif_id BIGINT NULL,
    kelompok_alergi_silang VARCHAR(100) NULL,
    deskripsi_alergen VARCHAR(200) NOT NULL,
    tingkat_reaksi VARCHAR(25) NOT NULL DEFAULT 'SEDANG',
    status VARCHAR(20) NOT NULL DEFAULT 'AKTIF',
    dicatat_oleh BIGINT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pa_pasien FOREIGN KEY (pasien_id) REFERENCES pasien(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pa_zat FOREIGN KEY (zat_aktif_id) REFERENCES master_zat_aktif(zat_aktif_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pa_user FOREIGN KEY (dicatat_oleh) REFERENCES users(id) ON DELETE RESTRICT
);
CREATE INDEX idx_pa_pasien_status ON pasien_alergi (pasien_id, status);

-- 4. ASESMEN_PERAWAT (Immutable setelah is_locked = TRUE)
CREATE TABLE asesmen_perawat (
    asesmen_id BIGSERIAL PRIMARY KEY,
    episode_id BIGINT NOT NULL UNIQUE,
    perawat_id BIGINT NOT NULL,
    sistol INT NULL,
    diastol INT NULL,
    nadi INT NULL,
    suhu NUMERIC(4,1) NULL,
    rr INT NULL,
    spo2 INT NULL,
    bb_kg NUMERIC(6,2) NULL,
    tb_cm NUMERIC(6,2) NULL,
    imt NUMERIC(5,2) NULL,
    keluhan_utama TEXT NULL,
    skala_nyeri SMALLINT NULL,
    risiko_jatuh VARCHAR(30) NULL,
    status_konfirmasi_alergi VARCHAR(30) NOT NULL,
    status_hamil VARCHAR(25) NULL,
    status_menyusui VARCHAR(25) NULL,
    evaluasi_ttv_json JSONB NULL,
    status_ttv_keseluruhan VARCHAR(20) NOT NULL DEFAULT 'NORMAL',
    is_locked BOOLEAN NOT NULL DEFAULT FALSE,
    locked_at TIMESTAMP NULL,
    integrity_hash VARCHAR(64) NULL,
    tte_provider VARCHAR(50) NULL,
    tte_certificate_sn VARCHAR(100) NULL,
    CONSTRAINT fk_ap_episode FOREIGN KEY (episode_id) REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
    CONSTRAINT fk_ap_perawat FOREIGN KEY (perawat_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- 5. RME_ADDENDUM (Append-Only)
CREATE TABLE rme_addendum (
    addendum_id BIGSERIAL PRIMARY KEY,
    entity_type VARCHAR(30) NOT NULL,
    entity_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    user_role VARCHAR(30) NOT NULL,
    alasan_perubahan TEXT NOT NULL,
    isi_addendum TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    integrity_hash VARCHAR(64) NOT NULL,
    tte_certificate_sn VARCHAR(100) NULL,
    CONSTRAINT fk_addendum_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
);
CREATE INDEX idx_addendum_entity ON rme_addendum (entity_type, entity_id, created_at);
SQL;

        if ($this->db->DBDriver === 'SQLite3') {
            $sqliteSql = str_replace(
                ['BIGSERIAL PRIMARY KEY', 'JSONB'],
                ['INTEGER PRIMARY KEY AUTOINCREMENT', 'TEXT'],
                $sql
            );
            $sqliteSql = preg_replace('/^\s*--.*$/m', '', $sqliteSql) ?? $sqliteSql;

            $prefix = $this->db->DBPrefix;
            if ($prefix !== '') {
                $tablesRegex = 'registrasi_antrean|poliklinik|dokter|users|pasien|master_zat_aktif|episode_poli|klinis_status_history|pasien_alergi|asesmen_perawat|rme_addendum';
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

        // Trigger PostgreSQL Append-Only untuk klinis_status_history & rme_addendum
        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_block_append_only_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'Tabel % bersifat append-only (PMK 24/2022); UPDATE/DELETE dilarang.', TG_TABLE_NAME
                    USING ERRCODE = '42501';
            END;
            $$ LANGUAGE plpgsql;
        ");

        $this->db->query("
            DROP TRIGGER IF EXISTS trg_ksh_append_only ON klinis_status_history;
            CREATE TRIGGER trg_ksh_append_only
            BEFORE UPDATE OR DELETE ON klinis_status_history
            FOR EACH ROW EXECUTE FUNCTION fn_block_append_only_mutation();
        ");

        $this->db->query("
            DROP TRIGGER IF EXISTS trg_addendum_append_only ON rme_addendum;
            CREATE TRIGGER trg_addendum_append_only
            BEFORE UPDATE OR DELETE ON rme_addendum
            FOR EACH ROW EXECUTE FUNCTION fn_block_append_only_mutation();
        ");

        // Trigger PostgreSQL Immutability untuk asesmen_perawat setelah is_locked = TRUE
        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_block_locked_asesmen_perawat()
            RETURNS TRIGGER AS $$
            BEGIN
                IF OLD.is_locked = TRUE THEN
                    RAISE EXCEPTION 'asesmen_perawat (id=%) sudah terkunci permanen; gunakan rme_addendum untuk koreksi.', OLD.asesmen_id
                        USING ERRCODE = '42501';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");

        $this->db->query("
            DROP TRIGGER IF EXISTS trg_asesmen_perawat_immutable ON asesmen_perawat;
            CREATE TRIGGER trg_asesmen_perawat_immutable
            BEFORE UPDATE OR DELETE ON asesmen_perawat
            FOR EACH ROW EXECUTE FUNCTION fn_block_locked_asesmen_perawat();
        ");

        $this->db->resetDataCache();
    }

    public function down()
    {
        if ($this->db->DBDriver !== 'SQLite3') {
            $this->db->query('DROP TRIGGER IF EXISTS trg_asesmen_perawat_immutable ON asesmen_perawat');
            $this->db->query('DROP TRIGGER IF EXISTS trg_addendum_append_only ON rme_addendum');
            $this->db->query('DROP TRIGGER IF EXISTS trg_ksh_append_only ON klinis_status_history');
            $this->db->query('DROP FUNCTION IF EXISTS fn_block_locked_asesmen_perawat()');
            $this->db->query('DROP FUNCTION IF EXISTS fn_block_append_only_mutation()');
        }

        $tables = ['rme_addendum', 'asesmen_perawat', 'pasien_alergi', 'klinis_status_history', 'episode_poli'];
        $prefix = $this->db->DBDriver === 'SQLite3' ? $this->db->DBPrefix : '';
        $suffix = $this->db->DBDriver === 'SQLite3' ? '' : ' CASCADE';
        foreach ($tables as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$prefix}{$table}{$suffix}");
        }
    }
}
