<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSimrsTitik2ClinicalPharmacyBillingOutboxSchema extends Migration
{
    public function up()
    {
        $sql = <<<'SQL'
-- =====================================================================
-- TITIK 2 KELOMPOK B (DOKTER RME), C (E-PRESCRIBING & FEFO), D (BILLING & OUTBOX)
-- =====================================================================

-- 1. PEMERIKSAAN_DOKTER (Immutable setelah is_locked = TRUE)
CREATE TABLE pemeriksaan_dokter (
    pemeriksaan_id BIGSERIAL PRIMARY KEY,
    episode_id BIGINT NOT NULL UNIQUE,
    dokter_id BIGINT NOT NULL,
    subjektif TEXT NULL,
    objektif TEXT NULL,
    asesmen TEXT NULL,
    plan TEXT NULL,
    status_sign VARCHAR(25) NOT NULL DEFAULT 'DRAFT',
    is_locked BOOLEAN NOT NULL DEFAULT FALSE,
    locked_at TIMESTAMP NULL,
    integrity_hash VARCHAR(64) NULL,
    tte_provider VARCHAR(50) NULL,
    tte_certificate_sn VARCHAR(100) NULL,
    tte_signature_payload TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pd_episode FOREIGN KEY (episode_id) REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pd_dokter FOREIGN KEY (dokter_id) REFERENCES dokter(id) ON DELETE RESTRICT
);

-- 2. KUNJUNGAN_DIAGNOSA (Maks 1 PRIMER per pemeriksaan_id)
CREATE TABLE kunjungan_diagnosa (
    diag_id BIGSERIAL PRIMARY KEY,
    pemeriksaan_id BIGINT NOT NULL,
    icd10_id BIGINT NOT NULL,
    jenis VARCHAR(20) NOT NULL DEFAULT 'PRIMER',
    catatan VARCHAR(255) NULL,
    CONSTRAINT fk_kd_pemeriksaan FOREIGN KEY (pemeriksaan_id) REFERENCES pemeriksaan_dokter(pemeriksaan_id) ON DELETE RESTRICT,
    CONSTRAINT fk_kd_icd10 FOREIGN KEY (icd10_id) REFERENCES master_icd10(icd10_id) ON DELETE RESTRICT
);
CREATE UNIQUE INDEX uq_kunjungan_diag_primer ON kunjungan_diagnosa (pemeriksaan_id) WHERE jenis = 'PRIMER';

-- 3. KUNJUNGAN_TINDAKAN
CREATE TABLE kunjungan_tindakan (
    tindakan_id BIGSERIAL PRIMARY KEY,
    pemeriksaan_id BIGINT NOT NULL,
    tarif_id BIGINT NOT NULL,
    icd9_id BIGINT NULL,
    qty INT NOT NULL DEFAULT 1,
    tarif_snapshot NUMERIC(14,2) NOT NULL DEFAULT 0,
    pelaksana_id BIGINT NOT NULL,
    CONSTRAINT fk_kt_pemeriksaan FOREIGN KEY (pemeriksaan_id) REFERENCES pemeriksaan_dokter(pemeriksaan_id) ON DELETE RESTRICT,
    CONSTRAINT fk_kt_tarif FOREIGN KEY (tarif_id) REFERENCES master_tarif_layanan(tarif_id) ON DELETE RESTRICT,
    CONSTRAINT fk_kt_icd9 FOREIGN KEY (icd9_id) REFERENCES master_icd9cm(icd9_id) ON DELETE RESTRICT,
    CONSTRAINT fk_kt_pelaksana FOREIGN KEY (pelaksana_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- 4. KUNJUNGAN_BHP (Opsi A: obat_bhp_id FK nullable -> master_obat.obat_id)
CREATE TABLE kunjungan_bhp (
    bhp_id BIGSERIAL PRIMARY KEY,
    pemeriksaan_id BIGINT NOT NULL,
    tarif_id BIGINT NULL,
    obat_bhp_id BIGINT NULL,
    qty INT NOT NULL DEFAULT 1,
    harga_snapshot NUMERIC(14,2) NOT NULL DEFAULT 0,
    pelaksana_id BIGINT NOT NULL,
    CONSTRAINT fk_kb_pemeriksaan FOREIGN KEY (pemeriksaan_id) REFERENCES pemeriksaan_dokter(pemeriksaan_id) ON DELETE RESTRICT,
    CONSTRAINT fk_kb_tarif FOREIGN KEY (tarif_id) REFERENCES master_tarif_layanan(tarif_id) ON DELETE RESTRICT,
    CONSTRAINT fk_kb_obat FOREIGN KEY (obat_bhp_id) REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
    CONSTRAINT fk_kb_pelaksana FOREIGN KEY (pelaksana_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- 5. RESEP_ORDER (Berversi + Whitelist Status setelah is_locked = TRUE)
CREATE TABLE resep_order (
    resep_id BIGSERIAL PRIMARY KEY,
    no_resep VARCHAR(40) NOT NULL UNIQUE,
    episode_id BIGINT NOT NULL,
    dokter_id BIGINT NOT NULL,
    versi_ke INT NOT NULL DEFAULT 1,
    parent_resep_id BIGINT NULL,
    status_order VARCHAR(25) NOT NULL DEFAULT 'DRAFT',
    tipe_antrean_bpjs VARCHAR(20) NOT NULL DEFAULT 'NON_RACIKAN',
    no_antrean_farmasi VARCHAR(30) NULL,
    is_locked BOOLEAN NOT NULL DEFAULT FALSE,
    signed_at TIMESTAMP NULL,
    integrity_hash VARCHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ro_episode FOREIGN KEY (episode_id) REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
    CONSTRAINT fk_ro_dokter FOREIGN KEY (dokter_id) REFERENCES dokter(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ro_parent FOREIGN KEY (parent_resep_id) REFERENCES resep_order(resep_id) ON DELETE RESTRICT
);

-- 6. RESEP_ORDER_ITEM (Immutable setelah parent resep_order.is_locked = TRUE)
CREATE TABLE resep_order_item (
    item_id BIGSERIAL PRIMARY KEY,
    resep_id BIGINT NOT NULL,
    jenis_item VARCHAR(20) NOT NULL DEFAULT 'NON_RACIKAN',
    group_racikan VARCHAR(20) NULL,
    obat_id BIGINT NOT NULL,
    dosis_per_pakai_mg NUMERIC(12,4) NOT NULL DEFAULT 0,
    frekuensi_per_hari INT NOT NULL DEFAULT 1,
    signa_terstruktur VARCHAR(120) NOT NULL,
    durasi_hari INT NOT NULL DEFAULT 1,
    qty_diminta INT NOT NULL DEFAULT 1,
    is_fornas_override BOOLEAN NOT NULL DEFAULT FALSE,
    alasan_fornas_override VARCHAR(255) NULL,
    CONSTRAINT fk_roi_resep FOREIGN KEY (resep_id) REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
    CONSTRAINT fk_roi_obat FOREIGN KEY (obat_id) REFERENCES master_obat(obat_id) ON DELETE RESTRICT
);

-- 7. CDSS_OVERRIDE_LOG (Append-Only)
CREATE TABLE cdss_override_log (
    override_id BIGSERIAL PRIMARY KEY,
    resep_id BIGINT NOT NULL,
    item_id BIGINT NULL,
    jenis_peringatan VARCHAR(40) NOT NULL,
    tingkat VARCHAR(20) NOT NULL,
    detail_jsonb JSONB NOT NULL,
    dokter_id BIGINT NOT NULL,
    alasan_override TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_col_resep FOREIGN KEY (resep_id) REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
    CONSTRAINT fk_col_item FOREIGN KEY (item_id) REFERENCES resep_order_item(item_id) ON DELETE RESTRICT,
    CONSTRAINT fk_col_dokter FOREIGN KEY (dokter_id) REFERENCES dokter(id) ON DELETE RESTRICT
);

-- 8. RESEP_KLARIFIKASI
CREATE TABLE resep_klarifikasi (
    klarifikasi_id BIGSERIAL PRIMARY KEY,
    resep_id BIGINT NOT NULL,
    pengirim_id BIGINT NOT NULL,
    pengirim_role VARCHAR(25) NOT NULL,
    kategori VARCHAR(30) NOT NULL,
    pesan TEXT NOT NULL,
    status_tindak_lanjut VARCHAR(30) NOT NULL DEFAULT 'OPEN',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rk_resep FOREIGN KEY (resep_id) REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
    CONSTRAINT fk_rk_user FOREIGN KEY (pengirim_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- 9. FARMASI_DISPENSING
CREATE TABLE farmasi_dispensing (
    dispensing_id BIGSERIAL PRIMARY KEY,
    resep_id BIGINT NOT NULL UNIQUE,
    depo_id BIGINT NOT NULL DEFAULT 1,
    apoteker_id BIGINT NULL,
    status_dispensing VARCHAR(30) NOT NULL DEFAULT 'MENUNGGU_TELAAH',
    telaah_jsonb JSONB NULL,
    waktu_mulai_telaah TIMESTAMP NULL,
    lock_expires_at TIMESTAMP NULL,
    obat_siap_at TIMESTAMP NULL,
    diserahkan_at TIMESTAMP NULL,
    catatan_kie TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_fd_resep FOREIGN KEY (resep_id) REFERENCES resep_order(resep_id) ON DELETE RESTRICT,
    CONSTRAINT fk_fd_apoteker FOREIGN KEY (apoteker_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- 10. FARMASI_DISPENSING_DETAIL
CREATE TABLE farmasi_dispensing_detail (
    disp_detail_id BIGSERIAL PRIMARY KEY,
    dispensing_id BIGINT NOT NULL,
    resep_item_id BIGINT NOT NULL,
    batch_id BIGINT NULL,
    qty_terkunci INT NOT NULL DEFAULT 0,
    qty_diserahkan INT NOT NULL DEFAULT 0,
    qty_beli_luar INT NOT NULL DEFAULT 0,
    qty_retur INT NOT NULL DEFAULT 0,
    harga_snapshot NUMERIC(14,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_fdd_disp FOREIGN KEY (dispensing_id) REFERENCES farmasi_dispensing(dispensing_id) ON DELETE RESTRICT,
    CONSTRAINT fk_fdd_item FOREIGN KEY (resep_item_id) REFERENCES resep_order_item(item_id) ON DELETE RESTRICT,
    CONSTRAINT fk_fdd_batch FOREIGN KEY (batch_id) REFERENCES obat_stok_batch(batch_id) ON DELETE RESTRICT
);

-- 11. MUTASI_STOK (Kartu Stok Append-Only)
CREATE TABLE mutasi_stok (
    mutasi_id BIGSERIAL PRIMARY KEY,
    batch_id BIGINT NOT NULL,
    obat_id BIGINT NOT NULL,
    depo_id BIGINT NOT NULL DEFAULT 1,
    jenis_mutasi VARCHAR(30) NOT NULL,
    qty_delta INT NOT NULL,
    stok_fisik_sesudah INT NOT NULL,
    stok_terkunci_sesudah INT NOT NULL,
    ref_type VARCHAR(40) NOT NULL,
    ref_id BIGINT NOT NULL,
    actor_id BIGINT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ms_batch FOREIGN KEY (batch_id) REFERENCES obat_stok_batch(batch_id) ON DELETE RESTRICT,
    CONSTRAINT fk_ms_obat FOREIGN KEY (obat_id) REFERENCES master_obat(obat_id) ON DELETE RESTRICT,
    CONSTRAINT fk_ms_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
);
CREATE INDEX idx_ms_obat_depo_tgl ON mutasi_stok (depo_id, obat_id, created_at);

-- 12. BILLING_CHARGES_DRAFT
CREATE TABLE billing_charges_draft (
    charge_id BIGSERIAL PRIMARY KEY,
    kunjungan_id BIGINT NOT NULL,
    episode_id BIGINT NOT NULL,
    sumber_modul VARCHAR(30) NOT NULL,
    ref_id BIGINT NOT NULL,
    tarif_id BIGINT NULL,
    jenis_penjamin VARCHAR(20) NOT NULL,
    deskripsi VARCHAR(200) NOT NULL,
    qty INT NOT NULL DEFAULT 1,
    harga_satuan NUMERIC(14,2) NOT NULL DEFAULT 0,
    subtotal NUMERIC(14,2) NOT NULL DEFAULT 0,
    status VARCHAR(30) NOT NULL DEFAULT 'DRAFT',
    void_of_charge_id BIGINT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_bcd_kunjungan FOREIGN KEY (kunjungan_id) REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
    CONSTRAINT fk_bcd_episode FOREIGN KEY (episode_id) REFERENCES episode_poli(episode_id) ON DELETE RESTRICT,
    CONSTRAINT fk_bcd_tarif FOREIGN KEY (tarif_id) REFERENCES master_tarif_layanan(tarif_id) ON DELETE RESTRICT,
    CONSTRAINT fk_bcd_void FOREIGN KEY (void_of_charge_id) REFERENCES billing_charges_draft(charge_id) ON DELETE RESTRICT
);

-- 13. BRIDGING_OUTBOX (Enkripsi AES-256-GCM + FIFO per kodebooking)
CREATE TABLE bridging_outbox (
    outbox_id BIGSERIAL PRIMARY KEY,
    kodebooking VARCHAR(40) NOT NULL,
    sequence_no INT NOT NULL,
    target_sistem VARCHAR(30) NOT NULL,
    endpoint_action VARCHAR(60) NOT NULL,
    payload_encrypted BYTEA NOT NULL,
    payload_nonce BYTEA NOT NULL,
    payload_masked_preview JSONB NULL,
    idempotency_key VARCHAR(120) NOT NULL UNIQUE,
    status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    retry_count INT NOT NULL DEFAULT 0,
    next_retry_at TIMESTAMP NULL,
    last_http_code INT NULL,
    last_error_masked TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL
);
CREATE INDEX idx_outbox_fifo ON bridging_outbox (kodebooking, sequence_no, status);
SQL;

        if ($this->db->DBDriver === 'SQLite3') {
            $sqliteSql = str_replace(
                ['BIGSERIAL PRIMARY KEY', 'JSONB', 'BYTEA'],
                ['INTEGER PRIMARY KEY AUTOINCREMENT', 'TEXT', 'BLOB'],
                $sql
            );
            $sqliteSql = preg_replace('/^\s*--.*$/m', '', $sqliteSql) ?? $sqliteSql;

            $prefix = $this->db->DBPrefix;
            if ($prefix !== '') {
                $tablesRegex = 'registrasi_antrean|poliklinik|dokter|users|master_icd10|master_icd9cm|master_tarif_layanan|master_obat|obat_stok_batch|episode_poli|pemeriksaan_dokter|kunjungan_diagnosa|kunjungan_tindakan|kunjungan_bhp|resep_order|resep_order_item|cdss_override_log|resep_klarifikasi|farmasi_dispensing|farmasi_dispensing_detail|mutasi_stok|billing_charges_draft|bridging_outbox';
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

        // Trigger Immutability pemeriksaan_dokter & anak-anaknya (diagnosa, tindakan, bhp)
        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_block_locked_pemeriksaan_dokter()
            RETURNS TRIGGER AS $$
            BEGIN
                IF OLD.is_locked = TRUE THEN
                    RAISE EXCEPTION 'pemeriksaan_dokter (id=%) sudah terkunci permanen; gunakan rme_addendum.', OLD.pemeriksaan_id
                        USING ERRCODE = '42501';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");
        $this->db->query("
            DROP TRIGGER IF EXISTS trg_pd_immutable ON pemeriksaan_dokter;
            CREATE TRIGGER trg_pd_immutable
            BEFORE UPDATE OR DELETE ON pemeriksaan_dokter
            FOR EACH ROW EXECUTE FUNCTION fn_block_locked_pemeriksaan_dokter();
        ");

        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_block_locked_pemeriksaan_child()
            RETURNS TRIGGER AS $$
            DECLARE
                v_locked BOOLEAN;
                v_pid BIGINT;
            BEGIN
                v_pid := COALESCE(NEW.pemeriksaan_id, OLD.pemeriksaan_id);
                SELECT is_locked INTO v_locked FROM pemeriksaan_dokter WHERE pemeriksaan_id = v_pid;
                IF COALESCE(v_locked, FALSE) = TRUE THEN
                    RAISE EXCEPTION 'Detail pemeriksaan (pemeriksaan_id=%) sudah terkunci; mutasi ditolak.', v_pid
                        USING ERRCODE = '42501';
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql;
        ");
        foreach (['kunjungan_diagnosa', 'kunjungan_tindakan', 'kunjungan_bhp'] as $childTbl) {
            $this->db->query("
                DROP TRIGGER IF EXISTS trg_{$childTbl}_locked ON {$childTbl};
                CREATE TRIGGER trg_{$childTbl}_locked
                BEFORE INSERT OR UPDATE OR DELETE ON {$childTbl}
                FOR EACH ROW EXECUTE FUNCTION fn_block_locked_pemeriksaan_child();
            ");
        }

        // Trigger Whitelist Status resep_order & Immutability resep_order_item
        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_guard_resep_order_immutable()
            RETURNS TRIGGER AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'resep_order tidak boleh dihapus permanen.' USING ERRCODE = '42501';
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
                        RAISE EXCEPTION 'Kolom identitas/klinis resep_order (id=%) terkunci permanen.', OLD.resep_id USING ERRCODE = '42501';
                    END IF;

                    IF NEW.status_order IS DISTINCT FROM OLD.status_order THEN
                        IF NOT (
                            (OLD.status_order = 'DIKIRIM' AND NEW.status_order IN ('KLARIFIKASI', 'BATAL')) OR
                            (OLD.status_order = 'KLARIFIKASI' AND NEW.status_order IN ('DIREVISI', 'BATAL'))
                        ) THEN
                            RAISE EXCEPTION 'Transisi status_order % -> % tidak diizinkan oleh whitelist.', OLD.status_order, NEW.status_order USING ERRCODE = '42501';
                        END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");
        $this->db->query("
            DROP TRIGGER IF EXISTS trg_ro_immutable ON resep_order;
            CREATE TRIGGER trg_ro_immutable
            BEFORE UPDATE OR DELETE ON resep_order
            FOR EACH ROW EXECUTE FUNCTION fn_guard_resep_order_immutable();
        ");

        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_block_locked_resep_item()
            RETURNS TRIGGER AS $$
            DECLARE
                v_locked BOOLEAN;
                v_rid BIGINT;
            BEGIN
                v_rid := COALESCE(NEW.resep_id, OLD.resep_id);
                SELECT is_locked INTO v_locked FROM resep_order WHERE resep_id = v_rid;
                IF COALESCE(v_locked, FALSE) = TRUE THEN
                    RAISE EXCEPTION 'resep_order_item (resep_id=%) sudah terkunci permanen.', v_rid USING ERRCODE = '42501';
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql;
        ");
        $this->db->query("
            DROP TRIGGER IF EXISTS trg_roi_immutable ON resep_order_item;
            CREATE TRIGGER trg_roi_immutable
            BEFORE INSERT OR UPDATE OR DELETE ON resep_order_item
            FOR EACH ROW EXECUTE FUNCTION fn_block_locked_resep_item();
        ");

        // Append-Only triggers untuk cdss_override_log & mutasi_stok
        foreach (['cdss_override_log' => 'trg_col_append_only', 'mutasi_stok' => 'trg_ms_append_only'] as $tbl => $trg) {
            $this->db->query("
                DROP TRIGGER IF EXISTS {$trg} ON {$tbl};
                CREATE TRIGGER {$trg}
                BEFORE UPDATE OR DELETE ON {$tbl}
                FOR EACH ROW EXECUTE FUNCTION fn_block_append_only_mutation();
            ");
        }

        $this->db->resetDataCache();
    }

    public function down()
    {
        if ($this->db->DBDriver !== 'SQLite3') {
            foreach (['kunjungan_diagnosa', 'kunjungan_tindakan', 'kunjungan_bhp'] as $c) {
                $this->db->query("DROP TRIGGER IF EXISTS trg_{$c}_locked ON {$c}");
            }
            $this->db->query('DROP TRIGGER IF EXISTS trg_pd_immutable ON pemeriksaan_dokter');
            $this->db->query('DROP TRIGGER IF EXISTS trg_ro_immutable ON resep_order');
            $this->db->query('DROP TRIGGER IF EXISTS trg_roi_immutable ON resep_order_item');
            $this->db->query('DROP TRIGGER IF EXISTS trg_col_append_only ON cdss_override_log');
            $this->db->query('DROP TRIGGER IF EXISTS trg_ms_append_only ON mutasi_stok');
            $this->db->query('DROP FUNCTION IF EXISTS fn_block_locked_pemeriksaan_dokter()');
            $this->db->query('DROP FUNCTION IF EXISTS fn_block_locked_pemeriksaan_child()');
            $this->db->query('DROP FUNCTION IF EXISTS fn_guard_resep_order_immutable()');
            $this->db->query('DROP FUNCTION IF EXISTS fn_block_locked_resep_item()');
        }

        $tables = [
            'bridging_outbox',
            'billing_charges_draft',
            'mutasi_stok',
            'farmasi_dispensing_detail',
            'farmasi_dispensing',
            'resep_klarifikasi',
            'cdss_override_log',
            'resep_order_item',
            'resep_order',
            'kunjungan_bhp',
            'kunjungan_tindakan',
            'kunjungan_diagnosa',
            'pemeriksaan_dokter',
        ];
        $prefix = $this->db->DBDriver === 'SQLite3' ? $this->db->DBPrefix : '';
        $suffix = $this->db->DBDriver === 'SQLite3' ? '' : ' CASCADE';
        foreach ($tables as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$prefix}{$table}{$suffix}");
        }
    }
}
