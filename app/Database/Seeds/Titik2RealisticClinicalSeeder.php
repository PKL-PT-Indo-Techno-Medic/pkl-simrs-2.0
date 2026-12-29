<?php

namespace App\Database\Seeds;

use App\Services\BridgingOutboxService;
use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Seeder Data Klinis Realistis Titik 2 (Idempoten & Patuh Skema Aktual + qa:full-audit Layer 2).
 *
 * Catatan Validasi Data:
 * - Kode ICD-10, ICD-9-CM, ATC, nama generik, grup alergi silang, dan pola dosis/interaksi
 *   mengacu pada referensi standar (WHO ICD/ATC, pola PIO Nas BPOM/Fornas, BNF/Stockley).
 * - Kode KFA, nominal tarif, nomor batch, dan identitas/NIK pasien (340299...) bersifat
 *   simulasi lokal berformat realistis. Wajib diverifikasi KFT/Casemix sebelum produksi.
 */
class Titik2RealisticClinicalSeeder extends Seeder
{
    public function run(): void
    {
        $db    = $this->db;
        $tz    = new DateTimeZone('Asia/Jakarta');
        $now   = new DateTimeImmutable('now', $tz);
        $nowTs = $now->format('Y-m-d H:i:s');
        $today = $now->format('Y-m-d');
        $hash  = password_hash(
            'Password123!',
            defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT
        );

        $toBool = static fn (mixed $v): bool => is_bool($v)
            ? $v
            : in_array(strtolower(trim((string) $v)), ['t', 'true', '1', 'yes', 'on'], true);

        // =========================================================================
        // 1. ROLES, AKUN UJI (MULTI-DOKTER UNTUK ANTI-IDOR) & USER_KLINIS_MAPPING
        // =========================================================================
        $db->query("
            INSERT INTO roles (kode_role, nama_role, deskripsi) VALUES
                ('PERAWAT',     'Perawat Poliklinik',            'Asesmen awal TTV, skrining alergi, eskalasi IGD'),
                ('DOKTER',      'Dokter Poliklinik',             'Pemeriksaan SOAP, ICD-10/9, BHP, E-Prescribing'),
                ('APOTEKER',    'Apoteker Farmasi',              'Telaah resep, alokasi FEFO, penyerahan & retur'),
                ('ADMIN_KFT',   'Admin Komite Farmasi & Terapi', 'Pemilik data master zat aktif, ATC, dosis & interaksi'),
                ('ADMIN_TARIF', 'Admin Tarif & Casemix',         'Pengelola tarif layanan & master ICD INA-CBG/iDRG')
            ON CONFLICT (kode_role) DO NOTHING
        ");

        $accounts = [
            ['PERAWAT',     'perawat_01',  'Ns. Rina Kartika, S.Kep'],
            ['PERAWAT',     'perawat_02',  'Ns. Agus Setiawan, S.Kep'],
            ['DOKTER',      'dokter_01',   'dr. Hendra Wijaya, Sp.PD'],
            ['DOKTER',      'dokter_02',   'dr. Nabila Putri, Sp.A'],
            ['APOTEKER',    'apoteker_01', 'apt. Dewi Lestari, S.Farm'],
            ['APOTEKER',    'apoteker_02', 'apt. Fajar Nugroho, S.Farm'],
            ['ADMIN_KFT',   'kft_01',      'apt. Budi Hartono (KFT)'],
            ['ADMIN_TARIF', 'tarif_01',    'Siti Rahayu (Casemix)'],
        ];

        $userIds = [];
        foreach ($accounts as [$kodeRole, $username, $nama]) {
            $role = $db->table('roles')->where('kode_role', $kodeRole)->get()->getRowArray();
            if (! $role) {
                continue;
            }
            $db->query(
                "INSERT INTO users (role_id, username, password_hash, nama_lengkap, status_aktif)
                 VALUES (?, ?, ?, ?, TRUE)
                 ON CONFLICT (username) DO NOTHING",
                [(int) $role['id'], $username, $hash, $nama]
            );
            $u = $db->table('users')->where('username', $username)->get()->getRowArray();
            if ($u) {
                $userIds[$username] = (int) $u['id'];
            }
        }

        // Gunakan kuota_harian hari ini agar SIM-01..SIM-10 langsung muncul di Nurse Station, Dokter & SLA
        $todayKuotaRows = $db->query("
            SELECT k.id AS kuota_harian_id, j.poliklinik_id, j.dokter_id
            FROM kuota_harian k
            JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
            WHERE k.tgl_periksa = ?
            ORDER BY j.poliklinik_id ASC, k.id ASC
            LIMIT 10
        ", [$today])->getResultArray();

        $kuotaRows = $todayKuotaRows !== [] ? $todayKuotaRows : $db->query("
            SELECT k.id AS kuota_harian_id, j.poliklinik_id, j.dokter_id
            FROM kuota_harian k
            JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
            ORDER BY k.id ASC
            LIMIT 10
        ")->getResultArray();

        if (! empty($kuotaRows)) {
            $poli1 = (int) $kuotaRows[0]['poliklinik_id'];
            $dok1  = (int) $kuotaRows[0]['dokter_id'];
            $poli2 = $poli1;
            $dok2  = $dok1;
            foreach ($kuotaRows as $kr) {
                if ((int) $kr['dokter_id'] !== $dok1) {
                    $poli2 = (int) $kr['poliklinik_id'];
                    $dok2  = (int) $kr['dokter_id'];
                    break;
                }
            }
        } else {
            $polis   = $db->table('poliklinik')->where('status_aktif', true)->orderBy('id', 'ASC')->limit(2)->get()->getResultArray();
            $dokters = $db->table('dokter')->where('status_aktif', true)->orderBy('id', 'ASC')->limit(2)->get()->getResultArray();
            $poli1   = (int) ($polis[0]['id'] ?? 1);
            $poli2   = (int) ($polis[1]['id'] ?? $poli1);
            $dok1    = (int) ($dokters[0]['id'] ?? 1);
            $dok2    = (int) ($dokters[1]['id'] ?? $dok1);
        }
        $kftUserId = $userIds['kft_01'] ?? null;

        // Kolom aktual: user_klinis_mapping (user_id, poliklinik_id, dokter_id, depo_id, is_active, created_at, updated_at)
        $mappings = [
            [$userIds['perawat_01'] ?? null,  $poli1, null,  1],
            [$userIds['perawat_02'] ?? null,  $poli2, null,  1],
            [$userIds['dokter_01'] ?? null,   $poli1, $dok1, 1],
            [$userIds['dokter_02'] ?? null,   $poli2, $dok2, 1],
            [$userIds['apoteker_01'] ?? null, null,   null,  1],
            [$userIds['apoteker_02'] ?? null, null,   null,  1],
        ];
        foreach ($mappings as [$uid, $pid, $did, $depoId]) {
            if (! $uid) {
                continue;
            }
            $db->query(
                "INSERT INTO user_klinis_mapping (user_id, poliklinik_id, dokter_id, depo_id, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, TRUE, ?, ?)
                 ON CONFLICT (user_id) DO NOTHING",
                [$uid, $pid, $did, $depoId, $nowTs, $nowTs]
            );
        }

        // =========================================================================
        // 2. MASTER REFERENSI TTV BERBASIS USIA (0 s.d. 45.000 HARI)
        //    Kolom aktual memuat satuan NOT NULL.
        // =========================================================================
        $ttvMatrix = [
            ['SPO2',    0,     45000, 90.0, 95.0, 100.0, null,  '%'],
            ['SUHU',    0,     364,   35.5, 36.5, 37.5,  39.5,  'C'],
            ['SUHU',    365,   45000, 35.0, 36.1, 37.5,  40.0,  'C'],
            // Neonatus (0 - 28 hari)
            ['NADI',    0,     28,    90,   110,  160,   200,   'x/menit'],
            ['RR',      0,     28,    25,   30,   60,    70,    'x/menit'],
            ['SISTOL',  0,     28,    55,   65,   90,    110,   'mmHg'],
            ['DIASTOL', 0,     28,    30,   35,   60,    75,    'mmHg'],
            // Bayi (29 - 364 hari)
            ['NADI',    29,    364,   80,   100,  160,   190,   'x/menit'],
            ['RR',      29,    364,   20,   30,   50,    65,    'x/menit'],
            ['SISTOL',  29,    364,   65,   75,   100,   120,   'mmHg'],
            ['DIASTOL', 29,    364,   35,   45,   65,    80,    'mmHg'],
            // Balita (1 - 2 th)
            ['NADI',    365,   1094,  75,   90,   140,   175,   'x/menit'],
            ['RR',      365,   1094,  18,   22,   37,    50,    'x/menit'],
            ['SISTOL',  365,   1094,  70,   85,   105,   125,   'mmHg'],
            ['DIASTOL', 365,   1094,  38,   45,   68,    82,    'mmHg'],
            // Prasekolah (3 - 5 th)
            ['NADI',    1095,  2189,  65,   80,   125,   160,   'x/menit'],
            ['RR',      1095,  2189,  16,   20,   28,    40,    'x/menit'],
            ['SISTOL',  1095,  2189,  75,   90,   110,   130,   'mmHg'],
            ['DIASTOL', 1095,  2189,  40,   50,   72,    85,    'mmHg'],
            // Anak Usia Sekolah (6 - 11 th)
            ['NADI',    2190,  4379,  60,   75,   115,   150,   'x/menit'],
            ['RR',      2190,  4379,  14,   18,   25,    35,    'x/menit'],
            ['SISTOL',  2190,  4379,  78,   95,   120,   145,   'mmHg'],
            ['DIASTOL', 2190,  4379,  45,   55,   78,    95,    'mmHg'],
            // Remaja & Dewasa (12 - 59 th)
            ['NADI',    4380,  21899, 45,   60,   100,   140,   'x/menit'],
            ['RR',      4380,  21899, 10,   12,   20,    30,    'x/menit'],
            ['SISTOL',  4380,  21899, 80,   90,   139,   180,   'mmHg'],
            ['DIASTOL', 4380,  21899, 50,   60,   89,    120,   'mmHg'],
            // Lansia (>= 60 th)
            ['NADI',    21900, 45000, 45,   58,   100,   135,   'x/menit'],
            ['RR',      21900, 45000, 10,   12,   22,    30,    'x/menit'],
            ['SISTOL',  21900, 45000, 80,   95,   145,   180,   'mmHg'],
            ['DIASTOL', 21900, 45000, 50,   60,   90,    120,   'mmHg'],
        ];
        foreach ($ttvMatrix as [$param, $minH, $maxH, $kR, $nMin, $nMax, $kT, $satuan]) {
            $exists = $db->table('master_referensi_ttv')
                ->where('parameter', $param)
                ->where('usia_min_hari', $minH)
                ->where('usia_max_hari', $maxH)
                ->countAllResults();
            if ($exists === 0) {
                $db->table('master_referensi_ttv')->insert([
                    'parameter'     => $param,
                    'usia_min_hari' => $minH,
                    'usia_max_hari' => $maxH,
                    'kritis_rendah' => $kR,
                    'normal_min'    => $nMin,
                    'normal_max'    => $nMax,
                    'kritis_tinggi' => $kT,
                    'satuan'        => $satuan,
                    'status_aktif'  => true,
                ]);
            }
        }

        // =========================================================================
        // 3. MASTER ICD-10 (WHO + INDONESIA MODIFICATION / iDRG)
        // =========================================================================
        $icd10List = [
            ['J06.9',  'ICD10_2010', false, 'Acute upper respiratory infection, unspecified', 'Infeksi saluran pernapasan atas akut (ISPA)'],
            ['J00',    'ICD10_2010', false, 'Acute nasopharyngitis [common cold]', 'Nasofaringitis akut (common cold / pilek)'],
            ['J02.9',  'ICD10_2010', false, 'Acute pharyngitis, unspecified', 'Faringitis akut'],
            ['J03.9',  'ICD10_2010', false, 'Acute tonsillitis, unspecified', 'Tonsilitis akut'],
            ['J20.9',  'ICD10_2010', false, 'Acute bronchitis, unspecified', 'Bronkitis akut'],
            ['J18.9',  'ICD10_2010', false, 'Pneumonia, unspecified', 'Pneumonia tidak spesifik'],
            ['J45.9',  'ICD10_2010', false, 'Asthma, unspecified', 'Asma bronkial'],
            ['J44.9',  'ICD10_2010', false, 'Chronic obstructive pulmonary disease, unspecified', 'Penyakit paru obstruktif kronis (PPOK)'],
            ['J30.4',  'ICD10_2010', false, 'Allergic rhinitis, unspecified', 'Rinitis alergi'],
            ['A15.0',  'ICD10_2010', false, 'Tuberculosis of lung, confirmed by sputum microscopy', 'Tuberkulosis paru BTA positif'],
            ['I10',    'ICD10_2010', false, 'Essential (primary) hypertension', 'Hipertensi esensial primer'],
            ['I11.9',  'ICD10_2010', false, 'Hypertensive heart disease without heart failure', 'Penyakit jantung hipertensi tanpa gagal jantung'],
            ['I25.1',  'ICD10_2010', false, 'Atherosclerotic heart disease', 'Penyakit jantung koroner aterosklerotik'],
            ['I48.9',  'ICD10_2010', false, 'Atrial fibrillation and atrial flutter, unspecified', 'Fibrilasi atrium (AF)'],
            ['I50.9',  'ICD10_2010', false, 'Heart failure, unspecified', 'Gagal jantung'],
            ['E11.9',  'ICD10_2010', false, 'Type 2 diabetes mellitus without complications', 'Diabetes melitus tipe 2 tanpa komplikasi'],
            ['E11.9',  'ICD10_IM',   true,  'Type 2 diabetes mellitus without complications (IM)', 'Diabetes melitus tipe 2 tanpa komplikasi (IM/iDRG)'],
            ['E11.65', 'ICD10_IM',   true,  'Type 2 diabetes mellitus with hyperglycemia (IM)', 'Diabetes melitus tipe 2 dengan hiperglikemia (IM/iDRG)'],
            ['E78.5',  'ICD10_2010', false, 'Hyperlipidaemia, unspecified', 'Dislipidemia / hiperlipidemia'],
            ['A09',    'ICD10_2010', false, 'Infectious gastroenteritis and colitis, unspecified', 'Gastroenteritis akut / diare infeksi'],
            ['K29.7',  'ICD10_2010', false, 'Gastritis, unspecified', 'Gastritis akut/kronis'],
            ['K30',    'ICD10_2010', false, 'Functional dyspepsia', 'Dispepsia fungsional'],
            ['K21.9',  'ICD10_2010', false, 'Gastro-oesophageal reflux disease without oesophagitis', 'GERD tanpa esofagitis'],
            ['A01.0',  'ICD10_2010', false, 'Typhoid fever', 'Demam tifoid'],
            ['A90',    'ICD10_2010', false, 'Dengue fever [classical dengue]', 'Demam dengue'],
            ['A91',    'ICD10_2010', false, 'Dengue haemorrhagic fever', 'Demam berdarah dengue (DBD)'],
            ['G43.9',  'ICD10_2010', false, 'Migraine, unspecified', 'Migrain'],
            ['R51',    'ICD10_2010', false, 'Headache', 'Sefalgia / nyeri kepala'],
            ['R50.9',  'ICD10_2010', false, 'Fever, unspecified', 'Febris / demam belum jelas'],
            ['R05',    'ICD10_2010', false, 'Cough', 'Batuk'],
            ['R06.0',  'ICD10_2010', false, 'Dyspnoea', 'Sesak napas / dispnea'],
            ['M54.5',  'ICD10_2010', false, 'Low back pain', 'Nyeri punggung bawah (LBP)'],
            ['M10.9',  'ICD10_2010', false, 'Gout, unspecified', 'Gout artritis / asam urat'],
            ['M17.9',  'ICD10_2010', false, 'Gonarthrosis, unspecified', 'Osteoartritis lutut'],
            ['L20.9',  'ICD10_2010', false, 'Atopic dermatitis, unspecified', 'Dermatitis atopik'],
            ['L50.9',  'ICD10_2010', false, 'Urticaria, unspecified', 'Urtikaria / biduran'],
            ['H66.9',  'ICD10_2010', false, 'Otitis media, unspecified', 'Otitis media akut'],
            ['H10.9',  'ICD10_2010', false, 'Conjunctivitis, unspecified', 'Konjungtivitis'],
            ['N39.0',  'ICD10_2010', false, 'Urinary tract infection, site not specified', 'Infeksi saluran kemih (ISK)'],
            ['Z34.9',  'ICD10_2010', false, 'Supervision of normal pregnancy, unspecified', 'Kontrol kehamilan normal (ANC)'],
            ['Z09.8',  'ICD10_2010', false, 'Follow-up examination after other treatment', 'Kontrol ulang pasca pengobatan'],
            ['K02.9',  'ICD10_2010', false, 'Dental caries, unspecified', 'Karies gigi'],
        ];
        foreach ($icd10List as [$kode, $versi, $isIm, $en, $id]) {
            $db->query(
                "INSERT INTO master_icd10 (kode_icd10, versi_kode, is_im, nama_en, nama_id, is_active)
                 VALUES (?, ?, ?, ?, ?, TRUE)
                 ON CONFLICT (kode_icd10, versi_kode) DO NOTHING",
                [$kode, $versi, $isIm ? 'true' : 'false', $en, $id]
            );
        }
        if ($db->DBDriver === 'Postgre') {
            $db->query("UPDATE master_icd10 SET search_vector = to_tsvector('simple', coalesce(kode_icd10,'') || ' ' || coalesce(nama_en,'') || ' ' || coalesce(nama_id,'')) WHERE search_vector IS NULL");
        }

        // =========================================================================
        // 4. MASTER ICD-9-CM (KLASIFIKASI PROSEDUR, TANPA TARIF)
        // =========================================================================
        $icd9List = [
            ['89.03', 'ICD9_2010', false, 'Interview and evaluation, described as comprehensive'],
            ['89.02', 'ICD9_2010', false, 'Interview and evaluation, described as limited'],
            ['89.52', 'ICD9_2010', false, 'Electrocardiogram (EKG 12 sadapan)'],
            ['93.94', 'ICD9_2010', false, 'Respiratory medication administered by nebulizer'],
            ['96.59', 'ICD9_2010', false, 'Other irrigation of wound / perawatan luka'],
            ['86.22', 'ICD9_2010', false, 'Excisional debridement of wound, infection, or burn'],
            ['86.59', 'ICD9_2010', false, 'Closure of skin and subcutaneous tissue (jahit luka)'],
            ['97.89', 'ICD9_2010', false, 'Removal of other therapeutic device (angkat jahitan)'],
            ['96.52', 'ICD9_2010', false, 'Irrigation of ear (ekstraksi serumen / irigasi telinga)'],
            ['99.29', 'ICD9_2010', false, 'Injection or infusion of other therapeutic substance'],
            ['99.21', 'ICD9_2010', false, 'Injection of antibiotic'],
            ['99.18', 'ICD9_2010', false, 'Injection or infusion of electrolytes'],
            ['90.59', 'ICD9_2010', false, 'Microscopic examination of blood (pengambilan sampel darah)'],
            ['87.44', 'ICD9_2010', false, 'Routine chest x-ray (foto toraks)'],
            ['99.55', 'ICD9_2010', false, 'Prophylactic administration of vaccine'],
            ['89.7',  'ICD9_2010', false, 'General physical examination'],
        ];
        foreach ($icd9List as [$kode, $versi, $isIm, $desc]) {
            $db->query(
                "INSERT INTO master_icd9cm (kode_icd9, versi_kode, is_im, deskripsi, is_active)
                 VALUES (?, ?, ?, ?, TRUE)
                 ON CONFLICT (kode_icd9, versi_kode) DO NOTHING",
                [$kode, $versi, $isIm ? 'true' : 'false', $desc]
            );
        }
        if ($db->DBDriver === 'Postgre') {
            $db->query("UPDATE master_icd9cm SET search_vector = to_tsvector('simple', coalesce(kode_icd9,'') || ' ' || coalesce(deskripsi,'')) WHERE search_vector IS NULL");
        }

        $getIcd9Id = static function (string $kode) use ($db): ?int {
            $r = $db->table('master_icd9cm')->where('kode_icd9', $kode)->get()->getRowArray();

            return $r ? (int) $r['icd9_id'] : null;
        };
        $getIcd10 = static fn (string $kode, string $versi = 'ICD10_2010') => $db->table('master_icd10')->where('kode_icd10', $kode)->where('versi_kode', $versi)->get()->getRowArray()['icd10_id'] ?? null;

        // =========================================================================
        // 5. MASTER TARIF LAYANAN (Kolom aktual: kode_icd9_ref, kelas_rawat, tarif_total, berlaku_mulai, is_active)
        // =========================================================================
        $tarifList = [
            ['KONSUL-UMUM-UMUM',   'Jasa Konsultasi Dokter Umum (Umum)',        'JASA_KONSUL', '89.03', 'UMUM',     25000, 50000],
            ['KONSUL-UMUM-BPJS',   'Jasa Konsultasi Dokter Umum (BPJS)',        'JASA_KONSUL', '89.03', 'BPJS',     20000, 40000],
            ['KONSUL-UMUM-ASR',    'Jasa Konsultasi Dokter Umum (Asuransi)',    'JASA_KONSUL', '89.03', 'ASURANSI', 35000, 65000],
            ['KONSUL-SPES-UMUM',   'Jasa Konsultasi Dokter Spesialis (Umum)',   'JASA_KONSUL', '89.03', 'UMUM',     45000, 105000],
            ['KONSUL-SPES-BPJS',   'Jasa Konsultasi Dokter Spesialis (BPJS)',   'JASA_KONSUL', '89.03', 'BPJS',     35000, 80000],
            ['TIND-NEBU-UMUM',     'Tindakan Nebulizer Rawat Jalan (Umum)',     'TINDAKAN',    '93.94', 'UMUM',     30000, 35000],
            ['TIND-NEBU-BPJS',     'Tindakan Nebulizer Rawat Jalan (BPJS)',     'TINDAKAN',    '93.94', 'BPJS',     25000, 25000],
            ['TIND-EKG-UMUM',      'Pemeriksaan EKG 12 Sadapan (Umum)',         'TINDAKAN',    '89.52', 'UMUM',     45000, 30000],
            ['TIND-EKG-BPJS',      'Pemeriksaan EKG 12 Sadapan (BPJS)',         'TINDAKAN',    '89.52', 'BPJS',     35000, 25000],
            ['TIND-LUKA-KCL-UMUM', 'Perawatan Luka Kecil < 5 cm (Umum)',        'TINDAKAN',    '96.59', 'UMUM',     25000, 35000],
            ['TIND-JAHIT-UMUM',    'Hecting / Jahit Luka 1-5 Simpul (Umum)',    'TINDAKAN',    '86.59', 'UMUM',     40000, 80000],
            ['TIND-AFFH-UMUM',     'Angkat Jahitan / Aff Hecting (Umum)',       'TINDAKAN',    '97.89', 'UMUM',     15000, 25000],
            ['TIND-SERUMEN-UMUM',  'Irigasi Telinga / Ekstraksi Serumen',       'TINDAKAN',    '96.52', 'UMUM',     20000, 40000],
            ['TIND-INJ-UMUM',      'Tindakan Injeksi IM / IV Poli (Umum)',      'TINDAKAN',    '99.29', 'UMUM',     10000, 15000],
            ['BHP-SPUIT-3CC',      'Spuit Disposable 3 cc',                     'BHP',         null,    'UMUM',     5000,  0],
            ['BHP-SPUIT-5CC',      'Spuit Disposable 5 cc',                     'BHP',         null,    'UMUM',     6000,  0],
            ['BHP-KASA-STERIL',    'Kasa Steril 16x16 cm (Box Kecil)',          'BHP',         null,    'UMUM',     8000,  0],
            ['BHP-MASK-NEBU',      'Masker Nebulizer Dewasa/Anak',              'BHP',         null,    'UMUM',     28000, 0],
            ['BHP-ALK-SWAB',       'Alcohol Swab 70% (Pack 10 pcs)',            'BHP',         null,    'UMUM',     5000,  0],
            ['BHP-HANDSCOON',      'Sarung Tangan Nitril Pemeriksaan (Pasang)', 'BHP',         null,    'UMUM',     4000,  0],
            ['BHP-HYPAFIX',        'Plester Hypafix 10 cm',                     'BHP',         null,    'UMUM',     7500,  0],
        ];
        foreach ($tarifList as [$kode, $nama, $kat, $icd9Kode, $penjamin, $jrs, $jmed]) {
            $total = $jrs + $jmed;
            $db->query(
                "INSERT INTO master_tarif_layanan (
                    kode_layanan, nama_layanan, kategori, kode_icd9_ref, jenis_penjamin,
                    kelas_rawat, tarif_jasa_rs, tarif_jasa_medis, tarif_total, berlaku_mulai, is_active
                 ) VALUES (?, ?, ?, ?, ?, 'RAWAT_JALAN', ?, ?, ?, ?, TRUE)
                 ON CONFLICT (kode_layanan) DO NOTHING",
                [$kode, $nama, $kat, $icd9Kode, $penjamin, $jrs, $jmed, $total, $today]
            );
        }

        // =========================================================================
        // 6. MASTER ZAT AKTIF (WHO ATC, ALERGI SILANG & KATEGORI HAMIL/MENYUSUI)
        //    Kolom aktual: verified_by_kft BOOLEAN, verified_by_user_id BIGINT
        // =========================================================================
        $zatList = [
            ['Amoxicillin',                'J01CA04', 'BETA_LAKTAM_PENISILIN',    'AMAN_B',            'AMAN',           true],
            ['Ampicillin',                 'J01CA01', 'BETA_LAKTAM_PENISILIN',    'AMAN_B',            'AMAN',           true],
            ['Penicillin V',               'J01CE02', 'BETA_LAKTAM_PENISILIN',    'AMAN_B',            'AMAN',           true],
            ['Asam Klavulanat',            'J01CR02', 'BETA_LAKTAM_PENISILIN',    'AMAN_B',            'AMAN',           true],
            ['Cefixime',                   'J01DD08', 'BETA_LAKTAM_SEFALOSPORIN', 'AMAN_B',            'AMAN',           true],
            ['Cefadroxil',                 'J01DB05', 'BETA_LAKTAM_SEFALOSPORIN', 'AMAN_B',            'AMAN',           true],
            ['Azithromycin',               'J01FA10', 'MAKROLIDA',                'AMAN_B',            'HATI_HATI',      true],
            ['Ciprofloxacin',              'J01MA02', 'FLUOROKUINOLON',           'KONTRAINDIKASI_C',  'HATI_HATI',      true],
            ['Sulfamethoxazole',           'J01EC01', 'SULFONAMIDA',              'KONTRAINDIKASI_T3', 'HATI_HATI',      true],
            ['Trimethoprim',               'J01EA01', 'DIAMINOPIRIMIDIN',         'KONTRAINDIKASI_T1', 'HATI_HATI',      true],
            ['Paracetamol',                'N02BE01', 'PARA_AMINOFENOL',          'AMAN_B',            'AMAN',           true],
            ['Ibuprofen',                  'M01AE01', 'NSAID',                    'KONTRAINDIKASI_T3', 'AMAN',           true],
            ['Asam Mefenamat',             'M01AG01', 'NSAID',                    'KONTRAINDIKASI_T3', 'HATI_HATI',      true],
            ['Natrium Diklofenak',         'M01AB05', 'NSAID',                    'KONTRAINDIKASI_T3', 'HATI_HATI',      true],
            ['Ketorolac',                  'M01AB15', 'NSAID',                    'KONTRAINDIKASI_T3', 'HATI_HATI',      true],
            ['Asam Asetilsalisilat',       'B01AC06', 'NSAID',                    'KONTRAINDIKASI_D',  'HATI_HATI',      true],
            ['Dexamethasone',              'H02AB02', 'KORTIKOSTEROID',           'HATI_HATI_C',       'HATI_HATI',      true],
            ['Methylprednisolone',         'H02AB04', 'KORTIKOSTEROID',           'HATI_HATI_C',       'HATI_HATI',      true],
            ['Cetirizine',                 'R06AE07', 'ANTIHISTAMIN_H1',          'AMAN_B',            'HATI_HATI',      true],
            ['Chlorpheniramine Maleat',    'R06AB04', 'ANTIHISTAMIN_H1',          'AMAN_B',            'HATI_HATI',      true],
            ['Omeprazole',                 'A02BC01', 'PPI',                      'HATI_HATI_C',       'HATI_HATI',      true],
            ['Lansoprazole',               'A02BC03', 'PPI',                      'AMAN_B',            'HATI_HATI',      true],
            ['Domperidone',                'A03FA03', 'PROKINETIK',               'HATI_HATI_C',       'HATI_HATI',      true],
            ['Ondansetron',                'A04AA01', 'ANTAGONIS_5HT3',           'AMAN_B',            'HATI_HATI',      true],
            ['Amlodipine',                 'C08CA01', 'CCB',                      'HATI_HATI_C',       'HATI_HATI',      true],
            ['Captopril',                  'C09AA01', 'ACE_INHIBITOR',            'KONTRAINDIKASI_D',  'HATI_HATI',      true],
            ['Furosemide',                 'C03CA01', 'SULFONAMIDA',              'HATI_HATI_C',       'HATI_HATI',      true],
            ['Metformin',                  'A10BA02', 'BIGUANID',                 'AMAN_B',            'AMAN',           true],
            ['Glimepiride',                'A10BB12', 'SULFONAMIDA',              'HATI_HATI_C',       'HATI_HATI',      true],
            ['Simvastatin',                'C10AA01', 'STATIN',                   'KONTRAINDIKASI_X',  'KONTRAINDIKASI', true],
            ['Warfarin',                   'B01AA03', 'KUMARIN',                  'KONTRAINDIKASI_X',  'HATI_HATI',      true],
            ['Clopidogrel',                'B01AC04', 'TIENOPIRIDIN',             'AMAN_B',            'HATI_HATI',      true],
            ['Salbutamol',                 'R03AC02', 'BETA2_AGONIS',             'HATI_HATI_C',       'AMAN',           true],
            ['Ambroxol',                   'R05CB06', 'MUKOLITIK',                'HATI_HATI_C',       'HATI_HATI',      true],
            // Sengaja belum diverifikasi KFT untuk uji fail-transparent "TIDAK DIPERIKSA"
            ['Ekstrak Phyllanthus niruri', 'A11XX99', null,                       null,                null,             false],
        ];
        foreach ($zatList as [$nama, $atc, $silang, $hamil, $susui, $verif]) {
            $db->query(
                "INSERT INTO master_zat_aktif (
                    nama_zat, kode_atc, kelompok_alergi_silang, kategori_hamil, kategori_menyusui,
                    verified_by_kft, verified_by_user_id, updated_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON CONFLICT (nama_zat) DO NOTHING",
                [$nama, $atc, $silang, $hamil, $susui, $verif ? 'true' : 'false', $verif ? $kftUserId : null, $nowTs]
            );
        }
        $getZat = static fn (string $nm) => $db->table('master_zat_aktif')->where('nama_zat', $nm)->get()->getRowArray()['zat_aktif_id'] ?? null;

        // =========================================================================
        // 7. MASTER OBAT (FORNAS + NON-FORNAS) & BHP + KOMPOSISI RELASIONAL
        //    Reuse row eksisting dari Titik2MasterS1Seeder bila kode_kfa legacy cocok
        //    agar tidak menggandakan item seperti Paracetamol/Amoxicillin 500 mg.
        // =========================================================================
        $legacyKfaMap = [
            'Amoxicillin 500 mg Kaplet'   => 'KFA-AMX-500',
            'Paracetamol 500 mg Tablet'   => 'KFA-PCT-500',
            'Ibuprofen 400 mg Tablet'     => 'KFA-IBU-400',
            'Amlodipine 5 mg Tablet'      => 'KFA-AML-5',
            'Metformin 500 mg Tablet'     => 'KFA-MET-500',
            'Spuit Disposable 3 cc'       => 'KFA-BHP-SP3',
            'Kasa Steril 16x16 cm'        => 'KFA-BHP-KASA',
        ];

        $obatList = [
            ['OBAT', '93001001', 'Amoxicillin 500 mg Kaplet',        'Amoxsan 500',       'Kaplet', '500 mg',     'Tablet', true,  'Maks 30 tablet/resep',                  1200,  [['Amoxicillin', 500, 'mg']]],
            ['OBAT', '93001002', 'Ampicillin 500 mg Kaplet',         'Sanpicillin 500',   'Kaplet', '500 mg',     'Tablet', true,  null,                                    1100,  [['Ampicillin', 500, 'mg']]],
            ['OBAT', '93001003', 'Co-Amoxiclav 625 mg Kaplet',       'Claneksi 625',      'Kaplet', '500/125 mg', 'Tablet', true,  'Infeksi bakteri resisten beta-laktam',  6500,  [['Amoxicillin', 500, 'mg'], ['Asam Klavulanat', 125, 'mg']]],
            ['OBAT', '93001004', 'Cefixime 200 mg Kapsul',           'Cefspan 200',       'Kapsul', '200 mg',     'Kapsul', true,  'Hanya bila alergi penisilin / lini 2',  4500,  [['Cefixime', 200, 'mg']]],
            ['OBAT', '93001005', 'Cefadroxil 500 mg Kapsul',         'Cefat 500',         'Kapsul', '500 mg',     'Kapsul', true,  null,                                    2200,  [['Cefadroxil', 500, 'mg']]],
            ['OBAT', '93001006', 'Azithromycin 500 mg Tablet',       'Zithromax 500',     'Tablet', '500 mg',     'Tablet', true,  'Maks 3-5 tablet/kasus',                 7500,  [['Azithromycin', 500, 'mg']]],
            ['OBAT', '93001007', 'Ciprofloxacin 500 mg Tablet',      'Baquinor 500',      'Tablet', '500 mg',     'Tablet', true,  'Tidak untuk anak/hamil',                1800,  [['Ciprofloxacin', 500, 'mg']]],
            ['OBAT', '93001008', 'Cotrimoxazole 480 mg Tablet',      'Bactrim 480',       'Tablet', '400/80 mg',  'Tablet', true,  null,                                    700,   [['Sulfamethoxazole', 400, 'mg'], ['Trimethoprim', 80, 'mg']]],
            ['OBAT', '93001009', 'Paracetamol 500 mg Tablet',        'Sanmol 500',        'Tablet', '500 mg',     'Tablet', true,  null,                                    500,   [['Paracetamol', 500, 'mg']]],
            ['OBAT', '93001010', 'Paracetamol 120 mg/5 mL Sirup',    'Sanmol Sirup',      'Sirup',  '120 mg/5mL', 'Botol',  true,  'Pediatri 60 mL',                        18000, [['Paracetamol', 120, 'mg']]],
            ['OBAT', '93001011', 'Ibuprofen 400 mg Tablet',          'Proris 400',        'Tablet', '400 mg',     'Tablet', true,  null,                                    900,   [['Ibuprofen', 400, 'mg']]],
            ['OBAT', '93001012', 'Asam Mefenamat 500 mg Kaplet',     'Ponstan 500',       'Kaplet', '500 mg',     'Tablet', true,  'Maks 15 kaplet/kasus nyeri akut',       1000,  [['Asam Mefenamat', 500, 'mg']]],
            ['OBAT', '93001013', 'Natrium Diklofenak 50 mg Tablet',  'Voltaren 50',       'Tablet', '50 mg',      'Tablet', true,  'Maks 30 tablet/bulan',                  1300,  [['Natrium Diklofenak', 50, 'mg']]],
            ['OBAT', '93001014', 'Ketorolac 10 mg Tablet',           'Torasic 10',        'Tablet', '10 mg',      'Tablet', false, 'Non-Fornas oral; jangka pendek <=5h',   4200,  [['Ketorolac', 10, 'mg']]],
            ['OBAT', '93001015', 'Aspirin 80 mg Tablet Salut',       'Miniaspi 80',       'Tablet', '80 mg',      'Tablet', true,  'Antiplatelet kronis',                   600,   [['Asam Asetilsalisilat', 80, 'mg']]],
            ['OBAT', '93001016', 'Dexamethasone 0.5 mg Tablet',      'Kalmethasone 0.5',  'Tablet', '0.5 mg',     'Tablet', true,  null,                                    400,   [['Dexamethasone', 0.5, 'mg']]],
            ['OBAT', '93001017', 'Methylprednisolone 4 mg Tablet',   'Lameson 4',         'Tablet', '4 mg',       'Tablet', true,  null,                                    1500,  [['Methylprednisolone', 4, 'mg']]],
            ['OBAT', '93001018', 'Cetirizine 10 mg Tablet',          'Incidal 10',        'Tablet', '10 mg',      'Tablet', true,  null,                                    800,   [['Cetirizine', 10, 'mg']]],
            ['OBAT', '93001019', 'CTM 4 mg Tablet',                  'Alleron 4',         'Tablet', '4 mg',       'Tablet', true,  null,                                    300,   [['Chlorpheniramine Maleat', 4, 'mg']]],
            ['OBAT', '93001020', 'Omeprazole 20 mg Kapsul',          'OMZ 20',            'Kapsul', '20 mg',      'Kapsul', true,  'Maks 30 kapsul/bulan',                  1400,  [['Omeprazole', 20, 'mg']]],
            ['OBAT', '93001021', 'Lansoprazole 30 mg Kapsul',        'Laz 30',            'Kapsul', '30 mg',      'Kapsul', true,  'Hanya untuk GERD/ulkus refrakter',      2600,  [['Lansoprazole', 30, 'mg']]],
            ['OBAT', '93001022', 'Domperidone 10 mg Tablet',         'Vometa 10',         'Tablet', '10 mg',      'Tablet', true,  'Maks 30 mg/hari',                       1100,  [['Domperidone', 10, 'mg']]],
            ['OBAT', '93001023', 'Ondansetron 4 mg Tablet',          'Vomceran 4',        'Tablet', '4 mg',       'Tablet', true,  'Cek risiko QT prolongation',            2800,  [['Ondansetron', 4, 'mg']]],
            ['OBAT', '93001024', 'Amlodipine 5 mg Tablet',           'Norvask 5',         'Tablet', '5 mg',       'Tablet', true,  'PRB 30 tablet/bulan',                   1000,  [['Amlodipine', 5, 'mg']]],
            ['OBAT', '93001025', 'Captopril 25 mg Tablet',           'Farmoten 25',       'Tablet', '25 mg',      'Tablet', true,  'PRB hipertensi/gagal jantung',          600,   [['Captopril', 25, 'mg']]],
            ['OBAT', '93001026', 'Furosemide 40 mg Tablet',          'Lasix 40',          'Tablet', '40 mg',      'Tablet', true,  null,                                    700,   [['Furosemide', 40, 'mg']]],
            ['OBAT', '93001027', 'Metformin 500 mg Tablet',          'Glucophage 500',    'Tablet', '500 mg',     'Tablet', true,  'PRB 90 tablet/bulan',                   800,   [['Metformin', 500, 'mg']]],
            ['OBAT', '93001028', 'Glimepiride 2 mg Tablet',          'Amaryl 2',          'Tablet', '2 mg',       'Tablet', true,  'PRB 30 tablet/bulan',                   1600,  [['Glimepiride', 2, 'mg']]],
            ['OBAT', '93001029', 'Simvastatin 20 mg Tablet',         'Zocor 20',          'Tablet', '20 mg',      'Tablet', true,  'Diminum malam hari',                    1200,  [['Simvastatin', 20, 'mg']]],
            ['OBAT', '93001030', 'Warfarin 2 mg Tablet',             'Simarc 2',          'Tablet', '2 mg',       'Tablet', true,  'Wajib pantau INR rutin',                2500,  [['Warfarin', 2, 'mg']]],
            ['OBAT', '93001031', 'Clopidogrel 75 mg Tablet',         'Plavix 75',         'Tablet', '75 mg',      'Tablet', true,  'PRB kardiovaskular',                    3500,  [['Clopidogrel', 75, 'mg']]],
            ['OBAT', '93001032', 'Salbutamol 4 mg Tablet',           'Ventolin Oral',     'Tablet', '4 mg',       'Tablet', true,  null,                                    700,   [['Salbutamol', 4, 'mg']]],
            ['OBAT', '93001033', 'Ambroxol 30 mg Tablet',            'Mucopect 30',       'Tablet', '30 mg',      'Tablet', true,  null,                                    600,   [['Ambroxol', 30, 'mg']]],
            // Obat uji Non-Fornas tanpa data master dosis KFT -> memicu kuning "TIDAK DIPERIKSA"
            ['OBAT', '93001099', 'Imunomodulator Meniran 50 mg',     'Stimuno Uji',       'Kapsul', '50 mg',      'Kapsul', false, 'Suplemen non-Fornas (belum dikaji KFT)', 3200, [['Ekstrak Phyllanthus niruri', 50, 'mg']]],
            // Item BHP (Opsi A - terhubung kunjungan_bhp & obat_stok_batch)
            ['BHP',  null,       'Spuit Disposable 3 cc',            'OneMed 3cc',        'Alkes',  '3 cc',       'Pcs',    false, null,                                    5000,  []],
            ['BHP',  null,       'Spuit Disposable 5 cc',            'OneMed 5cc',        'Alkes',  '5 cc',       'Pcs',    false, null,                                    6000,  []],
            ['BHP',  null,       'Kasa Steril 16x16 cm',             'OneMed Kasa',       'Alkes',  '16x16 cm',   'Box',    false, null,                                    8000,  []],
            ['BHP',  null,       'Masker Nebulizer Dewasa',          'Onemed Nebu Dws',   'Alkes',  'Dewasa',     'Pcs',    false, null,                                    28000, []],
            ['BHP',  null,       'Alcohol Swab 70%',                 'OneMed Swab',       'Alkes',  '70%',        'Pack',   false, null,                                    5000,  []],
            ['BHP',  null,       'Sarung Tangan Nitril',             'Sensi Nitril',      'Alkes',  'M',          'Pasang', false, null,                                    4000,  []],
            ['BHP',  null,       'Plester Hypafix 10 cm',            'Hypafix 10',        'Alkes',  '10 cm',      'Roll',   false, null,                                    7500,  []],
        ];

        $obatIds = [];
        foreach ($obatList as [$kat, $kfa, $gen, $dag, $sediaan, $kek, $sat, $fornas, $restriksi, $harga, $komp]) {
            $existing = null;
            if (isset($legacyKfaMap[$gen])) {
                $existing = $db->table('master_obat')->where('kode_kfa', $legacyKfaMap[$gen])->get()->getRowArray();
            }
            if (! $existing && $kfa !== null) {
                $existing = $db->table('master_obat')->where('kode_kfa', $kfa)->get()->getRowArray();
            }
            if (! $existing) {
                $existing = $db->table('master_obat')->where('nama_generik', $gen)->get()->getRowArray();
            }

            if (! $existing) {
                $db->query(
                    "INSERT INTO master_obat (
                        kategori_item, kode_kfa, nama_generik, nama_dagang, bentuk_sediaan, kekuatan,
                        satuan, is_fornas, restriksi_fornas, harga_jual, is_active
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE)",
                    [$kat, $kfa, $gen, $dag, $sediaan, $kek, $sat, $fornas ? 'true' : 'false', $restriksi, $harga]
                );
                $oid = (int) $db->insertID();
            } else {
                $oid = (int) $existing['obat_id'];
            }
            $obatIds[$gen] = $oid;

            foreach ($komp as [$zatNama, $kadar, $unit]) {
                $zid = $getZat($zatNama);
                if ($zid) {
                    $db->query(
                        "INSERT INTO obat_zat_aktif (obat_id, zat_aktif_id, kadar_per_satuan, satuan_kadar)
                         VALUES (?, ?, ?, ?)
                         ON CONFLICT (obat_id, zat_aktif_id) DO NOTHING",
                        [$oid, $zid, $kadar, $unit]
                    );
                }
            }
        }

        // =========================================================================
        // 8. MASTER ATURAN DOSIS (PEDIATRI & DEWASA) - Kolom aktual verified_by_kft BOOLEAN
        // =========================================================================
        $dosisRules = [
            ['Paracetamol',             0,     4379,  3,  60,  40,   60,   2000, 'PIO Nas Kemenkes (Pediatri)'],
            ['Paracetamol',             4380,  45000, 30, 200, null, 60,   4000, 'PIO Nas Kemenkes (Dewasa)'],
            ['Amoxicillin',             0,     4379,  3,  60,  25,   90,   1500, 'IDAI / PIO Nas (Pediatri)'],
            ['Amoxicillin',             4380,  45000, 30, 200, null, 90,   3000, 'PIO Nas Kemenkes (Dewasa)'],
            ['Ampicillin',              4380,  45000, 30, 200, null, 100,  4000, 'PIO Nas Kemenkes'],
            ['Asam Klavulanat',         0,     45000, 3,  200, null, 10,   375,  'BNF (Batas komponen klavulanat)'],
            ['Cefixime',                180,   4379,  6,  60,  8,    8,    400,  'PIO Nas Kemenkes (Pediatri)'],
            ['Cefixime',                4380,  45000, 30, 200, null, null, 400,  'PIO Nas Kemenkes (Dewasa)'],
            ['Cefadroxil',              4380,  45000, 30, 200, null, null, 2000, 'PIO Nas Kemenkes'],
            ['Azithromycin',            4380,  45000, 30, 200, null, null, 500,  'PIO Nas Kemenkes'],
            ['Ciprofloxacin',           6570,  45000, 35, 200, null, null, 1500, 'PIO Nas (Dewasa >=18 th)'],
            ['Sulfamethoxazole',        4380,  45000, 30, 200, null, null, 1600, 'PIO Nas Kemenkes'],
            ['Trimethoprim',            4380,  45000, 30, 200, null, null, 320,  'PIO Nas Kemenkes'],
            ['Ibuprofen',               180,   4379,  6,  60,  20,   30,   1200, 'PIO Nas (Pediatri)'],
            ['Ibuprofen',               4380,  45000, 30, 200, null, null, 2400, 'PIO Nas (Dewasa)'],
            ['Asam Mefenamat',          5110,  45000, 35, 200, null, null, 1500, 'PIO Nas (>=14 th)'],
            ['Natrium Diklofenak',      6570,  45000, 35, 200, null, null, 150,  'PIO Nas (Dewasa)'],
            ['Ketorolac',               6570,  45000, 35, 200, null, null, 40,   'PIO Nas (Oral maks 5 hari)'],
            ['Asam Asetilsalisilat',    6570,  45000, 35, 200, null, null, 325,  'BNF (Dosis antiplatelet)'],
            ['Dexamethasone',           4380,  45000, 30, 200, null, null, 9,    'PIO Nas (Oral rawat jalan)'],
            ['Methylprednisolone',      4380,  45000, 30, 200, null, null, 48,   'PIO Nas'],
            ['Cetirizine',              2190,  45000, 15, 200, null, null, 10,   'PIO Nas'],
            ['Chlorpheniramine Maleat', 4380,  45000, 30, 200, null, null, 24,   'PIO Nas (Dewasa)'],
            ['Omeprazole',              4380,  45000, 30, 200, null, null, 40,   'PIO Nas'],
            ['Lansoprazole',            4380,  45000, 30, 200, null, null, 60,   'PIO Nas'],
            ['Domperidone',             4380,  45000, 35, 200, null, null, 30,   'BPOM / EMA Alert'],
            ['Ondansetron',             4380,  45000, 30, 200, null, null, 24,   'PIO Nas'],
            ['Amlodipine',              6570,  45000, 35, 200, null, null, 10,   'PERKI / PIO Nas'],
            ['Captopril',               6570,  45000, 35, 200, null, null, 150,  'PERKI / PIO Nas'],
            ['Furosemide',              6570,  45000, 35, 200, null, null, 80,   'PIO Nas (Rawat jalan)'],
            ['Metformin',               6570,  45000, 35, 200, null, null, 2550, 'PERKENI / PIO Nas'],
            ['Glimepiride',             6570,  45000, 35, 200, null, null, 8,    'PERKENI / PIO Nas'],
            ['Simvastatin',             6570,  45000, 35, 200, null, null, 40,   'PERKI (Hanya dewasa)'],
            ['Warfarin',                6570,  45000, 35, 200, null, null, 10,   'BNF (Titrasinya via INR)'],
            ['Clopidogrel',             6570,  45000, 35, 200, null, null, 75,   'PERKI'],
            ['Salbutamol',              4380,  45000, 30, 200, null, null, 16,   'PIO Nas'],
            ['Ambroxol',                4380,  45000, 30, 200, null, null, 120,  'PIO Nas'],
        ];
        foreach ($dosisRules as [$zatNm, $uMin, $uMax, $bbMin, $bbMax, $minKg, $maxKg, $maxAbs, $ref]) {
            $zid = $getZat($zatNm);
            if (! $zid) {
                continue;
            }
            $exists = $db->table('master_aturan_dosis')
                ->where('zat_aktif_id', $zid)
                ->where('usia_min_hari', $uMin)
                ->where('usia_max_hari', $uMax)
                ->countAllResults();
            if ($exists === 0) {
                $db->table('master_aturan_dosis')->insert([
                    'zat_aktif_id'           => $zid,
                    'usia_min_hari'          => $uMin,
                    'usia_max_hari'          => $uMax,
                    'bb_min_kg'              => $bbMin,
                    'bb_max_kg'              => $bbMax,
                    'dosis_min_mg_kg_hari'   => $minKg,
                    'dosis_max_mg_kg_hari'   => $maxKg,
                    'dosis_max_absolut_hari' => $maxAbs,
                    'sumber_referensi'       => $ref,
                    'versi'                  => 'v1.0-sim',
                    'verified_by_kft'        => true,
                    'updated_at'             => $nowTs,
                ]);
            }
        }

        // =========================================================================
        // 9. MASTER INTERAKSI OBAT (20 PASANGAN KLINIS, CHECK zat_a < zat_b)
        // =========================================================================
        $interactions = [
            ['Warfarin', 'Ibuprofen',              'MAJOR',           'Risiko perdarahan saluran cerna & sistemik meningkat tajam; hindari NSAID bersama Warfarin.', 'BNF / Stockley'],
            ['Warfarin', 'Asam Asetilsalisilat',   'CONTRAINDICATED', 'Kombinasi antikoagulan + antiplatelet aspirin meningkatkan risiko perdarahan mayor.',       'BNF / Stockley'],
            ['Warfarin', 'Natrium Diklofenak',     'MAJOR',           'NSAID menghambat agregasi trombosit & mengiritasi mukosa GI bersama Warfarin.',               'BNF / Stockley'],
            ['Warfarin', 'Asam Mefenamat',         'MAJOR',           'Asam mefenamat menggantikan ikatan protein Warfarin dan meningkatkan INR.',                  'Stockley'],
            ['Warfarin', 'Ciprofloxacin',          'MAJOR',           'Ciprofloxacin menghambat metabolisme Warfarin -> potensi lonjakan INR & perdarahan.',        'BNF'],
            ['Warfarin', 'Paracetamol',            'MODERATE',        'Penggunaan Paracetamol dosis tinggi berkepanjangan (>2g/hari) dapat menaikkan INR.',          'BNF'],
            ['Clopidogrel', 'Omeprazole',          'MAJOR',           'Omeprazole menghambat CYP2C19 sehingga menurunkan efektivitas antiplatelet Clopidogrel.',     'FDA / EMA Warning'],
            ['Asam Asetilsalisilat', 'Ibuprofen',  'MODERATE',        'Ibuprofen mengganggu efek kardioprotektif Aspirin dosis rendah & menaikkan risiko ulkus GI.', 'FDA Alert'],
            ['Asam Asetilsalisilat', 'Clopidogrel','MODERATE',        'Dual antiplatelet meningkatkan risiko perdarahan GI; pertimbangkan gastroproteksi PPI non-CYP2C19.', 'PERKI'],
            ['Captopril', 'Ibuprofen',             'MODERATE',        'Menurunkan efektivitas antihipertensi ACE inhibitor & risiko gangguan ginjal akut.',          'BNF'],
            ['Captopril', 'Natrium Diklofenak',    'MODERATE',        'Kombinasi ACE inhibitor + NSAID meningkatkan risiko nefrotoksisitas & hiperkalemia.',         'BNF'],
            ['Captopril', 'Furosemide',            'MODERATE',        'Potensi hipotensi dosis pertama & penurunan fungsi ginjal; pantau tekanan darah/elektrolit.','BNF'],
            ['Furosemide', 'Ibuprofen',            'MODERATE',        'NSAID mengurangi efek diuretik Furosemide dan berisiko memperburuk retensi cairan/ginjal.',   'BNF'],
            ['Amlodipine', 'Simvastatin',          'MODERATE',        'Meningkatkan paparan Simvastatin (risiko miopati/rabdomiolisis); batasi <=20 mg/hari.',       'FDA / BNF'],
            ['Dexamethasone', 'Ibuprofen',         'MAJOR',           'Sinergi kortikosteroid + NSAID menaikkan risiko ulkus/perforasi lambung secara bermakna.',    'BNF'],
            ['Dexamethasone', 'Natrium Diklofenak','MAJOR',           'Meningkatkan risiko perdarahan dan ulserasi saluran cerna berat.',                            'BNF'],
            ['Azithromycin', 'Ondansetron',        'MAJOR',           'Risiko aditif pemanjangan interval QT & aritmia torsades de pointes.',                        'CredibleMeds / BNF'],
            ['Ciprofloxacin', 'Ondansetron',       'MAJOR',           'Risiko pemanjangan interval QT jantung; evaluasi EKG bila kombinasi tidak terhindarkan.',      'CredibleMeds / BNF'],
            ['Ciprofloxacin', 'Dexamethasone',     'MODERATE',        'Kombinasi fluorokuinolon + steroid meningkatkan risiko tendinitis/ruptur tendon Achilles.',   'FDA Warning'],
            ['Glimepiride', 'Ciprofloxacin',       'MAJOR',           'Risiko gangguan glukosa darah (hipoglikemia berat atau hiperglikemia).',                      'FDA Safety Alert'],
        ];
        foreach ($interactions as [$z1, $z2, $sev, $sum, $ref]) {
            $id1 = $getZat($z1);
            $id2 = $getZat($z2);
            if (! $id1 || ! $id2 || $id1 === $id2) {
                continue;
            }
            $a = min((int) $id1, (int) $id2);
            $b = max((int) $id1, (int) $id2);
            $db->query(
                "INSERT INTO master_interaksi_obat (
                    zat_aktif_a_id, zat_aktif_b_id, tingkat_keparahan, ringkasan_klinis,
                    sumber_referensi, versi, verified_by_kft, updated_at
                 ) VALUES (?, ?, ?, ?, ?, 'v1.0-sim', TRUE, ?)
                 ON CONFLICT (zat_aktif_a_id, zat_aktif_b_id) DO NOTHING",
                [$a, $b, $sev, $sum, $ref, $nowTs]
            );
        }

        // =========================================================================
        // 10. STOK BATCH FEFO (DEPO 1) - TERMASUK NEAR-EXPIRY, EXPIRED, PARSIAL & STOK 0
        // =========================================================================
        $batches = [
            ['Paracetamol 500 mg Tablet',       'PCM-26A',  '+35 days',  30],
            ['Paracetamol 500 mg Tablet',       'PCM-26B',  '+120 days', 100],
            ['Paracetamol 500 mg Tablet',       'PCM-26C',  '+360 days', 200],
            ['Paracetamol 120 mg/5 mL Sirup',   'PCS-26A',  '+180 days', 25],
            ['Amoxicillin 500 mg Kaplet',       'AMX-EXP',  '-5 days',   20],
            ['Amoxicillin 500 mg Kaplet',       'AMX-H10',  '+10 days',  50],
            ['Amoxicillin 500 mg Kaplet',       'AMX-26A',  '+150 days', 120],
            ['Co-Amoxiclav 625 mg Kaplet',      'COA-26A',  '+200 days', 60],
            ['Cefadroxil 500 mg Kapsul',        'CFD-26A',  '+180 days', 80],
            ['Cefixime 200 mg Kapsul',          'CFX-LOW',  '+90 days',  4],
            ['Azithromycin 500 mg Tablet',      'AZM-ZERO', '+200 days', 0],
            ['Ciprofloxacin 500 mg Tablet',     'CIP-26A',  '+240 days', 90],
            ['Cotrimoxazole 480 mg Tablet',     'CTM-26A',  '+200 days', 100],
            ['Ibuprofen 400 mg Tablet',         'IBU-26A',  '+150 days', 150],
            ['Asam Mefenamat 500 mg Kaplet',    'MEF-26A',  '+180 days', 120],
            ['Natrium Diklofenak 50 mg Tablet', 'DIC-26A',  '+210 days', 90],
            ['Ketorolac 10 mg Tablet',          'KET-26A',  '+180 days', 40],
            ['Aspirin 80 mg Tablet Salut',      'ASP-26A',  '+240 days', 120],
            ['Dexamethasone 0.5 mg Tablet',     'DEX-26A',  '+300 days', 200],
            ['Methylprednisolone 4 mg Tablet',  'MPL-26A',  '+220 days', 100],
            ['Cetirizine 10 mg Tablet',         'CET-26A',  '+260 days', 150],
            ['CTM 4 mg Tablet',                 'CTM4-26A', '+300 days', 250],
            ['Omeprazole 20 mg Kapsul',         'OMZ-26A',  '+240 days', 120],
            ['Lansoprazole 30 mg Kapsul',       'LNZ-26A',  '+180 days', 60],
            ['Domperidone 10 mg Tablet',        'DOM-26A',  '+200 days', 90],
            ['Ondansetron 4 mg Tablet',         'OND-26A',  '+190 days', 60],
            ['Amlodipine 5 mg Tablet',          'AML-26A',  '+300 days', 300],
            ['Captopril 25 mg Tablet',          'CAP-26A',  '+300 days', 250],
            ['Furosemide 40 mg Tablet',         'FUR-26A',  '+240 days', 150],
            ['Metformin 500 mg Tablet',         'MTF-26A',  '+300 days', 400],
            ['Glimepiride 2 mg Tablet',         'GLM-26A',  '+240 days', 180],
            ['Simvastatin 20 mg Tablet',        'SMV-26A',  '+240 days', 200],
            ['Warfarin 2 mg Tablet',            'WRF-26A',  '+200 days', 90],
            ['Clopidogrel 75 mg Tablet',        'CLG-26A',  '+240 days', 120],
            ['Salbutamol 4 mg Tablet',          'SBT-26A',  '+210 days', 120],
            ['Ambroxol 30 mg Tablet',           'AMB-26A',  '+240 days', 150],
            ['Imunomodulator Meniran 50 mg',    'MNR-26A',  '+180 days', 50],
            // BHP
            ['Spuit Disposable 3 cc',           'BHP-SP3',  '+720 days', 500],
            ['Spuit Disposable 5 cc',           'BHP-SP5',  '+720 days', 300],
            ['Kasa Steril 16x16 cm',            'BHP-KAS',  '+720 days', 200],
            ['Masker Nebulizer Dewasa',         'BHP-NEB',  '+720 days', 40],
            ['Alcohol Swab 70%',                'BHP-SWB',  '+720 days', 300],
            ['Sarung Tangan Nitril',            'BHP-GLV',  '+720 days', 400],
            ['Plester Hypafix 10 cm',           'BHP-HYP',  '+720 days', 60],
        ];

        $batchIds = [];
        foreach ($batches as [$gen, $noBatch, $offset, $qty]) {
            $oid = $obatIds[$gen] ?? null;
            if (! $oid) {
                continue;
            }
            $tglExp = $now->modify($offset)->format('Y-m-d');
            $db->query(
                "INSERT INTO obat_stok_batch (obat_id, depo_id, no_batch, tgl_kadaluarsa, stok_fisik, stok_terkunci, updated_at)
                 VALUES (?, 1, ?, ?, ?, 0, ?)
                 ON CONFLICT (obat_id, depo_id, no_batch) DO NOTHING",
                [$oid, $noBatch, $tglExp, $qty, $nowTs]
            );
            $b = $db->table('obat_stok_batch')->where('obat_id', $oid)->where('depo_id', 1)->where('no_batch', $noBatch)->get()->getRowArray();
            if ($b) {
                $batchIds[$noBatch] = (int) $b['batch_id'];
            }
        }

        // =========================================================================
        // 11. 10 SKENARIO PASIEN & TRANSAKSI NYATA (SIM-01 s.d. SIM-10)
        // =========================================================================
        $penjaminRows = $db->table('penjamin')->orderBy('id', 'ASC')->get()->getResultArray();
        if (empty($kuotaRows) || empty($penjaminRows)) {
            return;
        }

        $penjBpjs = (int) $penjaminRows[0]['id'];
        $penjUmum = (int) ($penjaminRows[1]['id'] ?? $penjBpjs);

        $patients = [
            ['RM-SIM-001', '3402991505220001', '0009900000001', 'An. Rafi Pratama (Sim)',    '2022-05-15', 'L', 'Jl. Parangtritis KM 10, Bantul', $penjBpjs, 'CHECKED_IN'],
            ['RM-SIM-002', '3402995203980002', '0009900000002', 'Ny. Anisa Rahmawati (Sim)', '1998-03-12', 'P', 'Jl. Imogiri Timur KM 8, Bantul', $penjBpjs, 'DIPANGGIL'],
            ['RM-SIM-003', '3402991008740003', '0009900000003', 'Tn. Bambang Suryono (Sim)', '1974-08-10', 'L', 'Kasihan, Bantul, DIY',           $penjBpjs, 'DIPANGGIL'],
            ['RM-SIM-004', '3402990502590004', '0009900000004', 'Tn. Sutrisno Hadi (Sim)',   '1959-02-05', 'L', 'Sewon, Bantul, DIY',             $penjBpjs, 'DIPANGGIL'],
            ['RM-SIM-005', '3402992107810005', null,            'Tn. Doni Kurniawan (Sim)',  '1981-07-21', 'L', 'Banguntapan, Bantul, DIY',       $penjUmum, 'CHECKED_IN'],
            ['RM-SIM-006', '3402991411900006', '0009900000006', 'Tn. Reza Mahendra (Sim)',   '1990-11-14', 'L', 'Jetis, Bantul, DIY',             $penjBpjs, 'SELESAI'],
            ['RM-SIM-007', '3402994809870007', '0009900000007', 'Ny. Kartika Sari (Sim)',    '1987-09-08', 'P', 'Pajangan, Bantul, DIY',          $penjBpjs, 'SELESAI'],
            ['RM-SIM-008', '3402990304760008', null,            'Tn. Agus Priyanto (Sim)',   '1976-04-03', 'L', 'Pleret, Bantul, DIY',            $penjUmum, 'SELESAI'],
            ['RM-SIM-009', '3402992506840009', null,            'Tn. Wahyu Nugroho (Sim)',   '1984-06-25', 'L', 'Bantul Kota, DIY',               $penjUmum, 'SELESAI'],
            ['RM-SIM-010', '3402996001700010', '0009900000010', 'Ny. Sri Wahyuni (Sim)',     '1970-01-20', 'P', 'Piyungan, Bantul, DIY',          $penjBpjs, 'SELESAI'],
        ];

        $prw1     = $userIds['perawat_01'] ?? 1;
        $apt1     = $userIds['apoteker_01'] ?? 1;
        $doc1User = $userIds['dokter_01'] ?? 1;
        $simEps   = [];

        $kuotaPrimary = (int) $kuotaRows[0]['kuota_harian_id'];
        $kuotaSecond  = $kuotaPrimary;
        foreach ($kuotaRows as $kr) {
            if ((int) $kr['dokter_id'] === $dok2) {
                $kuotaSecond = (int) $kr['kuota_harian_id'];
                break;
            }
        }

        foreach ($patients as $idx => [$noRm, $nik, $bpjs, $nama, $tglLahir, $jk, $alamat, $penjId, $stAntrean]) {
            $db->query(
                "INSERT INTO pasien (no_rm, nik, no_bpjs, nama_lengkap, tgl_lahir, jenis_kelamin, no_hp, alamat, status_pasien)
                 VALUES (?, ?, ?, ?, ?, ?, '081200000000', ?, 'AKTIF')
                 ON CONFLICT (no_rm) DO NOTHING",
                [$noRm, $nik, $bpjs, $nama, $tglLahir, $jk, $alamat]
            );
            $pas = $db->table('pasien')->where('no_rm', $noRm)->get()->getRowArray();
            if (! $pas) {
                continue;
            }
            $pasienId = (int) $pas['id'];

            $num         = str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT);
            $kodeBooking = "SIM-T2-{$num}";
            $noRawat     = $now->format('Y/m/d') . "/SIM{$num}";
            $assignedDok = ($idx === 9) ? $dok2 : $dok1;
            $assignedPol = ($idx === 9) ? $poli2 : $poli1;
            $kuotaId     = ($idx === 9) ? $kuotaSecond : $kuotaPrimary;

            $reg = $db->table('registrasi_antrean')->where('kode_booking', $kodeBooking)->get()->getRowArray();
            if (! $reg) {
                $db->table('registrasi_antrean')->insert([
                    'no_rawat'           => $noRawat,
                    'kode_booking'       => $kodeBooking,
                    'pasien_id'          => $pasienId,
                    'kuota_harian_id'    => $kuotaId,
                    'penjamin_id'        => $penjId,
                    'antrean_loket_id'   => null,
                    'user_petugas_id'    => $prw1,
                    'kanal_daftar'       => 'APM',
                    'jenis_kunjungan'    => 1,
                    'nomor_antrean_poli' => "SIM-{$num}",
                    'estimasi_dilayani'  => $nowTs,
                    'waktu_checkin'      => $nowTs,
                    'status_antrean'     => $stAntrean,
                    'alasan_batal'       => null,
                    'ihs_encounter_id'   => null,
                    'created_at'         => $nowTs,
                ]);
                $regId = (int) $db->insertID();
            } else {
                $regId = (int) $reg['id'];
            }

            $simEps[$num] = [
                'reg_id'       => $regId,
                'kode_booking' => $kodeBooking,
                'pasien_id'    => $pasienId,
                'no_rm'        => $noRm,
                'nik'          => $nik,
                'no_bpjs'      => $bpjs,
                'dokter_id'    => $assignedDok,
                'poli_id'      => $assignedPol,
                'penjamin'     => $penjId === $penjBpjs ? 'BPJS' : 'UMUM',
            ];
        }

