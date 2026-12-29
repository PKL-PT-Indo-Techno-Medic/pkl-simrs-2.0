<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="stats-grid" id="slaCards" style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));"></div>

<div class="form-grid" style="margin-top:16px;gap:16px;grid-template-columns: repeat(2, minmax(0, 1fr));">
    <div class="card card-panel" style="min-width:0;">
        <div class="card-header-blue"><span>Resep KLARIFIKASI Tertunda</span></div>
        <div class="card-panel-body">
            <div class="table-wrap">
                <table>
                    <thead><tr><th>No. Resep</th><th>Poli &amp; Dokter</th><th>Kategori &amp; Pesan</th></tr></thead>
                    <tbody id="klarBody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card card-panel" style="min-width:0;">
        <div class="card-header-blue"><span>Pending Sign RME (&lt; 24 Jam)</span></div>
        <div class="card-panel-body">
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Booking</th><th>Pasien &amp; Dokter</th><th>Durasi</th></tr></thead>
                    <tbody id="signBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card card-panel" style="margin-top:16px;">
    <div class="card-header-blue">
        <span>Eskalasi IGD dari Triase Perawat</span>
        <span id="igdCountBadge" class="badge badge-muted">0 kasus</span>
    </div>
    <div class="card-panel-body">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Booking</th><th>Pasien &amp; Poli Asal</th><th>Alasan Eskalasi &amp; Waktu</th></tr></thead>
                <tbody id="igdBody"></tbody>
            </table>
        </div>
    </div>
</div>

<div class="card card-panel" style="margin-top:16px;">
    <div class="card-header-blue">
        <span>Ringkasan Antrean Bridging Outbox</span>
        <a href="<?= base_url('admin/bridging-outbox') ?>" class="btn btn-sm" style="background:#fff;color:#1e88e5;">Buka Monitor Outbox →</a>
    </div>
    <div class="card-panel-body" id="outboxSummaryBox">Memuat...</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const esc = SimrsAdmin.escapeHtml;
async function loadSla() {
    const res = await SimrsAdmin.apiRequest('<?= base_url('api/admin/klinis-sla') ?>');
    const d = res.data || {};
    const segs = d.sla_segments || {};
    const labels = {
        T_tunggu_poli: 'Tunggu Poli (Check-in → Panggil)',
        T_layan_poli: 'Layan Poli (Panggil → Selesai)',
        T_siap_obat: 'Siap Obat (Order → Obat Siap)',
        T_tunggu_ambil_obat: 'Tunggu Ambil Obat (Siap → Serah)'
    };
    document.getElementById('slaCards').innerHTML = Object.entries(segs).map(([k, v]) => {
        const cls = v.avg_mnt > v.target_mnt ? 'kpi-indigo' : (v.avg_mnt > v.target_mnt * 0.8 ? 'kpi-cyan' : 'kpi-green');
        return `<div class="kpi-card ${cls}"><div class="kpi-top"><span>${esc(labels[k] || k)}</span></div><div class="kpi-number-row"><span class="kpi-number">${esc(v.avg_mnt)}</span><span class="kpi-unit">mnt (target ≤ ${esc(v.target_mnt)} mnt · n=${esc(v.count)})</span></div></div>`;
    }).join('');

    const klar = d.klarifikasi_tertunda || [];
    document.getElementById('klarBody').innerHTML = klar.length === 0
        ? '<tr><td colspan="3" style="text-align:center;color:#64748b;">Tidak ada klarifikasi tertunda.</td></tr>'
        : klar.map(r => `<tr><td><strong>${esc(r.no_resep)}</strong> (v${esc(r.versi_ke)})</td><td>${esc(r.nama_poli)} · ${esc(r.nama_dokter)}</td><td><span class="badge badge-danger">${esc(r.kategori)}</span> ${esc(r.pesan)}</td></tr>`).join('');

    const sign = d.pending_sign_rme || [];
    document.getElementById('signBody').innerHTML = sign.length === 0
        ? '<tr><td colspan="3" style="text-align:center;color:#64748b;">Semua RME telah di-Sign.</td></tr>'
        : sign.map(r => `<tr><td><strong>${esc(r.kode_booking)}</strong></td><td>${esc(r.nama_lengkap)} · ${esc(r.nama_dokter)}</td><td><span class="badge ${r.mendekati_24j ? 'badge-danger' : 'badge-warning'}">${esc(r.jam_berlalu)} jam</span></td></tr>`).join('');

    const igd = d.eskalasi_igd || [];
    const igdBadge = document.getElementById('igdCountBadge');
    if (igdBadge) {
        igdBadge.textContent = `${igd.length} kasus`;
        igdBadge.className = `badge ${igd.length > 0 ? 'badge-danger' : 'badge-success'}`;
    }
    document.getElementById('igdBody').innerHTML = igd.length === 0
        ? '<tr><td colspan="3" style="text-align:center;color:#64748b;">Tidak ada kasus eskalasi IGD.</td></tr>'
        : igd.map(r => `<tr><td><strong>${esc(r.kode_booking)}</strong></td><td>${esc(r.nama_lengkap)} (${esc(r.no_rm)})<div style="font-size:11.5px;color:#64748b;">${esc(r.nama_poli)}</div></td><td><span class="badge badge-danger">ESKALASI_IGD</span> ${esc(r.alasan_eskalasi_igd || '-')}<div style="font-size:11.5px;color:#64748b;">${esc(r.waktu_eskalasi_igd || '-')}</div></td></tr>`).join('');

    const ob = d.outbox_summary || {};
    document.getElementById('outboxSummaryBox').innerHTML = Object.entries(ob).map(([k, v]) =>
        `<span class="badge ${k === 'DEAD_LETTER' || k === 'BLOCKED_DEPENDENCY' ? 'badge-danger' : (k === 'SENT' ? 'badge-success' : 'badge-warning')}" style="margin-right:8px;">${esc(k)}: ${esc(v)}</span>`
    ).join('');
}
loadSla();
</script>
<?= $this->endSection() ?>
