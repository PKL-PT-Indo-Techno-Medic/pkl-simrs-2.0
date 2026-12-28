# SIMRS - Modul Pendaftaran Pasien Multi-Channel & Manajemen Antrean Terintegrasi BPJS (Titik 1)

Sistem informasi manajemen pendaftaran rawat jalan multi-kanal (**E-Pasien, Kios APM, Mobile JKN, dan Loket Admisi**) berbasis **CodeIgniter 4 + PostgreSQL 16+** yang dirancang mengacu pada standar **PMK No. 24 Tahun 2022**, **UU No. 27 Tahun 2022 (UU PDP)**, spesifikasi **BPJS VClaim V2 & Antrol V2**, serta alur operasional nyata **RSUD Panembahan Senopati Bantul** dan **RSUP Dr. Sardjito Yogyakarta**.

---

## Fitur Utama (4 Pilar + 1 Opsional)

1. **Authentication, Authorization & Audit Trail (Pilar 1)**
   - Login aman berbasis **JWT** (`Argon2id/Bcrypt`), proteksi *brute-force* (5 percobaan/menit → `HTTP 429`), dan batas waktu sesi (*TTL*).
   - **RBAC 4 Peran Ketat:** `ADMIN`, `ADMISI`, `APM_KIOSK`, dan `PASIEN` beserta proteksi anti-IDOR.
   - **`AuditTrailService` (*Append-Only*):** Dilarang hapus (`DELETE`), mencatat `data_lama` vs `data_baru` (`JSONB`), dan menyamarkan data sensitif (`nik`, `no_bpjs`, `password`) otomatis.
2. **Master Data 3NF & Multi-Config (Pilar 2)**
   - Skema penuh **17 Tabel, 154 Atribut, 19 Relasi (`R1`–`R19`)**, 3 *Unique Composite Index* (termasuk *Partial Unique Index* PostgreSQL), dan indeks performa.
   - Mendukung Zona Layanan, Sesi Pagi/Sore, aturan penjamin (BPJS H-30 vs Umum H-5), dan `SYSTEM_CONFIGS` lintas faskes.
3. **Engine Transaksi, Konkurensi & Bridging BPJS (Pilar 3)**
   - **Zero Double Booking (`SELECT ... FOR UPDATE`):** Penguncian kuota harian atomik untuk mencegah *race condition* pada slot kuota terakhir.
   - **Visit State Machine:** Menjaga transisi status (`BOOKED` → `CHECKED_IN`/`PENDING_BRIDGING` → `DIPANGGIL` → `SELESAI` / `BATAL`).
   - **Pembatalan Anti-Deadlock & Merge Pasien Ganda:** Restorasi kuota atomik + Task ID 99 dan penggabungan No. RM IGD (`merged_to_id`) tanpa hapus riwayat.
   - **Bridging BPJS V2 & SATUSEHAT:** Pipeline `HMAC-SHA256`, dekripsi `AES-256-CBC` + `LZ-String`, penerbitan SEP otomatis, *Sequencer* ketat Task ID `1–7` & `99`, *Auto-Retry Worker* dengan *Exponential Backoff*, dan sinkronisasi `ihs_patient_id`.
4. **Riwayat, Monitoring & Pelaporan (Pilar 4)**
   - *Server-side pagination*, *multi-filter*, dan *whitelist sorting* pada data registrasi, `audit_logs`, serta `bridging_logs` dilengkapi pemicu *manual retry*.
5. **Perangkat Eksternal (Opsional)**
   - Cetak struk antrean Thermal 58/80mm, cetak lembar SEP A5/A4, dan input USB HID QR Scanner pada antarmuka APM.

---

## Spesifikasi Tech Stack

| Komponen | Teknologi |
| :--- | :--- |
| **Backend** | PHP 8.2+ / CodeIgniter 4 |
| **Database** | PostgreSQL 16+ (`BIGSERIAL`, `JSONB`, *Partial Unique Index*, `FOR UPDATE`) |
| **Auth & Crypto** | `firebase/php-jwt`, `nullpunkt/lz-string-php`, OpenSSL `AES-256-CBC` |
| **Frontend** | HTML5, CSS3, Bootstrap/Tailwind, Vanilla JS (Fetch API) |