        // Helper idempoten buat episode_poli utama (kolom aktual: kunjungan_id, poli_id)
        $ensureEpisode = static function (string $key, string $statusEp, array $extra = []) use ($db, $simEps, $nowTs): ?array {
            $s = $simEps[$key] ?? null;
            if (! $s) {
                return null;
            }
            $ep = $db->table('episode_poli')
                ->where('kunjungan_id', $s['reg_id'])
                ->where('poli_id', $s['poli_id'])
                ->get()->getRowArray();
            if ($ep) {
                return ['ep' => $ep, 'created' => false, 's' => $s];
            }
            $data = array_merge([
                'kunjungan_id'   => $s['reg_id'],
                'poli_id'        => $s['poli_id'],
                'dokter_id'      => $s['dokter_id'],
                'jenis_episode'  => 'UTAMA',
                'status_episode' => $statusEp,
                'created_at'     => $nowTs,
            ], $extra);
            $db->table('episode_poli')->insert($data);
            $ep = $db->table('episode_poli')->where('episode_id', (int) $db->insertID())->get()->getRowArray();

            return ['ep' => $ep, 'created' => true, 's' => $s];
        };

        $addHistory = static function (string $domain, int $refId, ?string $from, string $to, int $actorId, string $role, string $reason) use ($db, $nowTs): void {
            $db->table('klinis_status_history')->insert([
                'domain'     => $domain,
                'ref_id'     => $refId,
                'from_state' => $from,
                'to_state'   => $to,
                'actor_id'   => $actorId,
                'actor_role' => $role,
                'reason'     => $reason,
                'created_at' => $nowTs,
            ]);
        };

