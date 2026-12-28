<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Master ICD-9-CM (Klasifikasi Klinis Tindakan)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah ICD-9-CM</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari kode atau deskripsi tindakan...">
                <select id="filterVersi" class="select">
                    <option value="">Semua Versi</option>
                    <option value="ICD9_2010">ICD9_2010</option>
                    <option value="ICD9_IM">ICD9_IM</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="sortable" data-sort="kode_icd9">Kode ⇅</th>
                        <th class="sortable" data-sort="versi_kode">Versi &amp; IM ⇅</th>
                        <th>Deskripsi Tindakan</th>
                        <th class="sortable" data-sort="is_active">Status ⇅</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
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

<div class="modal-backdrop" id="formModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Tambah ICD-9-CM</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field"><label for="kode_icd9">Kode ICD-9-CM *</label><input type="text" id="kode_icd9" class="input" required></div>
                    <div class="form-field"><label for="versi_kode">Versi Kode *</label><select id="versi_kode" class="select"><option value="ICD9_2010">ICD9_2010</option><option value="ICD9_IM">ICD9_IM</option></select></div>
                    <div class="form-field full"><label for="deskripsi">Deskripsi *</label><input type="text" id="deskripsi" class="input" required></div>
                    <div class="form-field"><label><input type="checkbox" id="is_im"> Indonesia Modification (IM)</label></div>
                    <div class="form-field"><label><input type="checkbox" id="is_active" checked> Aktif</label></div>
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
const API_URL = '<?= base_url('master-klinis/tarif/api/icd9cm') ?>';
const esc = SimrsAdmin.escapeHtml;
const rowStore = new Map();

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { versi_kode: '#filterVersi' },
    defaultSort: 'kode_icd9',
    defaultDir: 'asc',
    colCount: 5,
    renderRow: (row) => {
        rowStore.set(Number(row.icd9_id), row);
        return `
            <tr>
                <td><strong><code>${esc(row.kode_icd9)}</code></strong></td>
                <td>${esc(row.versi_kode)} ${row.is_im ? '<span class="badge badge-warning">IM</span>' : ''}</td>
                <td>${esc(row.deskripsi)}</td>
                <td><span class="badge ${row.is_active ? 'badge-success' : 'badge-danger'}">${row.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.icd9_id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.icd9_id)})">${row.is_active ? 'Nonaktifkan' : 'Aktifkan'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah ICD-9-CM';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('is_active').checked = true;
    document.getElementById('formModal').classList.add('open');
});
window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah ICD-9-CM';
    document.getElementById('fieldId').value = r.icd9_id;
    document.getElementById('kode_icd9').value = r.kode_icd9;
    document.getElementById('versi_kode').value = r.versi_kode;
    document.getElementById('deskripsi').value = r.deskripsi;
    document.getElementById('is_im').checked = !!r.is_im;
    document.getElementById('is_active').checked = !!r.is_active;
    document.getElementById('formModal').classList.add('open');
};
window.toggleRow = async (id) => {
    const res = await SimrsAdmin.apiRequest(`${API_URL}/${id}/status`, { method: 'PATCH', body: {} });
    SimrsAdmin.toast(res.message);
    table.reload();
};
document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = {
        kode_icd9: document.getElementById('kode_icd9').value,
        versi_kode: document.getElementById('versi_kode').value,
        deskripsi: document.getElementById('deskripsi').value,
        is_im: document.getElementById('is_im').checked,
        is_active: document.getElementById('is_active').checked,
    };
    const res = await SimrsAdmin.apiRequest(id ? `${API_URL}/${id}` : API_URL, { method: id ? 'PUT' : 'POST', body });
    SimrsAdmin.toast(res.message);
    closeModal();
    table.reload();
});
</script>
<?= $this->endSection() ?>
