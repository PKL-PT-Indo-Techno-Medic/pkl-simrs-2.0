<!DOCTYPE html>
<html lang="id">
<head>
    <?= $this->include('partials/tab_guard') ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc(\Config\SimrsBrand::pageTitle($title ?? 'Display TV Antrean Poliklinik')) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-dropdown.css?v=1') ?>">
    <style>
        :root {
            --dd-bg: #0f172a;
            --dd-text: #f8fafc;
            --dd-text-strong: #ffffff;
            --dd-placeholder: #cbd5e1;
            --dd-muted-text: #94a3b8;
            --dd-chevron-color: #cbd5e1;
            --dd-border: #334155;
            --dd-border-hover: #475569;
            --dd-panel-border: #1e293b;
            --dd-divider: #1e293b;
            --dd-item-hover: #1e293b;
            --dd-item-selected-bg: #172554;
            --dd-scrollbar-thumb: #475569;
            --dd-accent: #38bdf8;
            --dd-ring: rgba(56, 189, 248, 0.22);
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Segoe UI', system-ui, sans-serif; background: radial-gradient(circle at top, #0c1f3d 0%, #040a14 100%); color: #f8fafc; min-height: 100vh; display: flex; flex-direction: column; }
        header { background: rgba(11, 24, 46, 0.94); border-bottom: 1px solid rgba(148,163,184,.16); padding: 14px 32px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
        header h1 { margin: 0; font-size: 20px; color: #fff; }
        .sub { font-size: 12.5px; color: #94a3b8; }
        main { flex: 1; padding: 24px 32px; display: flex; flex-direction: column; gap: 20px; }
        .hero { border-radius: 18px; background: linear-gradient(125deg, #1d4ed8 0%, #0284c7 60%, #0ea5e9 100%); padding: 36px 44px; display: grid; grid-template-columns: 1fr 1fr; align-items: center; min-height: 280px; }
        .hero-num { font-family: Georgia, serif; font-size: clamp(58px, 7vw, 108px); font-weight: 800; color: #fff; text-align: center; border-right: 1px solid rgba(255,255,255,.25); }
        .hero-info { padding-left: 38px; }
        .hero-poli { font-family: Georgia, serif; font-size: clamp(26px, 2.8vw, 40px); font-weight: 700; margin: 8px 0; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 18px; }
        .tv-card { background: rgba(13, 27, 49, 0.92); border: 1px solid rgba(56,189,248,.18); border-radius: 14px; padding: 18px 22px; }
        .pill { display: inline-block; padding: 6px 12px; border-radius: 999px; background: #2563eb; color: #fff; font-weight: 700; font-size: 14px; margin: 4px 6px 4px 0; }
        select { background: #0f172a; color: #fff; border: 1px solid #334155; border-radius: 8px; padding: 7px 12px; }
    </style>
</head>
<body>
<header>
    <div>
        <h1>Display Informasi Antrean Poliklinik</h1>
        <div class="sub"><?= esc(\Config\SimrsBrand::FULL_NAME) ?> | <?= esc($rsNama) ?> | Monitor Nurse Station &amp; Ruang Periksa Dokter</div>
    </div>
    <div style="display:flex;align-items:center;gap:12px;">
        <select id="poliFilter" data-compact="true" onchange="location.href='<?= base_url('display-poli') ?>' + (this.value ? '?poli_id=' + this.value : '')">
            <option value="">Semua Poliklinik</option>
            <?php foreach ($poliOptions as $p): ?>
                <option value="<?= esc((string) $p['id']) ?>" <?= ($poliId === (int) $p['id']) ? 'selected' : '' ?>><?= esc($p['nama_poli']) ?></option>
            <?php endforeach; ?>
        </select>
        <strong id="clockEl" style="font-size:20px;font-variant-numeric:tabular-nums;">--:--:--</strong>
    </div>
</header>

<main>
    <section class="hero">
        <div class="hero-num" id="heroNum">---</div>
        <div class="hero-info">
            <div style="font-size:13px;letter-spacing:.08em;color:#e0f2fe;font-weight:700;">PANGGILAN POLIKLINIK</div>
            <div class="hero-poli" id="heroPoli">Menunggu panggilan perawat / dokter...</div>
            <div id="heroMeta" style="font-size:15px;color:#e0f2fe;">-</div>
        </div>
    </section>

    <section class="grid">
        <div class="tv-card">
            <div style="font-size:13px;font-weight:700;color:#38bdf8;margin-bottom:10px;">SEDANG DILAYANI (PERAWAT / DOKTER)</div>
            <div id="activeCalls">Memuat...</div>
        </div>
        <div class="tv-card">
            <div style="font-size:13px;font-weight:700;color:#38bdf8;margin-bottom:10px;">ANTRIAN MENUNGGU BERIKUTNYA</div>
            <div id="waitingList">Memuat...</div>
        </div>
    </section>
</main>

<script>
const poliId = <?= $poliId !== null ? (int) $poliId : 'null' ?>;
function esc(v) { return String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function tickClock() {
    const d = new Date();
    document.getElementById('clockEl').textContent = d.toTimeString().slice(0,8);
}
setInterval(tickClock, 1000); tickClock();

async function pollPoli() {
    try {
        const res = await fetch(`<?= base_url('api/display-poli/status') ?>${poliId ? `?poli_id=${poliId}` : ''}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-TAB-TOKEN': sessionStorage.getItem('simrs_tab_token') || '' },
            credentials: 'same-origin'
        });
        if (!res.ok) return;
        const snap = (await res.json()).data || {};
        const calls = snap.active_calls || [];
        const waits = snap.waiting_list || [];
        if (calls.length > 0) {
            const top = calls[0];
            document.getElementById('heroNum').textContent = top.nomor_antrean_poli;
            document.getElementById('heroPoli').textContent = top.nama_poli;
            document.getElementById('heroMeta').textContent = `${top.nama_dokter} | ${top.status_episode} (Panggilan ke-${top.jumlah_panggil})`;
        } else {
            document.getElementById('heroNum').textContent = '---';
            document.getElementById('heroPoli').textContent = 'Belum ada panggilan poli aktif';
            document.getElementById('heroMeta').textContent = '-';
        }
        document.getElementById('activeCalls').innerHTML = calls.length === 0 ? '<span style="color:#94a3b8;">Belum ada</span>' :
            calls.map(c => `<span class="pill">${esc(c.nomor_antrean_poli)} (${esc(c.status_episode)})</span>`).join('');
        document.getElementById('waitingList').innerHTML = waits.length === 0 ? '<span style="color:#94a3b8;">Tidak ada antrean menunggu</span>' :
            waits.map(w => `<span class="pill" style="background:#1e293b;border:1px solid #334155;">${esc(w.nomor_antrean_poli)} | ${esc(w.nama_poli)}</span>`).join('');
    } catch {}
}
pollPoli();
setInterval(pollPoli, 4000);
</script>
<script src="<?= base_url('assets/js/simrs-dropdown.js?v=1') ?>"></script>
</body>
</html>