        $addAlergi = static function (int $pasienId, ?int $zatId, ?string $silang, string $desc, string $reaksi) use ($db, $prw1, $nowTs): void {
            $exists = $db->table('pasien_alergi')->where('pasien_id', $pasienId)->where('deskripsi_alergen', $desc)->countAllResults();
            if ($exists === 0) {
                $db->table('pasien_alergi')->insert([
                    'pasien_id'              => $pasienId,
                    'kategori'               => 'OBAT',
                    'zat_aktif_id'           => $zatId,
                    'kelompok_alergi_silang' => $silang,
                    'deskripsi_alergen'      => $desc,
                    'tingkat_reaksi'         => $reaksi,
                    'status'                 => 'AKTIF',
                    'dicatat_oleh'           => $prw1,
                    'created_at'             => $nowTs,
                ]);
            }
        };

        // SIM-01: Anak 4 th MENUNGGU_PERAWAT (uji TTV pediatri & dosis mg/kg)
        if ($r = $ensureEpisode('001', 'MENUNGGU_PERAWAT')) {
            if ($r['created']) {
                $addHistory('EPISODE', (int) $r['ep']['episode_id'], null, 'MENUNGGU_PERAWAT', $prw1, 'PERAWAT', 'Antre TTV Pediatri (4 th)');
            }
        }

