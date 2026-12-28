<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Master Tarif Layanan (Jasa Konsul, Tindakan, BHP, Penunjang)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Tarif</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari kode layanan, nama layanan, ICD-9...">
                <select id="filterKat" class="select">
                    <option value="">Semua Kategori</option>
                    <option value="JASA_KONSUL">JASA_KONSUL</option>
                    <option value="TINDAKAN">TINDAKAN</option>
                    <option value="BHP">BHP</option>
                    <option value="PENUNJANG">PENUNJANG</option>
                </select>
                <select id="filterPenj" class="select">
                    <option value="">Semua Penjamin</option>
                    <option value="BPJS">BPJS</option>
                    <option value="UMUM">UMUM</option>
                    <option value="ASURANSI">ASURANSI</option>
                </select>
                <select id="filterStatus" class="select">
                    <option value="">Semua Status</option>
                    <option value="1">Aktif</option>
                    <option value="0">Nonaktif</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="sortable" data-sort="kode_layanan">Kode ⇅</th>
                        <th class="sortable" data-sort="nama_layanan">Nama Layanan ⇅</th>
                        <th class="sortable" data-sort="kategori">Kategori &amp; ICD-9 ⇅</th>
                        <th class="sortable" data-sort="jenis_penjamin">Penjamin &amp; Kelas ⇅</th>
                        <th class="sortable" data-sort="tarif_total">Total Tarif ⇅</th>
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
            <h3 id="modalTitle">Tambah Tarif Layanan</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field"><label for="kode_layanan">Kode Layanan *</label><input type="text" id="kode_layanan" class="input" required></div>
                    <div class="form-field"><label for="kategori">Kategori *</label><select id="kategori" class="select"><option value="JASA_KONSUL">JASA_KONSUL</option><option value="TINDAKAN">TINDAKAN</option><option value="BHP">BHP</option><option value="PENUNJANG">PENUNJANG</option></select></div>
                    <div class="form-field full"><label for="nama_layanan">Nama Layanan *</label><input type="text" id="nama_layanan" class="input" required></div>
                    <div class="form-field"><label for="kode_icd9_ref">Kode ICD-9-CM Ref</label><input type="text" id="kode_icd9_ref" class="input"></div>
                    <div class="form-field"><label for="jenis_penjamin">Penjamin *</label><select id="jenis_penjamin" class="select"><option value="BPJS">BPJS</option><option value="UMUM">UMUM</option><option value="ASURANSI">ASURANSI</option></select></div>
                    <div class="form-field"><label for="tarif_jasa_rs">Jasa RS (Rp)</label><input type="number" id="tarif_jasa_rs" class="input" value="0" min="0"></div>
                    <div class="form-field"><label for="tarif_jasa_medis">Jasa Medis (Rp)</label><input type="number" id="tarif_jasa_medis" class="input" value="0" min="0"></div>
                    <div class="form-field"><label for="berlaku_mulai">Berlaku Mulai *</label><input type="date" id="berlaku_mulai" class="input" value="<?= esc(date('Y-m-d')) ?>" min="<?= esc(date('Y-m-d')) ?>" required></div>
                    <div class="form-field"><label for="berlaku_sampai">Berlaku Sampai</label><input type="date" id="berlaku_sampai" class="input" min="<?= esc(date('Y-m-d')) ?>"></div>
                    <div class="form-field"><label><input type="checkbox" id="is_active" checked> Tarif Aktif</label></div>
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
const API_URL = '<?= base_url('master-klinis/tarif/api/layanan') ?>';
const esc = SimrsAdmin.escapeHtml;
const rowStore = new Map();

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { kategori: '#filterKat', jenis_penjamin: '#filterPenj', status: '#filterStatus' },
    defaultSort: 'kode_layanan',
    defaultDir: 'asc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.tarif_id), row);
        return `
            <tr>
                <td><strong><code>${esc(row.kode_layanan)}</code></strong></td>
                <td>${esc(row.nama_layanan)}</td>
                <td><span class="badge badge-info">${esc(row.kategori)}</span> <div style="font-size:12px;color:#64748b;">ICD-9: ${esc(row.kode_icd9_ref || '-')}</div></td>
                <td>${esc(row.jenis_penjamin)} · ${esc(row.kelas_rawat)}</td>
                <td><strong>Rp ${Number(row.tarif_total || 0).toLocaleString('id-ID')}</strong><div style="font-size:12px;color:#64748b;">RS ${Number(row.tarif_jasa_rs).toLocaleString('id-ID')} + Medis ${Number(row.tarif_jasa_medis).toLocaleString('id-ID')}</div></td>
                <td><span class="badge ${row.is_active ? 'badge-success' : 'badge-danger'}">${row.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.tarif_id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.tarif_id)})">${row.is_active ? 'Nonaktifkan' : 'Aktifkan'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Tarif Layanan';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('is_active').checked = true;
    document.getElementById('formModal').classList.add('open');
});
window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Tarif Layanan';
    document.getElementById('fieldId').value = r.tarif_id;
    document.getElementById('kode_layanan').value = r.kode_layanan;
    document.getElementById('kategori').value = r.kategori;
    document.getElementById('nama_layanan').value = r.nama_layanan;
    document.getElementById('kode_icd9_ref').value = r.kode_icd9_ref || '';
    document.getElementById('jenis_penjamin').value = r.jenis_penjamin;
    document.getElementById('tarif_jasa_rs').value = r.tarif_jasa_rs;
    document.getElementById('tarif_jasa_medis').value = r.tarif_jasa_medis;
    document.getElementById('berlaku_mulai').value = r.berlaku_mulai;
    document.getElementById('berlaku_sampai').value = r.berlaku_sampai || '';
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
        kode_layanan: document.getElementById('kode_layanan').value,
        kategori: document.getElementById('kategori').value,
        nama_layanan: document.getElementById('nama_layanan').value,
        kode_icd9_ref: document.getElementById('kode_icd9_ref').value,
        jenis_penjamin: document.getElementById('jenis_penjamin').value,
        tarif_jasa_rs: document.getElementById('tarif_jasa_rs').value,
        tarif_jasa_medis: document.getElementById('tarif_jasa_medis').value,
        berlaku_mulai: document.getElementById('berlaku_mulai').value,
        berlaku_sampai: document.getElementById('berlaku_sampai').value,
        is_active: document.getElementById('is_active').checked,
    };
    const res = await SimrsAdmin.apiRequest(id ? `${API_URL}/${id}` : API_URL, { method: id ? 'PUT' : 'POST', body });
    SimrsAdmin.toast(res.message);
    closeModal();
    table.reload();
});
</script>
<?= $this->endSection() ?>
