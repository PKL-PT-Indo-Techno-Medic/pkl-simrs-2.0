# SIMRS - Sistem Informasi Manajemen Rumah Sakit (Pendaftaran Multi-Channel & Pelayanan Klinis Rawat Jalan)

Sistem informasi manajemen rawat jalan terintegrasi berbasis **CodeIgniter 4.7+ & PostgreSQL 16+** yang mencakup **Titik 1 (Pendaftaran Multi-Channel & Manajemen Antrean)** hingga **Titik 2 (Pelayanan Klinis Rawat Jalan: Perawat, Dokter, E-Prescribing, Farmasi FEFO, Billing Staging & Bridging Outbox)**.

Dirancang mengacu pada standar **PMK No. 24 Tahun 2022 (RME)**, **UU No. 27 Tahun 2022 (UU PDP)**, **STARKES/KARS (Skrining Visual & PPI)**, spesifikasi **BPJS VClaim V2 & Antrol V2 (Task ID 1-7 & 99)**, **SATUSEHAT FHIR R4**, serta alur operasional nyata **RSUD Panembahan Senopati Bantul** dan **RSUP Dr. Sardjito Yogyakarta**.

---

## Alur Layanan End-to-End (Titik 1 -> Titik 2)

```text
[1. Pendaftaran & Antrean - Titik 1]
  Pasien Baru : Ambil Tiket (/antrean-tiket, Task 1) -> Panggil Loket + Display TV (Task 2) -> No. RM + Daftar Poli + SEP (Task 3)
  Pasien Lama : Booking (/e-pasien / Mobile JKN) -> Check-in APM 4-Langkah + SEP (Task 3)
  * Skrining  : Skrining Visual & Risiko PPI Cepat (< 10 detik, non-klinis) di /admisi & /apm untuk prioritas antrean & isolasi
        |
        v (status_antrean = CHECKED_IN)
[2. Nurse Station - Titik 2A (PERAWAT)]
  Panggil (sinkron DIPANGGIL / Task 4) -> TTV Berbasis Usia & IMT -> Konfirmasi Alergi & Hamil/Menyusui
  -> Jalur Kritis (SpO2 < 90%): ESKALASI_IGD | Jalur Stabil: Kunci Asesmen (SHA-256) -> SIAP_DOKTER
        |
        v
[3. Workspace Dokter - Titik 2B (DOKTER)]
  Mulai Periksa (auto-posting JASA_KONSUL) -> SOAP Auto-Save 15 dtk -> ICD-10 (IM/iDRG), Tindakan & BHP
  -> E-Resep (CDSS 5 Lapis Server-Side + antrean/farmasi/add)
  -> Selesai Layanan Poli (sinkron SELESAI / Task 5) -> Sign & Lock RME (SLA 24 jam, trigger lock induk+anak)
        |
        v
[4. Farmasi & Dispensing - Titik 2C (APOTEKER)]
  Telaah 3 Aspek (Task 6) -> [Klarifikasi <-> Revisi v+1 / Batal] -> Alokasi Stok FEFO (FOR UPDATE, TTL 4 jam)
  -> Obat Siap + Cetak Etiket (obat_siap_at -> Task 7) -> Serah Obat + KIE (diserahkan_at, DISPENSE_OUT)
  -> [Dukung Serah Sebagian / Beli Luar + Salinan Resep / Retur + VOID Billing] -> READY_FOR_CASHIER
        |
        v
[5. Monitoring, SLA & Outbox FIFO - ADMIN / ADMIN_KFT]
  Dashboard SLA 4 Segmen | Kartu Stok FEFO | Billing Staging | Bridging Outbox AES-256-GCM (FIFO & Re-Trigger)
```

---

## Fitur Utama

