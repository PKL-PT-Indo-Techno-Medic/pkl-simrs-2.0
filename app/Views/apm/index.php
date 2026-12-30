<!DOCTYPE html>
<html lang="id">
<head>
    <?= $this->include('partials/tab_guard') ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-name" content="<?= esc(csrf_token()) ?>">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <meta name="csrf-header" content="<?= esc(config('Security')->headerName) ?>">
    <title><?= esc($title) ?> | <?= esc($rsNama) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= base_url('assets/img/favicon-32x32.png?v=2') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= base_url('assets/img/favicon-16x16.png?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= base_url('assets/img/apple-touch-icon.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-theme.css?v=1') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-dropdown.css?v=4') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-scale-airy.css?v=1') ?>">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: var(--simrs-font, 'Plus Jakarta Sans', 'Inter', 'Segoe UI', system-ui, sans-serif);
            background: var(--simrs-canvas, linear-gradient(145deg, #F6FBFA 0%, #ECF6F5 55%, #E8F4F3 100%));
            color: var(--simrs-ink, #0E2425);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        header {
            background: var(--simrs-pine, #0B3536);
            color: #FFFFFF;
            padding: 16px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
        }
        header h1 { margin: 0; font-size: 20px; font-weight: 700; letter-spacing: -0.02em; }
        .step-badge {
            background: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
            border: 1px solid rgba(255, 255, 255, 0.25);
            padding: 8px 16px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 14px;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }
        main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .kiosk-panel {
            background: var(--simrs-surface, #FFFFFF);
            color: var(--simrs-ink, #0E2425);
            width: 100%;
            max-width: 780px;
            border-radius: var(--radius-card, 20px);
            border: 1px solid var(--simrs-border, #E2EFEF);
            padding: 32px;
            box-shadow: var(--shadow-float, 0 14px 32px -6px rgba(11, 53, 54, 0.14));
        }
        .kiosk-title { margin: 0 0 8px; font-size: 26px; font-weight: 700; color: var(--simrs-ink, #0E2425); letter-spacing: -0.02em; }
        .kiosk-sub { margin: 0 0 24px; font-size: 16px; color: var(--simrs-body, #3D5455); }
        /* NFR-06: Target sentuh minimal 48px-56px, kontras tinggi */
        .kiosk-btn {
            min-width: 48px;
            min-height: 58px;
            padding: 14px 24px;
            border-radius: 999px;
            border: 1.5px solid transparent;
            font-family: inherit;
            font-size: 17px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
            width: 100%;
            transition: background-color 150ms ease, border-color 150ms ease;
        }
        .kiosk-btn-primary { background: var(--simrs-pine, #0B3536); color: #FFFFFF; }
        .kiosk-btn-primary:hover { background: var(--simrs-pine-hover, #134A4B); }
        .kiosk-btn-secondary { background: var(--simrs-teal, #227C76); color: #FFFFFF; }
        .kiosk-btn-secondary:hover { background: var(--simrs-teal-hover, #1B6661); }
        .kiosk-btn-warning { background: var(--simrs-warning-bg, #FFFBEB); color: var(--simrs-warning-tx, #92400E); border-color: var(--simrs-warning-bd, #FCD34D); }
        .kiosk-btn-outline { background: #FFFFFF; color: var(--simrs-ink, #0E2425); border-color: var(--simrs-border-strong, #CBE0DF); }
        .kiosk-btn-outline:hover { background: var(--simrs-surface-soft, #F2F8F7); }
        .kiosk-input {
            width: 100%;
            min-height: 60px;
            font-family: inherit;
            font-size: 22px;
            font-variant-numeric: tabular-nums;
            padding: 12px 18px;
            border: 2px solid var(--simrs-pine, #0B3536);
            border-radius: 14px;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: var(--simrs-ink, #0E2425);
            background: var(--simrs-surface-soft, #F2F8F7);
        }
        .kiosk-input:focus {
            outline: none;
            background: #FFFFFF;
            border-color: var(--simrs-teal, #227C76);
            box-shadow: 0 0 0 4px var(--simrs-teal-ring, rgba(34, 124, 118, 0.22));
        }
        .keypad {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin: 16px 0;
        }
        .key-btn {
            min-height: 56px;
            min-width: 56px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-family: inherit;
            font-size: 22px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            border: 1.5px solid var(--simrs-border-strong, #CBE0DF);
            border-radius: 12px;
            background: var(--simrs-surface-soft, #F2F8F7);
            color: var(--simrs-ink, #0E2425);
            cursor: pointer;
        }
        .key-btn:active { background: var(--simrs-teal-soft, #E0F2F0); }
        .step-section { display: none; }
        .step-section.active { display: block; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .summary-box {
            background: var(--simrs-surface-soft, #F2F8F7);
            border: 1.5px solid var(--simrs-border-strong, #CBE0DF);
            border-radius: 14px;
            padding: 18px 20px;
            font-size: 16.5px;
            line-height: 1.7;
            margin-bottom: 20px;
            font-variant-numeric: tabular-nums;
        }
        .status-banner {
            padding: 18px 20px;
            border-radius: 14px;
            font-size: 16.5px;
            line-height: 1.55;
            margin-bottom: 18px;
            border: 1.5px solid;
        }
        .banner-201 { background: var(--simrs-success-bg, #E6F7F1); border-color: var(--simrs-success-bd, #A7E3CE); color: var(--simrs-success-tx, #0F5C47); }
        .banner-202 { background: var(--simrs-warning-bg, #FFFBEB); border-color: var(--simrs-warning-bd, #FCD34D); color: var(--simrs-warning-tx, #92400E); }
        .banner-409 { background: var(--simrs-warning-bg, #FFFBEB); border-color: var(--simrs-warning-bd, #FCD34D); color: var(--simrs-warning-tx, #92400E); }
        .banner-422 { background: var(--simrs-danger-bg, #FEF2F2); border-color: var(--simrs-danger-bd, #FCA5A5); color: var(--simrs-danger-tx, #991B1B); }
        @media (max-width: 680px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-onboarding.css?v=4') ?>">
</head>
<body class="role-apm_kiosk" data-simrs-role="APM_KIOSK">
<header>
    <div style="display:flex;align-items:center;gap:12px;">
        <img src="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>" alt="Logo Anu Medicine Internasional" width="38" height="38" style="display:block;border-radius:9px;flex-shrink:0;">
        <h1><?= esc($rsNama) ?> - Anjungan Pendaftaran Mandiri (APM)</h1>
    </div>
    <div class="step-badge" id="stepIndicator">Langkah 1 dari 4</div>
</header>

<main>
    <div class="kiosk-panel">
        <!-- LANGKAH 1: PILIH CHECK-IN / PASIEN BARU -->
        <section id="step1" class="step-section active">
            <h2 class="kiosk-title">Selamat Datang</h2>
            <p class="kiosk-sub">Silakan sentuh pilihan layanan Anda di bawah ini:</p>
            <div style="display:flex;flex-direction:column;gap:16px;">
                <button type="button" class="kiosk-btn kiosk-btn-primary" style="min-height:92px;font-size:24px;" onclick="goStep(2)">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    CHECK-IN PASIEN LAMA (SUDAH DAFTAR)
                </button>
                <a href="<?= base_url('antrean-tiket') ?>" class="kiosk-btn kiosk-btn-secondary" style="min-height:76px;font-size:20px;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/></svg>
                    PASIEN BARU / ESKALASI LOKET ADMISI
                </a>
            </div>
        </section>

        <!-- LANGKAH 2: SCAN QR / KETIK NOMOR BPJS ATAU KODE BOOKING -->
        <section id="step2" class="step-section">
            <h2 class="kiosk-title">Pindai QR atau Ketik Nomor BPJS / Kode Booking</h2>
            <p class="kiosk-sub">Arahkan kartu QR ke pemindai atau ketik angka di layar:</p>

            <input type="text" id="apmScanInput" class="kiosk-input" placeholder="Kode Booking atau 13 digit No. BPJS" autocomplete="off">

            <div class="keypad">
                <button type="button" class="key-btn" onclick="appendKey('1')">1</button>
                <button type="button" class="key-btn" onclick="appendKey('2')">2</button>
                <button type="button" class="key-btn" onclick="appendKey('3')">3</button>
                <button type="button" class="key-btn" onclick="appendKey('4')">4</button>
                <button type="button" class="key-btn" onclick="appendKey('5')">5</button>
                <button type="button" class="key-btn" onclick="appendKey('6')">6</button>
                <button type="button" class="key-btn" onclick="appendKey('7')">7</button>
                <button type="button" class="key-btn" onclick="appendKey('8')">8</button>
                <button type="button" class="key-btn" onclick="appendKey('9')">9</button>
                <button type="button" class="key-btn" onclick="clearInput()">HAPUS</button>
                <button type="button" class="key-btn" onclick="appendKey('0')">0</button>
                <button type="button" class="key-btn" aria-label="Hapus satu karakter" onclick="backspaceInput()"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 5H9l-7 7 7 7h11a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2Z"/><path d="m18 9-6 6"/><path d="m12 9 6 6"/></svg></button>
            </div>

            <div id="lookupError" class="status-banner banner-422" style="display:none;"></div>

            <div class="grid-2">
                <button type="button" class="kiosk-btn kiosk-btn-outline" onclick="goStep(1)"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg> Kembali</button>
                <button type="button" class="kiosk-btn kiosk-btn-primary" onclick="lookupReservation()">Lanjut Cari Data <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></button>
            </div>
        </section>

        <!-- LANGKAH 3: KONFIRMASI DATA KUNJUNGAN -->
        <section id="step3" class="step-section">
            <h2 class="kiosk-title">Konfirmasi Data Kunjungan Anda</h2>
            <p class="kiosk-sub">Periksa kesesuaian nama, poliklinik, dan dokter tujuan Anda:</p>

            <div id="confirmSummary" class="summary-box"></div>

            <!-- Skrining Visual & Risiko Cepat Mandiri (Non-Klinis, APK/PPI) -->
            <div id="apmSkriningBox" style="background:var(--simrs-surface-soft, #F2F8F7);border:1px solid var(--simrs-border, #E2EFEF);border-radius:16px;padding:16px;margin-bottom:20px;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap;">
                    <div style="font-size:16px;font-weight:700;color:var(--simrs-ink, #0E2425);">Cek Kondisi Cepat Sebelum Check-In (Opsional)</div>
                    <span id="apmSvBadge" style="padding:4px 12px;border-radius:999px;font-size:13px;font-weight:700;background:#E6F7F1;color:#0F5C47;border:1px solid #A7E3CE;">Normal - Reguler</span>
                </div>
                <div style="font-size:14px;color:var(--simrs-body, #3D5455);margin-bottom:12px;">Sentuh kotak yang sesuai kondisi Anda saat ini (bukan pemeriksaan dokter):</div>
                <div class="grid-2" style="gap:10px;">
                    <label style="display:flex;gap:10px;align-items:flex-start;min-height:56px;padding:12px 14px;border:1.5px solid #FCA5A5;background:#FEF2F2;border-radius:12px;cursor:pointer;color:#991B1B;font-size:15px;">
                        <input type="checkbox" id="apmSvGawat" style="width:22px;height:22px;margin-top:2px;flex-shrink:0;">
                        <span><strong>Sesak Berat / Nyeri Dada / Pendarahan</strong><br><small>Perlu langsung ke IGD</small></span>
                    </label>
                    <label style="display:flex;gap:10px;align-items:flex-start;min-height:56px;padding:12px 14px;border:1.5px solid #FCD34D;background:#FFFBEB;border-radius:12px;cursor:pointer;color:#92400E;font-size:15px;">
                        <input type="checkbox" id="apmSvInfeksi" style="width:22px;height:22px;margin-top:2px;flex-shrink:0;">
                        <span><strong>Demam / Batuk / Ruam Menular</strong><br><small>Petugas akan siapkan masker</small></span>
                    </label>
                    <label style="display:flex;gap:10px;align-items:flex-start;min-height:56px;padding:12px 14px;border:1.5px solid #CBE0DF;background:#FFFFFF;border-radius:12px;cursor:pointer;color:#0E2425;font-size:15px;">
                        <input type="checkbox" id="apmSvLemah" style="width:22px;height:22px;margin-top:2px;flex-shrink:0;">
                        <span><strong>Tampak Lemah / Sulit Berjalan</strong><br><small>Prioritas kursi roda / antrean</small></span>
                    </label>
                    <label style="display:flex;gap:10px;align-items:flex-start;min-height:56px;padding:12px 14px;border:1.5px solid #CBE0DF;background:#FFFFFF;border-radius:12px;cursor:pointer;color:#0E2425;font-size:15px;">
                        <input type="checkbox" id="apmSvLuka" style="width:22px;height:22px;margin-top:2px;flex-shrink:0;">
                        <span><strong>Luka / Keseleo Ringan</strong><br><small>Non-gawat darurat</small></span>
                    </label>
                </div>
                <div id="apmSvAlert" class="status-banner banner-422" style="display:none;margin:12px 0 0;font-size:15px;"></div>
            </div>

            <div class="grid-2">
                <button type="button" class="kiosk-btn kiosk-btn-outline" onclick="goStep(2)"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg> Ganti Kode</button>
                <button type="button" class="kiosk-btn kiosk-btn-primary" id="btnConfirmCheckin" onclick="submitCheckin()">
                    KONFIRMASI &amp; CHECK-IN SEKARANG
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                </button>
            </div>
        </section>

        <!-- LANGKAH 4: HASIL CHECK-IN (CETAK ANTREAN/SEP ATAU FALLBACK ESKALASI) -->
        <section id="step4" class="step-section">
            <h2 class="kiosk-title" id="resultTitle">Hasil Check-In</h2>
            <div id="resultBanner" class="status-banner"></div>
            <div id="resultDetails" class="summary-box" style="display:none;"></div>

            <div class="grid-2" id="resultActions">
                <button type="button" class="kiosk-btn kiosk-btn-outline" onclick="resetKiosk()">Selesai / Kembali ke Awal</button>
                <button type="button" class="kiosk-btn kiosk-btn-primary" id="btnPrintSlip" onclick="window.print()" style="display:none;"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak Antrean &amp; SEP</button>
                <a href="<?= base_url('antrean-tiket') ?>" class="kiosk-btn kiosk-btn-warning" id="btnGoEscalation" style="display:none;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/></svg>
                    Ambil Tiket Loket Eskalasi
                </a>
            </div>
        </section>
    </div>
</main>

<div id="apmConfig" hidden
     data-lookup-url="<?= esc(base_url('api/apm/lookup'), 'attr') ?>"
     data-checkin-url="<?= esc(base_url('api/apm/checkin'), 'attr') ?>"
     data-skrining-url="<?= esc(base_url('api/apm/skrining-visual'), 'attr') ?>"></div>
<script src="<?= base_url('assets/js/simrs-ajax.js?v=1') ?>"></script>
<script src="<?= base_url('assets/js/admin-table.js') ?>"></script>
<script src="<?= base_url('assets/js/simrs-onboarding.js?v=1') ?>"></script>
<script>
const esc = SimrsAdmin.escapeHtml;
const apmCfg = document.getElementById('apmConfig').dataset;
let currentBooking = null;

function goStep(n) {
    document.querySelectorAll('.step-section').forEach((s) => s.classList.remove('active'));
    document.getElementById(`step${n}`).classList.add('active');
    document.getElementById('stepIndicator').textContent = `Langkah ${n} dari 4`;
    if (n === 2) {
        document.getElementById('lookupError').style.display = 'none';
        setTimeout(() => document.getElementById('apmScanInput').focus(), 50);
    }
}

function appendKey(ch) {
    const el = document.getElementById('apmScanInput');
    el.value += ch;
    el.focus();
}
function backspaceInput() {
    const el = document.getElementById('apmScanInput');
    el.value = el.value.slice(0, -1);
    el.focus();
}
function clearInput() {
    const el = document.getElementById('apmScanInput');
    el.value = '';
    el.focus();
}

// USB HID QR Scanner keyboard-wedge listener (capture cepat <80ms per karakter hingga Enter pada Langkah 2)
let hidBuffer = '';
let hidLastTs = 0;
document.addEventListener('keydown', (e) => {
    const step2Active = document.getElementById('step2').classList.contains('active');
    if (!step2Active) return;
    if (document.activeElement === document.getElementById('apmScanInput')) return;

    const now = performance.now();
    if (now - hidLastTs > 120) {
        hidBuffer = '';
    }
    hidLastTs = now;

    if (e.key === 'Enter' && hidBuffer.length >= 4) {
        e.preventDefault();
        document.getElementById('apmScanInput').value = hidBuffer;
        hidBuffer = '';
        lookupReservation();
    } else if (e.key.length === 1) {
        hidBuffer += e.key;
    }
});

document.getElementById('apmScanInput').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
        e.preventDefault();
        lookupReservation();
    }
});

async function lookupReservation() {
    const code = document.getElementById('apmScanInput').value.trim();
    const errBox = document.getElementById('lookupError');
    errBox.style.display = 'none';

    if (!code) {
        errBox.textContent = 'Silakan pindai QR Kode Booking atau masukkan Nomor Kartu BPJS.';
        errBox.style.display = 'block';
        return;
    }

    try {
        const res = await SimrsAdmin.apiRequest(apmCfg.lookupUrl, {
            method: 'POST',
            body: { scan_code: code }
        });
        currentBooking = res.data || {};
        document.getElementById('confirmSummary').innerHTML = `
            <div><strong>Kode Booking:</strong> ${esc(currentBooking.kode_booking || code)}</div>
            <div><strong>Nama Pasien:</strong> ${esc(currentBooking.nama_lengkap || '-')}</div>
            <div><strong>No. RM:</strong> ${esc(currentBooking.no_rm || '-')}</div>
            <div><strong>Poliklinik:</strong> ${esc(currentBooking.nama_poli || '-')}</div>
            <div><strong>Dokter:</strong> ${esc(currentBooking.nama_dokter || '-')}</div>
            <div><strong>Tanggal Periksa:</strong> ${esc(currentBooking.tgl_periksa || '-')}</div>
        `;
        goStep(3);
    } catch (err) {
        errBox.innerHTML = `${esc(err.message)} <br><small>Jika belum mendaftar daring, silakan ambil tiket di Loket Admisi.</small>`;
        errBox.style.display = 'block';
    }
}

function updateApmSvPreview() {
    const gawat = document.getElementById('apmSvGawat').checked;
    const inf   = document.getElementById('apmSvInfeksi').checked;
    const lemah = document.getElementById('apmSvLemah').checked;
    const luka  = document.getElementById('apmSvLuka').checked;
    const badge = document.getElementById('apmSvBadge');
    const alertBox = document.getElementById('apmSvAlert');

    if (gawat) {
        badge.textContent = 'MERAH - Segera ke IGD';
        badge.style.cssText = 'padding:4px 12px;border-radius:999px;font-size:13px;font-weight:700;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;';
        alertBox.style.display = 'block';
        alertBox.innerHTML = '<strong>PERINGATAN GAWAT DARURAT:</strong> Mohon segera menuju <strong>IGD</strong> atau panggil petugas di lobi. Jangan menunggu di antrean poli reguler.';
    } else if (inf || lemah || luka) {
        badge.textContent = inf ? 'KUNING - Isolasi PPI / Prioritas' : 'KUNING - Prioritas';
        badge.style.cssText = 'padding:4px 12px;border-radius:999px;font-size:13px;font-weight:700;background:#fffbeb;color:#b45309;border:1px solid #fde68a;';
        alertBox.style.display = 'none';
    } else {
        badge.textContent = 'HIJAU - Reguler';
        badge.style.cssText = 'padding:4px 12px;border-radius:999px;font-size:13px;font-weight:700;background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;';
        alertBox.style.display = 'none';
    }
}
['apmSvGawat', 'apmSvInfeksi', 'apmSvLemah', 'apmSvLuka'].forEach((id) => {
    document.getElementById(id)?.addEventListener('change', updateApmSvPreview);
});

async function submitCheckin() {
    if (!currentBooking || !currentBooking.kode_booking) return;
    const gawat = document.getElementById('apmSvGawat').checked;
    if (gawat && !window.confirm('PERINGATAN MERAH: Kondisi Anda mengarah ke layanan gawat darurat.\n\nSebaiknya segera menuju IGD. Tetap lanjutkan check-in poli dengan flag MERAH ke perawat?')) {
        return;
    }
    const banner = document.getElementById('resultBanner');
    const details = document.getElementById('resultDetails');
    const btnPrint = document.getElementById('btnPrintSlip');
    const btnEsc = document.getElementById('btnGoEscalation');

    btnPrint.style.display = 'none';
    btnEsc.style.display = 'none';
    details.style.display = 'none';

    try {
        const res = await SimrsAdmin.apiRequest(apmCfg.checkinUrl, {
            method: 'POST',
            body: { kode_booking: currentBooking.kode_booking }
        });
        const d = res.data || {};
        const regId = Number(d.registrasi_id || currentBooking.registrasi_id || 0);
        let svNote = '';
        if (regId > 0) {
            try {
                const svRes = await SimrsAdmin.apiRequest(apmCfg.skriningUrl, {
                    method: 'POST',
                    body: {
                        registrasi_id: regId,
                        tanda_gawat_darurat: gawat,
                        gejala_infeksi_ppi: document.getElementById('apmSvInfeksi').checked,
                        tampak_lemah_risiko_jatuh: document.getElementById('apmSvLemah').checked,
                        riwayat_luka_trauma: document.getElementById('apmSvLuka').checked,
                        konfirmasi_tetap_simpan: gawat,
                    },
                });
                const svHasil = svRes.data?.hasil || {};
                svNote = `<div><strong>Skrining Awal:</strong> ${esc(svHasil.tingkat_urgensi || 'HIJAU')} - ${esc(svHasil.instruksi_petugas || '')}</div>`;
            } catch (_) {
                // Skrining mandiri non-blocking agar check-in APM yang sudah sukses tetap tercetak
            }
        }
        if (res.http_status === 202) {
            document.getElementById('resultTitle').textContent = 'Check-In Berhasil (SEP Diproses Otomatis)';
            banner.className = 'status-banner banner-202';
            banner.innerHTML = `<strong>Antrean Anda SUDAH TERCATAT!</strong><br>${esc(res.message)}<br>Silakan langsung menuju ruang tunggu poliklinik.`;
        } else {
            document.getElementById('resultTitle').textContent = 'Check-In Berhasil - Silakan Cetak';
            banner.className = 'status-banner banner-201';
            banner.innerHTML = `<strong>Check-In Selesai!</strong><br>${esc(res.message)}`;
        }
        details.style.display = 'block';
        details.innerHTML = `
            <div><strong>No. Antrean Poli:</strong> ${esc(d.nomor_antrean || '-')}</div>
            <div><strong>No. Rawat:</strong> ${esc(d.no_rawat || '-')}</div>
            <div><strong>Nomor SEP BPJS:</strong> ${esc(d.no_sep || 'Menunggu sinkronisasi otomatis')}</div>
            ${svNote}
        `;
        btnPrint.style.display = 'inline-flex';
        goStep(4);
    } catch (err) {
        if (err.status === 409) {
            document.getElementById('resultTitle').textContent = 'Jadwal Penuh atau Sudah Terdaftar';
            banner.className = 'status-banner banner-409';
            banner.innerHTML = `<strong>${esc(err.message)}</strong><br>Silakan hubungi petugas loket untuk penjadwalan ulang.`;
            btnEsc.style.display = 'inline-flex';
        } else {
            document.getElementById('resultTitle').textContent = 'Perlu Bantuan Loket Eskalasi';
            banner.className = 'status-banner banner-422';
            banner.innerHTML = `<strong>${esc(err.message)}</strong><br>Mohon sentuh tombol di bawah untuk mengambil tiket <strong>Loket Eskalasi BPJS</strong>.`;
            btnEsc.style.display = 'inline-flex';
        }
        goStep(4);
    }
}

function resetKiosk() {
    currentBooking = null;
    ['apmSvGawat', 'apmSvInfeksi', 'apmSvLemah', 'apmSvLuka'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.checked = false;
    });
    updateApmSvPreview();
    clearInput();
    goStep(1);
}
</script>
</body>
</html>
