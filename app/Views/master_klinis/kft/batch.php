<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-clean">
        <span>Master Batch Stok FEFO</span>
        <button type="button" class="btn btn-primary btn-sm" id="btnAdd">+ Tambah Batch</button>
    </div>
    <div class="card-panel-body">
        <div class="simrs-toolbar-inline">
            <input type="text" id="searchInput" class="input simrs-input-pill" placeholder="Cari nomor batch, nama obat, KFA...">
                <select id="filterKategori" class="select">
                    <option value="">Semua Kategori</option>
                    <option value="OBAT">OBAT</option>
                    <option value="BHP">BHP</option>
                </select>
                <select id="perPageSelect" class="select">
                    <option value="20" selected>20 / hal</option>
                    <option value="50">50 / hal</option>
                </select>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Obat / BHP</th>
                        <th>No. Batch &amp; Depo</th>
                        <th class="sortable" data-sort="tgl_kadaluarsa">Tgl Kadaluarsa ⇅</th>
                        <th class="sortable simrs-num-right" data-sort="stok_fisik">Stok Fisik ⇅</th>
                        <th class="sortable simrs-num-right" data-sort="stok_terkunci">Terkunci ⇅</th>
                        <th class="simrs-num-right">Tersedia</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody id="tableBody"></tbody>
            </table>
        </div>
        <div class="pagination-bar">
            <span id="metaInfo">Memuat...</span>
            <div class="pagination-controls">
                <button type="button" class="btn btn-outline btn-sm" id="btnPrev">Sebelumnya</button>
                <button type="button" class="btn btn-outline btn-sm" id="btnNext">Berikutnya</button>
            </div>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="formModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Tambah Batch FEFO</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="obat_id">Item Obat / BHP</label>
                        <select id="obat_id" class="select" required>
                            <?php foreach ($obatList as $o): ?>
                                <option value="<?= esc((string) $o['obat_id']) ?>">[<?= esc($o['kategori_item']) ?>] <?= esc($o['nama_dagang']) ?> (<?= esc($o['kode_kfa'] ?? '-') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field"><label for="depo_id">Depo ID</label><input type="number" id="depo_id" class="input" value="1" min="1"></div>
                    <div class="form-field"><label for="no_batch">Nomor Batch</label><input type="text" id="no_batch" class="input" required></div>
                    <div class="form-field"><label for="tgl_kadaluarsa">Tanggal Kadaluarsa</label><input type="date" id="tgl_kadaluarsa" class="input" min="<?= esc(date('Y-m-d')) ?>" required></div>
                    <div class="form-field"><label for="stok_fisik">Stok Fisik</label><input type="number" id="stok_fisik" class="input" min="0" required></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const API_URL = '<?= base_url('master-klinis/kft/api/batch') ?>';
const esc = SimrsAdmin.escapeHtml;
const rowStore = new Map();

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { kategori_item: '#filterKategori' },
    defaultSort: 'tgl_kadaluarsa',
    defaultDir: 'asc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.batch_id), row);
        return `
            <tr>
                <td><strong>${esc(row.nama_dagang)}</strong><div style="font-size:12px;color:#64748b;">${esc(row.kategori_item)} | ${esc(row.satuan)}</div></td>
                <td><code>${esc(row.no_batch)}</code><div style="font-size:12px;color:#64748b;">Depo ${esc(row.depo_id)}</div></td>
                <td class="simrs-num">${esc(row.tgl_kadaluarsa)}</td>
                <td class="simrs-num-right">${esc(row.stok_fisik)}</td>
                <td class="simrs-num-right">${esc(row.stok_terkunci)}</td>
                <td class="simrs-num-right"><strong>${esc(row.stok_tersedia)}</strong></td>
                <td><button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.batch_id)})">Ubah</button></td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Batch FEFO';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('obat_id').disabled = false;
    document.getElementById('no_batch').disabled = false;
    document.getElementById('formModal').classList.add('open');
});
window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Batch FEFO';
    document.getElementById('fieldId').value = r.batch_id;
    document.getElementById('obat_id').value = r.obat_id;
    document.getElementById('obat_id').disabled = true;
    document.getElementById('depo_id').value = r.depo_id;
    document.getElementById('no_batch').value = r.no_batch;
    document.getElementById('no_batch').disabled = true;
    document.getElementById('tgl_kadaluarsa').value = r.tgl_kadaluarsa;
    document.getElementById('stok_fisik').value = r.stok_fisik;
    document.getElementById('formModal').classList.add('open');
};
document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = {
        obat_id: document.getElementById('obat_id').value,
        depo_id: document.getElementById('depo_id').value,
        no_batch: document.getElementById('no_batch').value,
        tgl_kadaluarsa: document.getElementById('tgl_kadaluarsa').value,
        stok_fisik: document.getElementById('stok_fisik').value,
    };
    try {
        const res = await SimrsAdmin.apiRequest(id ? `${API_URL}/${id}` : API_URL, { method: id ? 'PUT' : 'POST', body });
        SimrsAdmin.toast(res.message);
        closeModal();
        table.reload();
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});
</script>
<?= $this->endSection() ?>