### 1. Keamanan, RBAC 9 Peran & Kepatuhan Regulasi
- **Autentikasi & Proteksi Sesi:** Hash `Argon2id/Bcrypt`, proteksi *brute-force* (5 percobaan/menit -> `HTTP 429`), *idle timeout* 30 menit, *absolute timeout* 8 jam, dan verifikasi `status_aktif` real-time ke PostgreSQL.
- **`StrictSessionFilter` (Default-Deny & Zero Cross-Role):** Isolasi ketat **9 peran eksklusif** (`ADMIN`, `ADMISI`, `APM_KIOSK`, `PASIEN`, `PERAWAT`, `DOKTER`, `APOTEKER`, `ADMIN_KFT`, `ADMIN_TARIF`), Anti-IDOR per poliklinik/dokter/pasien, *Per-Tab Session Lock* (`X-TAB-TOKEN`), rotasi CSRF otomatis (`SimrsAjax`), dan pesan penolakan ringkas (`Akses ditolak.`).
- **Pengecualian Tab Baru Display TV & Display Poli:** `GET /display-tv` dan endpoint `/api/display/{status,stream}` dapat dibuka di tab baru tanpa login ulang bagi `ADMISI` & `APM_KIOSK` (dengan `session_write_close()` agar tab utama tidak terblokir), serta `/display-poli` dan `/api/display-poli/status` bagi `PERAWAT`, `DOKTER`, `ADMISI`, & `ADMIN`.
- **Immutability RME (PMK 24/2022) & Audit Trail (UU PDP):** Trigger PostgreSQL menolak `UPDATE`/`DELETE` pada RME terkunci (induk + tabel anak) serta `DELETE` permanen `skrining_visual_awal` (dan mengunci `UPDATE` begitu episode melewati `MENUNGGU_PERAWAT`), koreksi RME wajib melalui `rme_addendum` (*append-only*), `integrity_hash` SHA-256 + hook TTE BSrE/PSrE, serta `AuditTrailService` dengan *auto-masking* NIK, No. BPJS, dan kredensial.

### 2. Modul Titik 1 - Pendaftaran Multi-Channel & Manajemen Antrean
- **Skema 17 Tabel Inti (`Zero Breaking Change`):** Master Poliklinik (Zona 1/2, HFIS, IHS), Dokter, Penjamin (BPJS H-30 vs Umum H-5, 7 cara bayar SIMRS), Loket Admisi, Jadwal Dokter (Pagi/Sore, *cut-off* H-0 60 menit), Kuota Harian, dan `system_configs` multi-RS.
- **Zero Double Booking & State Machine:** Penguncian kuota atomik (`SELECT ... FOR UPDATE`), `VisitStateMachine`, pembatalan + restorasi kuota + Task 99, dan `PatientMergeService` (`merged_to_id`) tanpa hapus riwayat.
- **Front-Office & Multi-Channel:** Portal E-Pasien, Kios APM 4-langkah (target sentuh >= `48px`), Loket Admisi & Eskalasi Multi-Penjamin, Display TV *real-time* (SSE + polling + Web Speech TTS), serta **Skrining Visual & Risiko PPI** non-klinis (tabel aditif `skrining_visual_awal`) di `/admisi` dan `/apm`.
- **Bridging BPJS V2 & SATUSEHAT:** Pipeline `HMAC-SHA256`, dekripsi `AES-256-CBC` + `LZ-String`, VClaim/SEP, *Sequencer* ketat Task ID `1-7` & `99`, *fallback* `PENDING_BRIDGING`, dan `BridgingRetryService`.

