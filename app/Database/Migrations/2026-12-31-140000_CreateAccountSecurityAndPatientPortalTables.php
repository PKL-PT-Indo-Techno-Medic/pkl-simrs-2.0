<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAccountSecurityAndPatientPortalTables extends Migration
{
    public function up()
    {
        if ($this->db->DBDriver === 'SQLite3') {
            return;
        }

        $this->db->query("
            -- 1. Pendamping keamanan sandi user (Zero Column Addition pada tabel users Titik 1)
            CREATE TABLE IF NOT EXISTS user_security_flags (
                user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE RESTRICT,
                wajib_ganti_password BOOLEAN NOT NULL DEFAULT FALSE,
                password_reset_at TIMESTAMPTZ NULL,
                password_reset_by BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                password_changed_at TIMESTAMPTZ NULL,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            -- 2. Pendamping akun portal & verifikasi loket pasien (Zero Column Addition pada pasien Titik 1)
            CREATE TABLE IF NOT EXISTS pasien_portal_verifikasi (
                pasien_id BIGINT PRIMARY KEY REFERENCES pasien(id) ON DELETE RESTRICT,
                user_id BIGINT NULL UNIQUE REFERENCES users(id) ON DELETE RESTRICT,
                status_verifikasi VARCHAR(30) NOT NULL DEFAULT 'TERVERIFIKASI_LOKET'
                    CHECK (status_verifikasi IN ('BELUM_VERIFIKASI_LOKET','TERVERIFIKASI_LOKET')),
                sumber_daftar VARCHAR(25) NOT NULL DEFAULT 'LOKET_ADMISI'
                    CHECK (sumber_daftar IN ('AKTIVASI_LAMA','PRA_REGISTRASI_BARU','LOKET_ADMISI')),
                general_consent_signed BOOLEAN NOT NULL DEFAULT FALSE,
                verified_by BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
                verified_at TIMESTAMPTZ NULL,
                catatan_verifikasi VARCHAR(255) NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_pasien_portal_verif_status
                ON pasien_portal_verifikasi (status_verifikasi, created_at DESC);

            -- 3. Trigger Anti-Delete permanen pada tabel pasien (retensi 25 tahun PMK 24/2022)
            CREATE OR REPLACE FUNCTION fn_prevent_hard_delete_pasien() RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'Penghapusan fisik data pasien dilarang (PMK 24/2022). Gunakan Merge No. RM atau nonaktifkan status_pasien.'
                    USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_no_delete_pasien ON pasien;
            CREATE TRIGGER trg_no_delete_pasien
                BEFORE DELETE ON pasien
                FOR EACH ROW EXECUTE FUNCTION fn_prevent_hard_delete_pasien();
        ");

        $this->db->resetDataCache();
    }

    public function down()
    {
        if ($this->db->DBDriver === 'SQLite3') {
            return;
        }

        $this->db->query('DROP TRIGGER IF EXISTS trg_no_delete_pasien ON pasien;');
        $this->db->query('DROP FUNCTION IF EXISTS fn_prevent_hard_delete_pasien();');
        $this->db->query('DROP TABLE IF EXISTS pasien_portal_verifikasi CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS user_security_flags CASCADE;');
        $this->db->resetDataCache();
    }
}
