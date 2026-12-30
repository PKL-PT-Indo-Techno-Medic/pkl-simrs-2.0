<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSkriningVisualAwal extends Migration
{
    public function up()
    {
        $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS skrining_visual_awal (
    skrining_id BIGSERIAL PRIMARY KEY,
    registrasi_id BIGINT NOT NULL UNIQUE,
    sumber_kanal VARCHAR(20) NOT NULL CHECK (sumber_kanal IN ('ADMISI','APM_KIOSK')),
    petugas_id BIGINT NOT NULL,

    tanda_gawat_darurat BOOLEAN NOT NULL DEFAULT FALSE,
    gejala_infeksi_ppi BOOLEAN NOT NULL DEFAULT FALSE,
    tampak_lemah_risiko_jatuh BOOLEAN NOT NULL DEFAULT FALSE,
    riwayat_luka_trauma BOOLEAN NOT NULL DEFAULT FALSE,

    tingkat_urgensi VARCHAR(15) NOT NULL DEFAULT 'HIJAU' CHECK (tingkat_urgensi IN ('HIJAU','KUNING','MERAH')),
    perlu_isolasi_ppi BOOLEAN NOT NULL DEFAULT FALSE,
    prioritas_antrean SMALLINT NOT NULL DEFAULT 0 CHECK (prioritas_antrean BETWEEN 0 AND 2),
    rekomendasi_igd BOOLEAN NOT NULL DEFAULT FALSE,
    catatan_singkat VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_sva_registrasi FOREIGN KEY (registrasi_id) REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sva_petugas FOREIGN KEY (petugas_id) REFERENCES users(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_skrining_urgensi
    ON skrining_visual_awal (tingkat_urgensi, prioritas_antrean DESC, created_at ASC);
SQL;

        if ($this->db->DBDriver === 'SQLite3') {
            $sqliteSql = str_replace(
                ['BIGSERIAL PRIMARY KEY', 'SMALLINT', 'BOOLEAN'],
                ['INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER', 'INTEGER'],
                $sql
            );
            $sqliteSql = str_replace(['DEFAULT FALSE', 'DEFAULT TRUE'], ['DEFAULT 0', 'DEFAULT 1'], $sqliteSql);
            $sqliteSql = preg_replace('/\bTIMESTAMPTZ\b/i', 'TEXT', $sqliteSql) ?? $sqliteSql;

            $prefix = $this->db->DBPrefix;
            if ($prefix !== '') {
                $tablesRegex = 'registrasi_antrean|users|skrining_visual_awal';
                $sqliteSql   = preg_replace(
                    '/\b(CREATE TABLE IF NOT EXISTS|REFERENCES|ON)\s+(' . $tablesRegex . ')\b/',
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

        // Trigger PostgreSQL Anti-Delete (PMK 24/2022) & Kunci Update setelah pasien masuk ASESMEN_PERAWAT
        // Menggunakan kolom aktual episode_poli.kunjungan_id (bukan registrasi_id)
        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_guard_skrining_visual_awal()
            RETURNS TRIGGER AS $$
            DECLARE
                v_ep_status VARCHAR(30);
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Penghapusan skrining_visual_awal dilarang (PMK 24/2022)'
                        USING ERRCODE = '42501';
                END IF;

                SELECT status_episode INTO v_ep_status
                FROM episode_poli
                WHERE kunjungan_id = OLD.registrasi_id
                  AND jenis_episode = 'UTAMA'
                LIMIT 1;

                IF v_ep_status IS NOT NULL AND v_ep_status <> 'MENUNGGU_PERAWAT' THEN
                    RAISE EXCEPTION 'skrining_visual_awal terkunci karena pasien sudah berstatus %', v_ep_status
                        USING ERRCODE = '55000';
                END IF;

                NEW.updated_at := CURRENT_TIMESTAMP;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");

        $this->db->query('DROP TRIGGER IF EXISTS trg_guard_skrining_visual_awal ON skrining_visual_awal');
        $this->db->query('
            CREATE TRIGGER trg_guard_skrining_visual_awal
                BEFORE UPDATE OR DELETE ON skrining_visual_awal
                FOR EACH ROW EXECUTE FUNCTION fn_guard_skrining_visual_awal()
        ');

        $this->db->resetDataCache();
    }

    public function down()
    {
        if ($this->db->DBDriver !== 'SQLite3') {
            $this->db->query('DROP TRIGGER IF EXISTS trg_guard_skrining_visual_awal ON skrining_visual_awal');
            $this->db->query('DROP FUNCTION IF EXISTS fn_guard_skrining_visual_awal()');
        }

        $prefix = $this->db->DBDriver === 'SQLite3' ? $this->db->DBPrefix : '';
        $suffix = $this->db->DBDriver === 'SQLite3' ? '' : ' CASCADE';
        $this->db->query("DROP TABLE IF EXISTS {$prefix}skrining_visual_awal{$suffix}");
    }
}