### 3. Modul Titik 2 - Pelayanan Klinis Rawat Jalan, E-Prescribing & Farmasi FEFO
- **Skema Aditif 29 Tabel Klinis + 1 Tabel `skrining_visual_awal` (`47 Tabel Total`):** Menggunakan `BIGSERIAL` PK, indeks `GIN` + `pg_trgm` (autocomplete ICD-10/9 & obat `< 100 ms`), `user_klinis_mapping`, dan trigger PL/pgSQL tanpa menambah kolom pada 17 tabel inti Titik 1.
- **Nurse Station (`PERAWAT`):** Tarik antrean `CHECKED_IN` (terurut prioritas skrining visual `MERAH -> KUNING -> HIJAU`, lalu lansia/hamil), sinkron Task 4 tunggal, rollback salah panggil `< 2 menit`, status `TIDAK_HADIR` (3x), evaluasi TTV berbasis usia (`master_referensi_ttv` vs `pasien.tgl_lahir`), jalur kritis `ESKALASI_IGD`, wajib konfirmasi alergi & hamil/menyusui, kunci asesmen, dan addendum perawat.
- **Doctor Workspace (`DOKTER`):** Antarmuka satu halaman (*Zero-Page-Reload*), *Sticky Red Risk Banner* (mencakup alergi aktif, hamil/menyusui, TTV abnormal/kritis, serta flag read-only Skrining Visual / Isolasi PPI), auto-save SOAP tiap 15 detik, ICD-10 Primer + Sekunder (dukungan IM/iDRG), tindakan terpetakan ke `master_tarif_layanan` & ICD-9-CM, BHP (`kunjungan_bhp`), pemisahan tombol *Selesai Layanan Poli* (Task 5) vs *Sign & Lock RME* (SLA 24 jam), dan addendum dokter.
- **CDSS 5 Lapis Server-Side & E-Prescribing Berversi:** Cek alergi langsung & reaksi silang (`kelompok_alergi_silang`), duplikasi kelas terapi ATC, interaksi obat KFT, rentang dosis berbasis usia & BB, serta risiko hamil/menyusui. Menerapkan mode *fail-transparent* (**`"TIDAK DIPERIKSA"`** jika master KFT kosong), `cdss_override_log` untuk `HARD_STOP`, serta alur `KLARIFIKASI` <-> revisi resep `v+1` (`DIREVISI`/`BATAL`).
- **Farmasi FEFO, Kartu Stok & Retur (`APOTEKER`):** Telaah 3 aspek (Task 6), alokasi batch FEFO deterministik (`ORDER BY obat_id ASC`, `SET LOCAL lock_timeout = '2s'`, `FOR UPDATE`, retry `55P03`, filter kadaluarsa `> H+30`, TTL kunci 4 jam), kartu stok *append-only* (`mutasi_stok`), pemisahan `obat_siap_at` (Task 7) vs `diserahkan_at` (KIE), dukungan `DISERAHKAN_SEBAGIAN`/`BELI_LUAR`, serta `RETUR` (`RETUR_IN` + baris `VOID` billing).
- **Billing Staging & Outbox FIFO Terenkripsi:** Auto-posting `JASA_KONSUL`, `TINDAKAN_POLI`, `BHP_POLI`, dan `OBAT_FARMASI` ke `billing_charges_draft` hingga `READY_FOR_CASHIER`. Antrean `bridging_outbox` dienkripsi penuh **AES-256-GCM** dengan urutan FIFO ketat per `kode_booking` (`BLOCKED_DEPENDENCY` saat `DEAD_LETTER`) dan preview ter-masking untuk dashboard monitoring.

### 4. Standar Antarmuka & Perangkat Eksternal
- **Konsistensi UI Lintas 9 Role:** Komponen navigasi sidebar seragam (`app/Views/layouts/admin.php`), tombol **Logout** kontras tinggi, Dashboard SLA Klinis, dan tipografi bersih tanpa middle dot (`·`) atau em dash (`—`).
- **Cetak & Perangkat:** Thermal 58/80mm (struk antrean & etiket obat berisi nomor batch/ED), cetak A5/A4 (SEP BPJS & salinan resep `BELI_LUAR`), dan USB HID QR Scanner pada Kios APM.

---

## Spesifikasi Tech Stack