---

## Panduan Instalasi & Menjalankan Proyek

### 1. Prasyarat
- PHP 8.2+ dengan ekstensi **`pgsql`**, **`pdo_pgsql`**, **`openssl`**, **`intl`**, dan **`mbstring`** aktif di `php.ini`.
- Composer & PostgreSQL 16+.

### 2. Clone & Instal Dependensi
```bash
git clone https://github.com/USERNAME_KAMU/simrs-reg-titik1.git
cd simrs-reg-titik1
composer install
```

### 3. Konfigurasi `.env`

Salin `.env.example` menjadi `.env`, buat database `simrs_reg_db` di PostgreSQL, lalu sesuaikan konfigurasi berikut di `.env`:

```ini
CI_ENVIRONMENT = development
app.baseURL = 'http://localhost:8080/'

# Database PostgreSQL
database.default.hostname = 127.0.0.1
database.default.database = simrs_reg_db
database.default.username = postgres
database.default.password = 'PASSWORD_POSTGRES_KAMU'
database.default.DBDriver = Postgre
database.default.port = 5432

# JWT Security (minimal 32 karakter acak)
JWT_SECRET = 'ganti_dengan_string_acak_minimal_64_karakter_simrs_titik1_2026_aman'
JWT_TTL_SECONDS = 3600

# Bridging BPJS V2 (mode: mock | sandbox | production)
BPJS_MODE = mock
BPJS_CONS_ID = '12345'
BPJS_SECRET_KEY = 'secret_key_simulasi_bpjs_v2_aman'
BPJS_VCLAIM_USER_KEY = 'vclaim_user_key_simulasi_001'
BPJS_ANTROL_USER_KEY = 'antrol_user_key_simulasi_001'
BPJS_VCLAIM_BASE_URL = 'https://apijkn-dev.bpjs-kesehatan.go.id/vclaim-rest-dev'
BPJS_ANTROL_BASE_URL = 'https://apijkn-dev.bpjs-kesehatan.go.id/antreanrs_dev'
BPJS_PPK_PELAYANAN = '0123R001'
BPJS_TIMEOUT_SECONDS = 10

# SATUSEHAT (mode: mock | sandbox | production)
SATUSEHAT_MODE = mock
SATUSEHAT_AUTH_URL = 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1'
SATUSEHAT_BASE_URL = 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1'
SATUSEHAT_CLIENT_ID = 'client_id_simulasi_satusehat'
SATUSEHAT_CLIENT_SECRET = 'client_secret_simulasi_satusehat'
```

### 4. Jalankan Migrasi, Seeder & Server

> **Penting untuk Dev 1 & Dev 2 (PostgreSQL `simrs_reg_db`):**
> Pastikan semua developer menjalankan migrasi **Titik 1 + Titik 2** (`46 tabel`, `12 trigger`) dari branch `main` (bukan migrasi lama `2026-12-28-070038_CreateSimrsTitik2ClinicalSchema.php`).

```bash
# 1. Jalankan seluruh migrasi (Titik 1 + Titik 2: 46 tabel & 12 trigger PostgreSQL)
php spark migrate
php spark migrate:status

# 2. Seeder awal (urutan wajib):
php spark db:seed InitAuthSeeder          # Idempotent: 4 role & akun Titik 1
php spark db:seed DevMasterSeeder         # Jalankan SEKALI saja pada DB kosong (master pasien/poli/dokter Titik 1)
php spark db:seed Titik2MasterS1Seeder    # Idempotent: 5 role klinis, user_klinis_mapping, master KFT/CDSS, ICD-10/9, tarif, batch FEFO

# 3. Jalankan server pengembangan
php spark serve
```

> **Catatan Seeder:**
> - Jika `DevMasterSeeder` gagal karena `duplicate key value violates unique constraint "pasien_nik_key"`, artinya data pasien Titik 1 sudah pernah di-seed — lewati saja dan langsung jalankan `Titik2MasterS1Seeder`.
> - Jika database lokal sebelumnya memakai migrasi lama `2026-12-28-070038` (`CreateSimrsTitik2ClinicalSchema`), rollback dulu batch tersebut lalu jalankan ulang `php spark migrate` dan `php spark db:seed Titik2MasterS1Seeder`.