        // SIM-02: Perempuan 28 th Hamil T2 - ASESMEN_PERAWAT (uji CDSS hamil)
        if ($r = $ensureEpisode('002', 'ASESMEN_PERAWAT', ['jumlah_panggil' => 1, 'waktu_panggil_terakhir' => $nowTs])) {
            if ($r['created']) {
                $addHistory('EPISODE', (int) $r['ep']['episode_id'], 'MENUNGGU_PERAWAT', 'ASESMEN_PERAWAT', $prw1, 'PERAWAT', 'Pasien hamil trimester 2 mulai TTV');
            }
        }

        // SIM-03: Alergi Penisilin - SIAP_DOKTER (uji Sticky Red Banner & Reaksi Silang Amoxicillin)
        if ($r = $ensureEpisode('003', 'SIAP_DOKTER', ['jumlah_panggil' => 1, 'waktu_panggil_terakhir' => $nowTs])) {
            if ($r['created']) {
                $epId = (int) $r['ep']['episode_id'];
                $addAlergi($r['s']['pasien_id'], $getZat('Penicillin V'), 'BETA_LAKTAM_PENISILIN', 'Penisilin (Riwayat Urtikaria & Sesak)', 'BERAT');
                $rec = [
                    'episode_id'               => $epId,
                    'perawat_id'               => $prw1,
                    'sistol'                   => 128,
                    'diastol'                  => 82,
                    'nadi'                     => 84,
                    'suhu'                     => 37.8,
                    'rr'                       => 19,
                    'spo2'                     => 98,
                    'bb_kg'                    => 68.0,
                    'tb_cm'                    => 171.0,
                    'imt'                      => 23.26,
                    'keluhan_utama'            => 'Batuk berdahak 4 hari, demam sumeng, alergi penisilin berat',
                    'skala_nyeri'              => 2,
                    'risiko_jatuh'             => 'RENDAH',
                    'status_konfirmasi_alergi' => 'ADA_ALERGI',
                    'status_hamil'             => 'TIDAK',
                    'status_menyusui'          => 'TIDAK',
                    'status_ttv_keseluruhan'   => 'ABNORMAL',
                    'is_locked'                => true,
                    'locked_at'                => $nowTs,
                ];
                $rec['integrity_hash'] = hash('sha256', (string) json_encode($rec));
                $db->table('asesmen_perawat')->insert($rec);
                $addHistory('EPISODE', $epId, 'ASESMEN_PERAWAT', 'SIAP_DOKTER', $prw1, 'PERAWAT', 'Siap dokter - alergi Penisilin terkunci');
            }
        }