| Komponen | Teknologi |
| :--- | :--- |
| **Backend** | PHP 8.2+ (teruji di PHP 8.4) / CodeIgniter 4.7+ |
| **Database** | PostgreSQL 16+ (teruji di PostgreSQL 18.4: `BIGSERIAL`, `JSONB`, `pg_trgm`, `GIN`, *Partial Unique Index*, `FOR UPDATE`, `lock_timeout`, Trigger PL/pgSQL) |
| **Auth & Crypto** | `firebase/php-jwt`, `nullpunkt/lz-string-php`, OpenSSL `AES-256-CBC` (BPJS V2) & `AES-256-GCM` (Bridging Outbox) |
| **Frontend** | HTML5, CSS3, Vanilla JS (`SimrsAjax` dengan rotasi CSRF & `X-TAB-TOKEN`), Server-Sent Events (SSE), Web Speech API (TTS) |

---

## Panduan Instalasi & Menjalankan Proyek

### 1. Prasyarat
- PHP 8.2+ dengan ekstensi **`pgsql`**, **`pdo_pgsql`**, **`openssl`**, **`intl`**, dan **`mbstring`** aktif di `php.ini`.
- Composer & PostgreSQL 16+ (ekstensi **`pg_trgm`** akan diaktifkan otomatis saat migrasi).

### 2. Clone & Instal Dependensi
```bash
git clone https://github.com/PKL-PT-Indo-Techno-Medic/pkl-simrs-2.0.git
cd pkl-simrs-2.0
composer install
```

### 3. Konfigurasi `.env`

Salin `.env.example` menjadi `.env`, buat database `simrs_reg_db` di PostgreSQL, lalu buat kunci enkripsi 32-byte untuk `bridging_outbox` (AES-256-GCM):

```bash
php -r "echo 'encryption.key = hex2bin:' . bin2hex(random_bytes(32)) . PHP_EOL;"
```

Sesuaikan konfigurasi berikut di `.env`:

```ini
CI_ENVIRONMENT = development
app.baseURL = 'http://localhost:8080/'

# Kunci Enkripsi 32-byte (WAJIB untuk AES-256-GCM bridging_outbox Titik 2)
encryption.key = hex2bin:GANTI_DENGAN_64_KARAKTER_HEX_HASIL_PERINTAH_DI_ATAS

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

> **Penting:** Pastikan semua developer menjalankan migrasi penuh **Titik 1 + Titik 2 + Skrining Visual Awal** (`47 tabel`) dari branch `main`.

```bash
# 1. Jalankan seluruh migrasi PostgreSQL (Titik 1 + Titik 2 + skrining_visual_awal + pg_trgm + trigger RME)
php spark migrate
php spark migrate:status

# 2. Seeder awal (urutan wajib):
php spark db:seed InitAuthSeeder          # Idempotent: 4 role & akun Titik 1
php spark db:seed DevMasterSeeder         # Jalankan SEKALI saja pada DB kosong (master pasien/poli/dokter/kuota Titik 1)
php spark db:seed Titik2MasterS1Seeder    # Idempotent: 5 role klinis, user_klinis_mapping, master KFT/CDSS, ICD-10/9, tarif, batch FEFO

# (Opsional) Seeder simulasi klinis lengkap:
php spark db:seed Titik2RealisticClinicalSeeder

# 3. Jalankan server pengembangan (gunakan host localhost agar selaras dengan app.baseURL & cookie CSRF)
php spark serve --host localhost --port 8080
```

> **Catatan Operasional:**
> - Akses aplikasi selalu melalui **`http://localhost:8080/login`** (hindari `http://127.0.0.1:8080` agar tidak memicu CSRF `403` lintas origin).
> - Cek status database di `http://localhost:8080/api/health-db`.
> - Jika `DevMasterSeeder` berhenti karena `pasien_nik_key` duplikat, artinya data pasien Titik 1 sudah pernah di-seed - langsung lanjutkan ke `Titik2MasterS1Seeder`.

### 5. Akun Demo Login (9 Role Eksklusif)

Password default seluruh akun demo dari seeder: **`Password123!`**