Akses `http://localhost:8080/api/health-db` untuk memverifikasi koneksi PostgreSQL aktif.

### 5. Akun Demo Login (9 Role Eksklusif)

Password default seluruh akun demo dari seeder: **`Password123!`**

| Role | Username | Halaman Utama (*Exclusive Landing*) |
| :--- | :--- | :--- |
| `ADMIN` | `admin_rs` | `/admin/dashboard` |
| `ADMISI` | `admisi_01` | `/admisi` |
| `APM_KIOSK` | `apm_lobi_01` | `/apm` |
| `PASIEN` | `pasien_demo` | `/e-pasien/dashboard` |
| `PERAWAT` | `perawat_umum` | `/perawat` |
| `DOKTER` | `dokter_umum` | `/dokter` |
| `APOTEKER` | `apoteker_01` | `/farmasi` |
| `ADMIN_KFT` | `admin_kft` | `/master-klinis/kft/obat` |
| `ADMIN_TARIF` | `admin_tarif` | `/master-klinis/tarif/layanan` |

---

## Modul Titik 2 (Rawat Jalan Klinis, Farmasi FEFO & Outbox)

- **Nurse Station (`PERAWAT`):** `/perawat`, `/display-poli`, API `/perawat/api/*` (TTV berbasis usia, konfirmasi alergi, hamil/menyusui, rollback `< 2 menit`, eskalasi IGD, addendum).
- **Doctor Workspace (`DOKTER`):** `/dokter`, API `/dokter/api/*` (SOAP auto-save, diagnosa ICD-10 IM, tindakan/BHP, CDSS 5 lapis server-side, e-prescribing, `Sign & Lock RME`, Anti-IDOR per poliklinik & dokter).
- **Farmasi & Dispensing (`APOTEKER`):** `/farmasi`, `/cetak/farmasi/etiket/{id}`, `/cetak/farmasi/salinan-resep/{id}`, API `/farmasi/api/*` (telaah, klarifikasi, alokasi FEFO `lock_timeout 2s` + retry `55P03`, beli luar/parsial, retur).
- **Master Klinis (`ADMIN_KFT` & `ADMIN_TARIF`):** `/master-klinis/kft/*` dan `/master-klinis/tarif/*`.
- **Monitoring Admin Klinis (`ADMIN`):** `/admin/user-klinis-mapping`, `/admin/klinis-sla`, `/admin/kartu-stok`, `/admin/billing-staging`, `/admin/bridging-outbox`.

---

## Worker CLI & Pengujian

```bash
# 1. Jalankan Auto-Retry Worker untuk antrean PENDING BPJS/SATUSEHAT (Titik 1)
php spark bridging:retry --force

# 2. Jalankan Worker Klinis Titik 2 (release lock FEFO > 4 jam & dispatch FIFO bridging_outbox)
php spark klinis:worker

# 3. Jalankan Audit Otomatis & Pentest (pastikan php spark serve sedang berjalan)
php spark qa:full-audit

# 4. Jalankan Load Test 100 Request Paralel pada 1 Slot Kuota Terakhir (TC-01 / NFR-01)
php spark db:seed TestS5LoadSeeder
php scripts/test_tc01_concurrency.php <JADWAL_ID> <TANGGAL_HARI_INI> <FIRST_PASIEN_ID> 100 50
```

---

## Pembagian Tim Pengembang

- **Developer 1 (Core Engine, Security & Bridging Architect):** Skema 17 tabel PostgreSQL, Auth JWT/RBAC, `AuditTrailService`, `RegistrationService` (Row Locking), `VisitStateMachine`, `PatientMergeService`, `BpjsCryptoHelper`, `VClaimService`, `AntrolTaskService`, `SatuSehatService`, `BridgingRetryService`, dan Load Test TC-01.
- **Developer 2 (Front-Office, Master Data, Multi-Channel UI & Reporting):** CRUD Master Data & Konfigurasi, antarmuka E-Pasien, Kios APM 4-langkah, Loket Admisi & Display TV, Dashboard Laporan/Monitoring, serta template cetak dokumen.
