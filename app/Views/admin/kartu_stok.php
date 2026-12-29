<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Kartu Stok (mutasi_stok) &amp; Rekonsiliasi Batch</span>
        <button type="button" class="btn btn-sm" style="background:#fff;color:#1e88e5;display:inline-flex;align-items:center;gap:6px;" onclick="exportCsv()"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Export CSV</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari obat, batch, ref...">
                <select id="filterObat" class="select">
                    <option value="">Semua Obat / BHP</option>
                    <?php foreach ($obatList as $o): ?>
                        <option value="<?= esc((string) $o['obat_id']) ?>"><?= esc($o['nama_dagang']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="filterJenis" class="select">
                    <option value="">Semua Jenis Mutasi</option>
                    <option value="RESERVE">RESERVE</option>
                    <option value="DISPENSE_OUT">DISPENSE_OUT</option>
                    <option value="RELEASE_EXPIRED">RELEASE_EXPIRED</option>
                    <option value="RETUR_IN">RETUR_IN</option>
                </select>
                <input type="date" id="tglMulai" class="input">
                <input type="date" id="tglSelesai" class="input">
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Waktu</th><th>Obat &amp; Batch</th><th>Jenis Mutasi</th><th>Delta</th><th>Fisik / Terkunci</th><th>Ref &amp; Aktor</th></tr></thead>
                <tbody id="tableBody"></tbody>
            </table>
        </div>
        <div class="pagination-bar">
            <span id="metaInfo">Memuat...</span>
            <div class="pagination-controls">
                <button type="button" class="btn btn-outline btn-sm" id="btnPrev">← Sebelumnya</button>
                <button type="button" class="btn btn-outline btn-sm" id="btnNext">Berikutnya →</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const API_URL = '<?= base_url('api/admin/kartu-stok') ?>';
const esc = SimrsAdmin.escapeHtml;
SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { obat_id: '#filterObat', jenis_mutasi: '#filterJenis', tgl_mulai: '#tglMulai', tgl_selesai: '#tglSelesai' },
    defaultSort: 'mutasi_id',
    defaultDir: 'desc',
    colCount: 6,
    renderRow: (r) => `
        <tr>
            <td>${esc(r.created_at)}</td>
            <td><strong>${esc(r.nama_dagang)}</strong><div style="font-size:12px;color:#64748b;">Batch ${esc(r.no_batch)} | ED ${esc(r.tgl_kadaluarsa)}</div></td>
            <td><span class="badge badge-info">${esc(r.jenis_mutasi)}</span></td>
            <td><strong>${Number(r.qty_delta) > 0 ? '+' : ''}${esc(r.qty_delta)}</strong></td>
            <td>Fisik: ${esc(r.stok_fisik_sesudah)} | Lock: ${esc(r.stok_terkunci_sesudah)}</td>
            <td>${esc(r.ref_type)}#${esc(r.ref_id)}<div style="font-size:12px;color:#64748b;">${esc(r.actor_nama || '-')}</div></td>
        </tr>
    `
});
window.exportCsv = () => {
    const qs = new URLSearchParams({
        obat_id: document.getElementById('filterObat').value,
        jenis_mutasi: document.getElementById('filterJenis').value,
        tgl_mulai: document.getElementById('tglMulai').value,
        tgl_selesai: document.getElementById('tglSelesai').value,
        search: document.getElementById('searchInput').value.trim(),
    });
    window.location.href = `<?= base_url('api/admin/kartu-stok/export') ?>?${qs.toString()}`;
};
</script>
<?= $this->endSection() ?>
