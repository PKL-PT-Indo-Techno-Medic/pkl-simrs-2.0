<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePasswordResetOtpsTable extends Migration
{
    public function up()
    {
        if ($this->db->DBDriver === 'SQLite3') {
            return;
        }

        $this->db->query("
            -- Tabel aditif OTP lupa sandi mandiri pasien (Zero Column Addition pada 17 tabel Titik 1)
            CREATE TABLE IF NOT EXISTS password_reset_otps (
                otp_id BIGSERIAL PRIMARY KEY,
                user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
                pasien_id BIGINT NOT NULL REFERENCES pasien(id) ON DELETE RESTRICT,
                otp_hash VARCHAR(255) NOT NULL,
                channel VARCHAR(25) NOT NULL DEFAULT 'SIMULASI_LOKAL'
                    CHECK (channel IN ('SIMULASI_LOKAL','WHATSAPP','EMAIL')),
                tujuan_masked VARCHAR(60) NOT NULL,
                attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts >= 0),
                expires_at TIMESTAMPTZ NOT NULL,
                used_at TIMESTAMPTZ NULL,
                ip_address VARCHAR(45) NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_password_reset_otps_user_active
                ON password_reset_otps (user_id, used_at, expires_at DESC);
        ");

        $this->db->resetDataCache();
    }

    public function down()
    {
        if ($this->db->DBDriver === 'SQLite3') {
            return;
        }

        $this->db->query('DROP TABLE IF EXISTS password_reset_otps CASCADE;');
        $this->db->resetDataCache();
    }
}
