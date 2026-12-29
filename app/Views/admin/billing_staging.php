<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue"><span>Preview Tagihan Staging (billing_charges_draft)</span></div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari booking, No. RM, deskripsi...">
                <select id="filterSumber" class="select">
                    <option value="">Semua Sumber Biaya</option>
                    <option value="JASA_KONSUL">JASA_KONSUL</option>
                    <option value="TINDAKAN_POLI">TINDAKAN_POLI</option>
                    <option value="BHP_POLI">BHP_POLI</option>
                    <option value="OBAT_FARMASI">OBAT_FARMASI</option>
                </select>
                <select id="filterStatus" class="select">
                    <option value="">Semua Status</option>
                    <option value="DRAFT">DRAFT</option>
                    <option value="READY_FOR_CASHIER">READY_FOR_CASHIER</option>
                    <option value="POSTED">POSTED</option>
                    <option value="VOID">VOID</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Booking &amp; Pasien</th><th>Sumber Modul</th><th>Deskripsi</th><th>Qty x Harga</th><th>Subtotal</th><th>Status</th></tr></thead>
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
const esc = SimrsAdmin.escapeHtml;
SimrsAdmin.createServerTable({
    endpoint: '<?= base_url('api/admin/billing-staging') ?>',
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { sumber_modul: '#filterSumber', status: '#filterStatus' },
    defaultSort: 'charge_id',
    defaultDir: 'desc',
    colCount: 6,
    renderRow: (r) => `
        <tr>
            <td><strong>${esc(r.kode_booking)}</strong><div style="font-size:12px;color:#64748b;">${esc(r.nama_lengkap)} (${esc(r.no_rm)}) | ${esc(r.jenis_penjamin)}</div></td>
            <td><span class="badge badge-info">${esc(r.sumber_modul)}</span></td>
            <td>${esc(r.deskripsi)}</td>
            <td>${esc(r.qty)} × Rp ${Number(r.harga_satuan).toLocaleString('id-ID')}</td>
            <td><strong>Rp ${Number(r.subtotal).toLocaleString('id-ID')}</strong></td>
            <td><span class="badge ${r.status === 'VOID' ? 'badge-danger' : (r.status === 'READY_FOR_CASHIER' ? 'badge-success' : 'badge-warning')}">${esc(r.status)}</span></td>
        </tr>
    `
});
</script>
<?= $this->endSection() ?>