        // SIM-04: Lansia AF/Hipertensi - PERIKSA_DOKTER (uji interaksi Warfarin/NSAID & Amlodipine/Simvastatin)
        if ($r = $ensureEpisode('004', 'PERIKSA_DOKTER', ['jumlah_panggil' => 1, 'waktu_panggil_terakhir' => $nowTs])) {
            if ($r['created']) {
                $epId = (int) $r['ep']['episode_id'];
                $rec  = [
                    'episode_id'               => $epId,
                    'perawat_id'               => $prw1,
                    'sistol'                   => 148,
                    'diastol'                  => 88,
                    'nadi'                     => 88,
                    'suhu'                     => 36.7,
                    'rr'                       => 18,
                    'spo2'                     => 97,
                    'bb_kg'                    => 62.0,
                    'tb_cm'                    => 165.0,
                    'imt'                      => 22.77,
                    'keluhan_utama'            => 'Kontrol rutin jantung/AF konsumsi Warfarin 2mg & Amlodipine 5mg, mengeluh nyeri lutut',
                    'skala_nyeri'              => 5,
                    'risiko_jatuh'             => 'SEDANG',
                    'status_konfirmasi_alergi' => 'TIDAK_ADA_ALERGI',
                    'status_hamil'             => 'TIDAK',
                    'status_menyusui'          => 'TIDAK',
                    'status_ttv_keseluruhan'   => 'ABNORMAL',
                    'is_locked'                => true,
                    'locked_at'                => $nowTs,
                ];
                $rec['integrity_hash'] = hash('sha256', (string) json_encode($rec));
                $db->table('asesmen_perawat')->insert($rec);
                $db->table('pemeriksaan_dokter')->insert([
                    'episode_id'  => $epId,
                    'dokter_id'   => $r['s']['dokter_id'],
                    'subjektif'   => 'Kontrol AF & HT, obat rutin Warfarin 2mg 1x1 + Amlodipine 5mg 1x1. Nyeri lutut 3 hari.',
                    'objektif'    => 'TD 148/88, Nadi ireguler 88x/mnt.',
                    'asesmen'     => 'AF stabil + Osteoartritis genu',
                    'plan'        => 'Hindari NSAID; pantau INR; pertimbangkan Paracetamol.',
                    'status_sign' => 'DRAFT',
                    'is_locked'   => false,
                    'created_at'  => $nowTs,
                    'updated_at'  => $nowTs,
                ]);
                $pemId = (int) $db->insertID();
                $db->table('billing_charges_draft')->insert([
                    'kunjungan_id'   => $r['s']['reg_id'],
                    'episode_id'     => $epId,
                    'sumber_modul'   => 'JASA_KONSUL',
                    'ref_id'         => $pemId,
                    'jenis_penjamin' => 'BPJS',
                    'deskripsi'      => 'Jasa Konsultasi Dokter Spesialis (BPJS)',
                    'qty'            => 1,
                    'harga_satuan'   => 115000,
                    'subtotal'       => 115000,
                    'status'         => 'DRAFT',
                    'created_at'     => $nowTs,
                ]);
                $addHistory('EPISODE', $epId, 'SIAP_DOKTER', 'PERIKSA_DOKTER', $doc1User, 'DOKTER', 'Uji interaksi obat kronis Warfarin');
            }
        }