| Role | Username | Halaman Utama (*Exclusive Landing*) | Cakupan Utama |
| :--- | :--- | :--- | :--- |
| `ADMIN` | `admin_rs` | `/admin/dashboard` | Master Titik 1, Laporan, Monitoring Log, Mapping Nakes, SLA Klinis, Kartu Stok, Billing Staging, Outbox FIFO |
| `ADMISI` | `admisi_01` | `/admisi` | Panggil Loket, Pasien Baru/Merge RM, Registrasi/Eskalasi Multi-Penjamin & SEP, Skrining Visual/PPI, Display TV *(tab baru)* |
| `APM_KIOSK` | `apm_lobi_01` | `/apm` | Check-in Mandiri 4-Langkah + Skrining Visual/PPI, Ambil Tiket Loket, Cetak Struk/SEP, Display TV *(tab baru)* |
| `PASIEN` | `pasien_demo` | `/e-pasien/dashboard` | Booking Online, Tiket QR Aktif, Cek Status & Pembatalan |
| `PERAWAT` | `perawat_umum` | `/perawat` | Nurse Station, Prioritas Skrining Visual, TTV Berbasis Usia, Konfirmasi Alergi/Hamil, Eskalasi IGD, Addendum Perawat |
| `DOKTER` | `dokter_umum` | `/dokter` | Workspace Dokter, SOAP Auto-Save, ICD-10/9, BHP, E-Resep + CDSS 5 Lapis, Sign & Lock RME, Addendum Dokter |
| `APOTEKER` | `apoteker_01` | `/farmasi` | Telaah 3 Aspek, Klarifikasi, Alokasi FEFO, Obat Siap/Etiket, Serah + KIE, Beli Luar/Parsial, Retur |
| `ADMIN_KFT` | `admin_kft` | `/master-klinis/kft/obat` | Master Zat Aktif/ATC/Alergi Silang, Obat/BHP, Aturan Dosis, Interaksi Obat (`verified_by_kft`), Batch Stok |
| `ADMIN_TARIF` | `admin_tarif` | `/master-klinis/tarif/layanan` | Master Tarif Layanan, ICD-10 & ICD-9-CM (INA-CBG/iDRG IM), Referensi TTV Berbasis Usia |

---

## Peta Modul & Endpoint Utama

| Modul | Halaman Web | Prefix API / Endpoint |
| :--- | :--- | :--- |
| **Admin & Laporan (Titik 1)** | `/admin/dashboard`, `/laporan`, `/admin/*` | `/api/admin/*`, `/api/laporan/*` |
| **Loket, Pasien & Display TV** | `/admisi`, `/pasien`, `/display-tv`, `/cetak/*` | `/api/loket/*` (termasuk `/api/loket/skrining-visual`), `/api/pasien/*`, `/api/display/{status,stream}` |
| **APM & Portal E-Pasien** | `/apm`, `/antrean-tiket`, `/e-pasien/*` | `/api/apm/*` (termasuk `/api/apm/skrining-visual`), `/api/portal/*`, `/api/e-pasien/tiket-aktif` |
| **Nurse Station (`PERAWAT`)** | `/perawat`, `/display-poli` | `/perawat/api/*`, `/api/display-poli/status` |
| **Doctor Workspace (`DOKTER`)** | `/dokter` | `/dokter/api/*` |
| **Farmasi & Cetak (`APOTEKER`)** | `/farmasi`, `/cetak/farmasi/etiket/{id}`, `/cetak/farmasi/salinan-resep/{id}` | `/farmasi/api/*` |
| **Master KFT & Tarif** | `/master-klinis/kft/*`, `/master-klinis/tarif/*` | `/master-klinis/kft/api/*`, `/master-klinis/tarif/api/*` |
| **Monitoring Klinis (`ADMIN`)** | `/admin/user-klinis-mapping`, `/admin/klinis-sla`, `/admin/kartu-stok`, `/admin/billing-staging`, `/admin/bridging-outbox` | `/api/admin/klinis-sla`, `/api/admin/kartu-stok`, `/api/admin/billing-staging`, `/api/admin/bridging-outbox` |
| **Stateless WS BPJS & Core JWT** | - | `/api/ws-bpjs/*`, `/api/v1/*` |