        // SIM-05: Eskalasi IGD Perawat (SpO2 84%)
        if ($r = $ensureEpisode('005', 'ESKALASI_IGD', [
            'jumlah_panggil'      => 1,
            'alasan_eskalasi_igd' => 'SpO2 84% saat triase poli, retraksi dada berat, napas cepat RR 32x/mnt.',
            'waktu_eskalasi_igd'  => $nowTs,
        ])) {
            if ($r['created']) {
                $addHistory('EPISODE', (int) $r['ep']['episode_id'], 'ASESMEN_PERAWAT', 'ESKALASI_IGD', $prw1, 'PERAWAT', 'Kritis SpO2 84% - serah terima IGD');
            }
        }

        // SIM-06: SELESAI_PERIKSA namun MENUNGGU_SIGN_SOAP melewati 24 jam (SLA dashboard pakai waktu_selesai_poli)
        if ($r = $ensureEpisode('006', 'SELESAI_PERIKSA', [
            'waktu_panggil_terakhir' => $now->modify('-26 hours 20 minutes')->format('Y-m-d H:i:s'),
            'waktu_selesai_poli'     => $now->modify('-26 hours')->format('Y-m-d H:i:s'),
        ])) {
            if ($r['created']) {
                $epId = (int) $r['ep']['episode_id'];
                $db->table('pemeriksaan_dokter')->insert([
                    'episode_id'  => $epId,
                    'dokter_id'   => $r['s']['dokter_id'],
                    'subjektif'   => 'Pusing berdenyut sejak 2 hari.',
                    'objektif'    => 'TD 135/85 mmHg.',
                    'asesmen'     => 'Sefalgia primer.',
                    'plan'        => 'Edukasi istirahat.',
                    'status_sign' => 'MENUNGGU_SIGN_SOAP',
                    'is_locked'   => false,
                    'created_at'  => $now->modify('-26 hours')->format('Y-m-d H:i:s'),
                    'updated_at'  => $now->modify('-26 hours')->format('Y-m-d H:i:s'),
                ]);
                $addHistory('EPISODE', $epId, 'PERIKSA_DOKTER', 'SELESAI_PERIKSA', $doc1User, 'DOKTER', 'Task 5 terkirim; Sign SOAP terlambat >24 jam');
            }
        }

        // SIM-07: Resep v1 berstatus KLARIFIKASI (Azithromycin stok 0) -> siap direvisi v2
        if ($r = $ensureEpisode('007', 'SELESAI_PERIKSA', ['waktu_selesai_poli' => $nowTs])) {
            if ($r['created']) {
                $epId = (int) $r['ep']['episode_id'];
                $db->table('resep_order')->insert([
                    'no_resep'           => 'RX-SIM-007-V1',
                    'episode_id'         => $epId,
                    'dokter_id'          => $r['s']['dokter_id'],
                    'versi_ke'           => 1,
                    'status_order'       => 'DIKIRIM',
                    'tipe_antrean_bpjs'  => 'NON_RACIKAN',
                    'no_antrean_farmasi' => 'FN-007',
                    'is_locked'          => false,
                    'signed_at'          => $nowTs,
                    'integrity_hash'     => hash('sha256', 'RX-SIM-007-V1'),
                    'created_at'         => $nowTs,
                ]);
                $resepId = (int) $db->insertID();
                $db->table('resep_order_item')->insert([
                    'resep_id'           => $resepId,
                    'jenis_item'         => 'NON_RACIKAN',
                    'obat_id'            => $obatIds['Azithromycin 500 mg Tablet'],
                    'dosis_per_pakai_mg' => 500,
                    'frekuensi_per_hari' => 1,
                    'signa_terstruktur'  => '1x1 sesudah makan',
                    'durasi_hari'        => 3,
                    'qty_diminta'        => 3,
                ]);
                $db->table('resep_order')->where('resep_id', $resepId)->update(['is_locked' => true]);
                $db->table('resep_order')->where('resep_id', $resepId)->update(['status_order' => 'KLARIFIKASI']);
                $db->table('farmasi_dispensing')->insert([
                    'resep_id'           => $resepId,
                    'depo_id'            => 1,
                    'apoteker_id'        => $apt1,
                    'status_dispensing'  => 'KLARIFIKASI',
                    'waktu_mulai_telaah' => $nowTs,
                    'created_at'         => $nowTs,
                ]);
                $db->table('resep_klarifikasi')->insert([
                    'resep_id'             => $resepId,
                    'pengirim_id'          => $apt1,
                    'pengirim_role'        => 'APOTEKER',
                    'kategori'             => 'STOK_KOSONG',
                    'pesan'                => 'Stok Azithromycin 500 mg habis (0). Mohon substitusi Cefadroxil / Cefixime atau resep luar.',
                    'status_tindak_lanjut' => 'OPEN',
                    'created_at'           => $nowTs,
                ]);
                $addHistory('RESEP', $resepId, 'DIKIRIM', 'KLARIFIKASI', $apt1, 'APOTEKER', 'Stok kosong Azithromycin');
            }
        }

        // SIM-08: Resep DISIAPKAN melewati TTL 4 jam (siap diuji: php spark klinis:worker)
        if ($r = $ensureEpisode('008', 'SELESAI_PERIKSA', ['waktu_selesai_poli' => $now->modify('-5 hours')->format('Y-m-d H:i:s')])) {
            if ($r['created']) {
                $epId    = (int) $r['ep']['episode_id'];
                $bId     = $batchIds['PCM-26A'] ?? null;
                $obatPcm = $obatIds['Paracetamol 500 mg Tablet'];

                $db->table('resep_order')->insert([
                    'no_resep'           => 'RX-SIM-008-V1',
                    'episode_id'         => $epId,
                    'dokter_id'          => $r['s']['dokter_id'],
                    'versi_ke'           => 1,
                    'status_order'       => 'DIKIRIM',
                    'tipe_antrean_bpjs'  => 'NON_RACIKAN',
                    'no_antrean_farmasi' => 'FN-008',
                    'is_locked'          => false,
                    'signed_at'          => $now->modify('-5 hours')->format('Y-m-d H:i:s'),
                    'integrity_hash'     => hash('sha256', 'RX-SIM-008-V1'),
                    'created_at'         => $now->modify('-5 hours')->format('Y-m-d H:i:s'),
                ]);
                $resepId = (int) $db->insertID();
                $db->table('resep_order_item')->insert([
                    'resep_id'           => $resepId,
                    'jenis_item'         => 'NON_RACIKAN',
                    'obat_id'            => $obatPcm,
                    'dosis_per_pakai_mg' => 500,
                    'frekuensi_per_hari' => 3,
                    'signa_terstruktur'  => '3x1 bila demam',
                    'durasi_hari'        => 3,
                    'qty_diminta'        => 6,
                ]);
                $itemId = (int) $db->insertID();
                $db->table('resep_order')->where('resep_id', $resepId)->update(['is_locked' => true]);

                $db->table('farmasi_dispensing')->insert([
                    'resep_id'           => $resepId,
                    'depo_id'            => 1,
                    'apoteker_id'        => $apt1,
                    'status_dispensing'  => 'DISIAPKAN',
                    'waktu_mulai_telaah' => $now->modify('-4 hours 30 minutes')->format('Y-m-d H:i:s'),
                    'lock_expires_at'    => $now->modify('-15 minutes')->format('Y-m-d H:i:s'),
                    'created_at'         => $now->modify('-5 hours')->format('Y-m-d H:i:s'),
                ]);
                $dispId = (int) $db->insertID();

                if ($bId) {
                    $batch   = $db->table('obat_stok_batch')->where('batch_id', $bId)->get()->getRowArray();
                    $newLock = (int) $batch['stok_terkunci'] + 6;
                    $db->table('obat_stok_batch')->where('batch_id', $bId)->update(['stok_terkunci' => $newLock, 'updated_at' => $nowTs]);
                    $db->table('farmasi_dispensing_detail')->insert([
                        'dispensing_id'  => $dispId,
                        'resep_item_id'  => $itemId,
                        'batch_id'       => $bId,
                        'qty_terkunci'   => 6,
                        'qty_diserahkan' => 0,
                        'qty_beli_luar'  => 0,
                        'qty_retur'      => 0,
                        'harga_snapshot' => 500,
                    ]);
                    $db->table('mutasi_stok')->insert([
                        'batch_id'              => $bId,
                        'obat_id'               => $obatPcm,
                        'depo_id'               => 1,
                        'jenis_mutasi'          => 'RESERVE',
                        'qty_delta'             => 6,
                        'stok_fisik_sesudah'    => (int) $batch['stok_fisik'],
                        'stok_terkunci_sesudah' => $newLock,
                        'ref_type'              => 'FARMASI_DISPENSING',
                        'ref_id'                => $dispId,
                        'actor_id'              => $apt1,
                        'created_at'            => $now->modify('-4 hours 30 minutes')->format('Y-m-d H:i:s'),
                    ]);
                }
                $addHistory('DISPENSING', $dispId, 'DITELAAH', 'DISIAPKAN', $apt1, 'APOTEKER', 'Soft-lock 4 jam melewati TTL untuk uji cron');
            }
        }