---

## Worker CLI & Suite Pengujian

Pastikan server lokal (`php spark serve --host localhost --port 8080`) berjalan saat mengeksekusi audit dan E2E.

```bash
# 1. Auto-Retry Worker untuk antrean PENDING BPJS/SATUSEHAT (Titik 1)
php spark bridging:retry --force

# 2. Worker Klinis Titik 2 (rilis kunci stok FEFO > 4 jam & dispatch FIFO bridging_outbox)
php spark klinis:worker

# 3. Verifikasi Skrining Visual & PPI (scoring, AccessPolicy, prioritas antrean, propagasi dokter, trigger anti-delete/lock)
php spark qa:skrining-visual

# 4. Audit Keamanan, Skema DB, Scanner Kode & Pentest OWASP (Titik 1 + Titik 2)
php spark qa:full-audit

# 5. Pengujian E2E Terpadu (gunakan --no-seed agar tidak men-truncate data uji Titik 2)
php spark qa:e2e-verify --no-seed

# 6. Load Test 100 Request Paralel pada 1 Slot Kuota Terakhir (Titik 1 - TC-01 / NFR-01)
php spark db:seed TestS5LoadSeeder
php scripts/test_tc01_concurrency.php <JADWAL_ID> <TANGGAL_HARI_INI> <FIRST_PASIEN_ID> 100 50
```

> **Peringatan `QaMasterScenarioSeeder`:** Menjalankan `php spark qa:e2e-verify` **tanpa** `--no-seed` akan melakukan `TRUNCATE ... CASCADE` pada 17 tabel Titik 1 dan ikut mengosongkan tabel Titik 2 yang berelasi. Jalankan kembali `php spark db:seed Titik2MasterS1Seeder` (dan `Titik2RealisticClinicalSeeder` jika digunakan) setelah reset penuh.

---

## Pembagian Tim Pengembang (Titik 1 & Titik 2)

- **Developer 1 - Core Engine, Concurrency, Security, CDSS, FEFO & Bridging Architect**
  - **Titik 1:** Skema 17 tabel PostgreSQL, Auth JWT/Session & `StrictSessionFilter`, `AuditTrailService`, `RegistrationService` (Row Locking), `VisitStateMachine`, `PatientMergeService`, `VClaimService`, `AntrolTaskService`, `SatuSehatService`, `BridgingRetryService`, dan Load Test TC-01.
  - **Titik 2:** Migrasi aditif 29 tabel klinis + `skrining_visual_awal` + `pg_trgm` + trigger immutability RME & *append-only*, RBAC 5 role baru + `user_klinis_mapping`, `NurseStationService`, `DoctorWorkspaceService`, `CdssEvaluationService` (5 lapis), `PharmacyDispensingService` (FEFO anti-deadlock + TTL 4 jam), `BridgingOutboxService` (FIFO AES-256-GCM), `VisualScreeningService`, serta suite QA (`qa:skrining-visual`, `qa:full-audit`, `qa:e2e-verify`).
- **Developer 2 - Master Data, Clinical Workspaces, Multi-Channel UI, Cetak & Reporting Engineer**
  - **Titik 1:** CRUD Master Data & Multi-Config, antarmuka E-Pasien, Kios APM 4-langkah, Loket Admisi & Display TV, Dashboard Riwayat/Laporan ber-pagination, serta template cetak Thermal & SEP A5.
  - **Titik 2:** CRUD Master KFT CDSS & Master Tarif/ICD IM, UI *Zero-Page-Reload* Nurse Station (`/perawat`), Single-Page Workspace Dokter (`/dokter`), Workspace Farmasi (`/farmasi`), cetak Etiket Obat & Salinan Resep, Dashboard SLA Klinis 4 segmen, Laporan Kartu Stok FEFO, Billing Staging Preview, Monitor Outbox, dan standar komponen UI lintas 9 role.