        // SIM-09: Alur Lengkap E2E (RME Locked + Addendum Perawat/Dokter + Tindakan + BHP + Retur/VOID)
        if ($r = $ensureEpisode('009', 'SELESAI_PERIKSA', [
            'waktu_panggil_terakhir' => $now->modify('-80 minutes')->format('Y-m-d H:i:s'),
            'waktu_selesai_poli'     => $now->modify('-60 minutes')->format('Y-m-d H:i:s'),
        ])) {
            if ($r['created']) {
                $epId    = (int) $r['ep']['episode_id'];
                $asesRec = [
                    'episode_id'               => $epId,
                    'perawat_id'               => $prw1,
                    'sistol'                   => 122,
                    'diastol'                  => 78,
                    'nadi'                     => 76,
                    'suhu'                     => 36.8,
                    'rr'                       => 20,
                    'spo2'                     => 98,
                    'bb_kg'                    => 70.0,
                    'tb_cm'                    => 172.0,
                    'imt'                      => 23.66,
                    'keluhan_utama'            => 'Sesak ringan kambuhan',
                    'skala_nyeri'              => 1,
                    'risiko_jatuh'             => 'RENDAH',
                    'status_konfirmasi_alergi' => 'TIDAK_ADA_ALERGI',
                    'status_hamil'             => 'TIDAK',
                    'status_menyusui'          => 'TIDAK',
                    'status_ttv_keseluruhan'   => 'NORMAL',
                    'is_locked'                => true,
                    'locked_at'                => $now->modify('-90 minutes')->format('Y-m-d H:i:s'),
                ];
                $asesRec['integrity_hash'] = hash('sha256', (string) json_encode($asesRec));
                $db->table('asesmen_perawat')->insert($asesRec);
                $asesId = (int) $db->insertID();

                $addPrw = [
                    'entity_type'      => 'ASESMEN_PERAWAT',
                    'entity_id'        => $asesId,
                    'user_id'          => $prw1,
                    'user_role'        => 'PERAWAT',
                    'alasan_perubahan' => 'Klarifikasi ulang riwayat obat',
                    'isi_addendum'     => 'Pasien rutin inhaler salbutamol seperlunya.',
                    'created_at'       => $nowTs,
                ];
                $addPrw['integrity_hash'] = hash('sha256', (string) json_encode($addPrw));
                $db->table('rme_addendum')->insert($addPrw);

                // Insert DRAFT dulu agar trigger anak mengizinkan insert diagnosa/tindakan/bhp
                $db->table('pemeriksaan_dokter')->insert([
                    'episode_id'  => $epId,
                    'dokter_id'   => $r['s']['dokter_id'],
                    'subjektif'   => 'Sesak ringan sejak semalam.',
                    'objektif'    => 'Wheezing minimal bilateral.',
                    'asesmen'     => 'Asma bronkial serangan ringan.',
                    'plan'        => 'Nebulizer + terapi pulang.',
                    'status_sign' => 'DRAFT',
                    'is_locked'   => false,
                    'created_at'  => $now->modify('-75 minutes')->format('Y-m-d H:i:s'),
                    'updated_at'  => $now->modify('-60 minutes')->format('Y-m-d H:i:s'),
                ]);
                $pemId = (int) $db->insertID();

                $db->table('kunjungan_diagnosa')->insert([
                    'pemeriksaan_id' => $pemId,
                    'icd10_id'       => $getIcd10('J45.9'),
                    'jenis'          => 'PRIMER',
                    'catatan'        => 'Eksaserbasi ringan',
                ]);

                $tNebu = $db->table('master_tarif_layanan')->where('kode_layanan', 'TIND-NEBU-UMUM')->get()->getRowArray();
                $tMask = $db->table('master_tarif_layanan')->where('kode_layanan', 'BHP-MASK-NEBU')->get()->getRowArray();

                if ($tNebu) {
                    $icd9Nebu = ! empty($tNebu['kode_icd9_ref']) ? $getIcd9Id((string) $tNebu['kode_icd9_ref']) : null;
                    $db->table('kunjungan_tindakan')->insert([
                        'pemeriksaan_id' => $pemId,
                        'tarif_id'       => (int) $tNebu['tarif_id'],
                        'icd9_id'        => $icd9Nebu,
                        'qty'            => 1,
                        'tarif_snapshot' => (float) $tNebu['tarif_total'],
                        'pelaksana_id'   => $doc1User,
                    ]);
                    $tindRefId = (int) $db->insertID();
                    $db->table('billing_charges_draft')->insert([
                        'kunjungan_id'   => $r['s']['reg_id'],
                        'episode_id'     => $epId,
                        'sumber_modul'   => 'TINDAKAN_POLI',
                        'ref_id'         => $tindRefId,
                        'tarif_id'       => (int) $tNebu['tarif_id'],
                        'jenis_penjamin' => 'UMUM',
                        'deskripsi'      => $tNebu['nama_layanan'],
                        'qty'            => 1,
                        'harga_satuan'   => (float) $tNebu['tarif_total'],
                        'subtotal'       => (float) $tNebu['tarif_total'],
                        'status'         => 'READY_FOR_CASHIER',
                        'created_at'     => $nowTs,
                    ]);
                }

                if ($tMask) {
                    $db->table('kunjungan_bhp')->insert([
                        'pemeriksaan_id' => $pemId,
                        'tarif_id'       => (int) $tMask['tarif_id'],
                        'obat_bhp_id'    => $obatIds['Masker Nebulizer Dewasa'] ?? null,
                        'qty'            => 1,
                        'harga_snapshot' => (float) $tMask['tarif_total'],
                        'pelaksana_id'   => $prw1,
                    ]);
                    $bhpRefId = (int) $db->insertID();
                    $db->table('billing_charges_draft')->insert([
                        'kunjungan_id'   => $r['s']['reg_id'],
                        'episode_id'     => $epId,
                        'sumber_modul'   => 'BHP_POLI',
                        'ref_id'         => $bhpRefId,
                        'tarif_id'       => (int) $tMask['tarif_id'],
                        'jenis_penjamin' => 'UMUM',
                        'deskripsi'      => $tMask['nama_layanan'],
                        'qty'            => 1,
                        'harga_satuan'   => (float) $tMask['tarif_total'],
                        'subtotal'       => (float) $tMask['tarif_total'],
                        'status'         => 'READY_FOR_CASHIER',
                        'created_at'     => $nowTs,
                    ]);
                }

                $db->table('billing_charges_draft')->insert([
                    'kunjungan_id'   => $r['s']['reg_id'],
                    'episode_id'     => $epId,
                    'sumber_modul'   => 'JASA_KONSUL',
                    'ref_id'         => $pemId,
                    'jenis_penjamin' => 'UMUM',
                    'deskripsi'      => 'Jasa Konsultasi Dokter Umum (Umum)',
                    'qty'            => 1,
                    'harga_satuan'   => 75000,
                    'subtotal'       => 75000,
                    'status'         => 'READY_FOR_CASHIER',
                    'created_at'     => $nowTs,
                ]);

                // Kunci permanen pemeriksaan_dokter + tabel anaknya
                $db->table('pemeriksaan_dokter')->where('pemeriksaan_id', $pemId)->update([
                    'status_sign'    => 'SIGNED',
                    'is_locked'      => true,
                    'locked_at'      => $now->modify('-60 minutes')->format('Y-m-d H:i:s'),
                    'integrity_hash' => hash('sha256', "PEM-SIM-009-{$pemId}"),
                    'tte_provider'   => 'HOOK_BSRE_READY',
                    'updated_at'     => $now->modify('-60 minutes')->format('Y-m-d H:i:s'),
                ]);

                $addDok = [
                    'entity_type'      => 'PEMERIKSAAN_DOKTER',
                    'entity_id'        => $pemId,
                    'user_id'          => $doc1User,
                    'user_role'        => 'DOKTER',
                    'alasan_perubahan' => 'Evaluasi pasca nebulizer',
                    'isi_addendum'     => 'Wheezing berkurang drastis, SpO2 99%, pasien layak pulang.',
                    'created_at'       => $nowTs,
                ];
                $addDok['integrity_hash'] = hash('sha256', (string) json_encode($addDok));
                $db->table('rme_addendum')->insert($addDok);

                // Resep selesai -> retur 2 tablet + baris VOID billing + mutasi_stok konsisten
                $bSbt = $batchIds['SBT-26A'] ?? null;
                $oSbt = $obatIds['Salbutamol 4 mg Tablet'];
                $db->table('resep_order')->insert([
                    'no_resep'           => 'RX-SIM-009-V1',
                    'episode_id'         => $epId,
                    'dokter_id'          => $r['s']['dokter_id'],
                    'versi_ke'           => 1,
                    'status_order'       => 'DIKIRIM',
                    'tipe_antrean_bpjs'  => 'NON_RACIKAN',
                    'no_antrean_farmasi' => 'FN-009',
                    'is_locked'          => false,
                    'signed_at'          => $now->modify('-55 minutes')->format('Y-m-d H:i:s'),
                    'integrity_hash'     => hash('sha256', 'RX-SIM-009-V1'),
                    'created_at'         => $now->modify('-55 minutes')->format('Y-m-d H:i:s'),
                ]);
                $rxId = (int) $db->insertID();
                $db->table('resep_order_item')->insert([
                    'resep_id'           => $rxId,
                    'jenis_item'         => 'NON_RACIKAN',
                    'obat_id'            => $oSbt,
                    'dosis_per_pakai_mg' => 4,
                    'frekuensi_per_hari' => 3,
                    'signa_terstruktur'  => '3x1 bila sesak',
                    'durasi_hari'        => 3,
                    'qty_diminta'        => 9,
                ]);
                $riId = (int) $db->insertID();
                $db->table('resep_order')->where('resep_id', $rxId)->update(['is_locked' => true]);

                $db->table('farmasi_dispensing')->insert([
                    'resep_id'           => $rxId,
                    'depo_id'            => 1,
                    'apoteker_id'        => $apt1,
                    'status_dispensing'  => 'RETUR',
                    'waktu_mulai_telaah' => $now->modify('-50 minutes')->format('Y-m-d H:i:s'),
                    'obat_siap_at'       => $now->modify('-40 minutes')->format('Y-m-d H:i:s'),
                    'diserahkan_at'      => $now->modify('-30 minutes')->format('Y-m-d H:i:s'),
                    'catatan_kie'        => 'Minum hanya bila sesak; segera ke IGD bila bertambah berat.',
                    'created_at'         => $now->modify('-55 minutes')->format('Y-m-d H:i:s'),
                ]);
                $dispId = (int) $db->insertID();
                $db->table('farmasi_dispensing_detail')->insert([
                    'dispensing_id'  => $dispId,
                    'resep_item_id'  => $riId,
                    'batch_id'       => $bSbt,
                    'qty_terkunci'   => 0,
                    'qty_diserahkan' => 9,
                    'qty_beli_luar'  => 0,
                    'qty_retur'      => 2,
                    'harga_snapshot' => 700,
                ]);
                $ddId = (int) $db->insertID();

                if ($bSbt) {
                    $bRow  = $db->table('obat_stok_batch')->where('batch_id', $bSbt)->get()->getRowArray();
                    $fAwal = (int) $bRow['stok_fisik'];
                    $db->table('obat_stok_batch')->where('batch_id', $bSbt)->update(['stok_fisik' => $fAwal - 7, 'updated_at' => $nowTs]);
                    $db->table('mutasi_stok')->insertBatch([
                        [
                            'batch_id' => $bSbt, 'obat_id' => $oSbt, 'depo_id' => 1, 'jenis_mutasi' => 'RESERVE',
                            'qty_delta' => 9, 'stok_fisik_sesudah' => $fAwal, 'stok_terkunci_sesudah' => 9,
                            'ref_type' => 'FARMASI_DISPENSING', 'ref_id' => $dispId, 'actor_id' => $apt1,
                            'created_at' => $now->modify('-48 minutes')->format('Y-m-d H:i:s'),
                        ],
                        [
                            'batch_id' => $bSbt, 'obat_id' => $oSbt, 'depo_id' => 1, 'jenis_mutasi' => 'DISPENSE_OUT',
                            'qty_delta' => -9, 'stok_fisik_sesudah' => $fAwal - 9, 'stok_terkunci_sesudah' => 0,
                            'ref_type' => 'FARMASI_DISPENSING', 'ref_id' => $dispId, 'actor_id' => $apt1,
                            'created_at' => $now->modify('-30 minutes')->format('Y-m-d H:i:s'),
                        ],
                        [
                            'batch_id' => $bSbt, 'obat_id' => $oSbt, 'depo_id' => 1, 'jenis_mutasi' => 'RETUR_IN',
                            'qty_delta' => 2, 'stok_fisik_sesudah' => $fAwal - 7, 'stok_terkunci_sesudah' => 0,
                            'ref_type' => 'FARMASI_RETUR', 'ref_id' => $ddId, 'actor_id' => $apt1,
                            'created_at' => $now->modify('-20 minutes')->format('Y-m-d H:i:s'),
                        ],
                    ]);
                }

                $db->table('billing_charges_draft')->insert([
                    'kunjungan_id'   => $r['s']['reg_id'],
                    'episode_id'     => $epId,
                    'sumber_modul'   => 'OBAT_FARMASI',
                    'ref_id'         => $ddId,
                    'jenis_penjamin' => 'UMUM',
                    'deskripsi'      => 'Salbutamol 4 mg Tablet',
                    'qty'            => 9,
                    'harga_satuan'   => 700,
                    'subtotal'       => 6300,
                    'status'         => 'READY_FOR_CASHIER',
                    'created_at'     => $now->modify('-30 minutes')->format('Y-m-d H:i:s'),
                ]);
                $origChargeId = (int) $db->insertID();
                $db->table('billing_charges_draft')->insert([
                    'kunjungan_id'      => $r['s']['reg_id'],
                    'episode_id'        => $epId,
                    'sumber_modul'      => 'OBAT_FARMASI',
                    'ref_id'            => $ddId,
                    'jenis_penjamin'    => 'UMUM',
                    'deskripsi'         => 'VOID/RETUR: Salbutamol 4 mg Tablet (Pasien sudah ada stok)',
                    'qty'               => -2,
                    'harga_satuan'      => 700,
                    'subtotal'          => -1400,
                    'status'            => 'VOID',
                    'void_of_charge_id' => $origChargeId,
                    'created_at'        => $now->modify('-20 minutes')->format('Y-m-d H:i:s'),
                ]);
                $addHistory('DISPENSING', $dispId, 'DISERAHKAN', 'RETUR', $apt1, 'APOTEKER', 'Retur sah 2 tablet');
            }
        }

        // SIM-10: Outbox FIFO AES-256-GCM (DEAD_LETTER -> 2 BLOCKED_DEPENDENCY) di Dokter 2 (Anti-IDOR + Monitoring)
        if ($r = $ensureEpisode('010', 'SELESAI_PERIKSA', ['waktu_selesai_poli' => $nowTs])) {
            if ($r['created']) {
                try {
                    $outbox = new BridgingOutboxService();
                    $kb     = $r['s']['kode_booking'];

                    $id1 = $outbox->enqueue(
                        $kb,
                        'BPJS_ANTROL',
                        'ANTREAN_FARMASI_ADD',
                        ['kodebooking' => $kb, 'nik' => $r['s']['nik'], 'no_bpjs' => $r['s']['no_bpjs'], 'jenisresep' => 'non racikan'],
                        "SIM_OUTBOX_{$kb}_SEQ1"
                    );
                    $id2 = $outbox->enqueue(
                        $kb,
                        'BPJS_ANTROL',
                        'TASK_6',
                        ['kodebooking' => $kb, 'taskid' => 6, 'waktu' => (int) round(microtime(true) * 1000)],
                        "SIM_OUTBOX_{$kb}_SEQ2"
                    );
                    $id3 = $outbox->enqueue(
                        $kb,
                        'BPJS_ANTROL',
                        'TASK_7',
                        ['kodebooking' => $kb, 'taskid' => 7, 'waktu' => (int) round(microtime(true) * 1000) + 600000],
                        "SIM_OUTBOX_{$kb}_SEQ3"
                    );

                    if ($id1 > 0) {
                        $db->table('bridging_outbox')->where('outbox_id', $id1)->update([
                            'status'            => 'DEAD_LETTER',
                            'retry_count'       => 5,
                            'last_http_code'    => 503,
                            'last_error_masked' => 'Simulasi BPJS Antrol Timeout (HTTP 503)',
                        ]);
                    }
                    if ($id2 > 0) {
                        $db->table('bridging_outbox')->where('outbox_id', $id2)->update([
                            'status'            => 'BLOCKED_DEPENDENCY',
                            'last_error_masked' => "Menunggu outbox #{$id1} (DEAD_LETTER)",
                        ]);
                    }
                    if ($id3 > 0) {
                        $db->table('bridging_outbox')->where('outbox_id', $id3)->update([
                            'status'            => 'BLOCKED_DEPENDENCY',
                            'last_error_masked' => "Menunggu outbox #{$id1} (DEAD_LETTER)",
                        ]);
                    }
                } catch (Throwable $e) {
                    log_message('warning', 'Titik2RealisticClinicalSeeder: lewati bridging_outbox (' . $e->getMessage() . ')');
                }
            }
        }

        // Suppress unused variable warning in strict analyzers
        unset($toBool);

        echo "\n[TITIK 2 REALISTIC SEEDER SELESAI] Master klinis realistis & skenario SIM-01 s.d. SIM-10 siap digunakan.\n";
    }
}
