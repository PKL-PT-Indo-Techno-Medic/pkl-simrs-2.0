<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Master Referensi TTV Berbasis Ambang Usia (Hari)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Referensi TTV</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari parameter atau satuan...">
                <select id="filterParam" class="select">
                    <option value="">Semua Parameter</option>
                    <option value="SISTOL">SISTOL</option>
                    <option value="DIASTOL">DIASTOL</option>
                    <option value="NADI">NADI</option>
                    <option value="SUHU">SUHU</option>
                    <option value="RR">RR</option>
                    <option value="SPO2">SPO2</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="sortable" data-sort="parameter">Parameter ⇅</th>
                        <th class="sortable" data-sort="usia_min_hari">Rentang Usia (Hari) ⇅</th>
                        <th>Kritis Rendah</th>
                        <th>Normal (Min – Max)</th>
                        <th>Kritis Tinggi</th>
                        <th class="sortable" data-sort="status_aktif">Status ⇅</th>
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
            <h3 id="modalTitle">Tambah Referensi TTV</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field"><label for="parameter">Parameter *</label><select id="parameter" class="select"><option value="SISTOL">SISTOL</option><option value="DIASTOL">DIASTOL</option><option value="NADI">NADI</option><option value="SUHU">SUHU</option><option value="RR">RR</option><option value="SPO2">SPO2</option></select></div>
                    <div class="form-field"><label for="satuan">Satuan *</label><input type="text" id="satuan" class="input" value="mmHg" required></div>
                    <div class="form-field"><label for="usia_min_hari">Usia Min (Hari)</label><input type="number" id="usia_min_hari" class="input" value="0" required></div>
                    <div class="form-field"><label for="usia_max_hari">Usia Max (Hari)</label><input type="number" id="usia_max_hari" class="input" value="36500" required></div>
                    <div class="form-field"><label for="kritis_rendah">Kritis Rendah</label><input type="number" id="kritis_rendah" class="input" step="0.01"></div>
                    <div class="form-field"><label for="kritis_tinggi">Kritis Tinggi</label><input type="number" id="kritis_tinggi" class="input" step="0.01"></div>
                    <div class="form-field"><label for="normal_min">Normal Min *</label><input type="number" id="normal_min" class="input" step="0.01" required></div>
                    <div class="form-field"><label for="normal_max">Normal Max *</label><input type="number" id="normal_max" class="input" step="0.01" required></div>
                    <div class="form-field"><label><input type="checkbox" id="status_aktif" checked> Aktif</label></div>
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
const API_URL = '<?= base_url('master-klinis/tarif/api/referensi-ttv') ?>';
const esc = SimrsAdmin.escapeHtml;
const rowStore = new Map();

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { parameter: '#filterParam' },
    defaultSort: 'parameter',
    defaultDir: 'asc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.ref_ttv_id), row);
        return `
            <tr>
                <td><strong>${esc(row.parameter)}</strong> (${esc(row.satuan)})</td>
                <td>${esc(row.usia_min_hari)} – ${esc(row.usia_max_hari)} hr</td>
                <td>${row.kritis_rendah !== null ? `<span class="badge badge-danger">${esc(row.kritis_rendah)}</span>` : '-'}</td>
                <td>${esc(row.normal_min)} – ${esc(row.normal_max)}</td>
                <td>${row.kritis_tinggi !== null ? `<span class="badge badge-danger">${esc(row.kritis_tinggi)}</span>` : '-'}</td>
                <td><span class="badge ${row.status_aktif ? 'badge-success' : 'badge-danger'}">${row.status_aktif ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.ref_ttv_id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.ref_ttv_id)})">${row.status_aktif ? 'Nonaktifkan' : 'Aktifkan'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Referensi TTV';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('status_aktif').checked = true;
    document.getElementById('formModal').classList.add('open');
});
window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Referensi TTV';
    document.getElementById('fieldId').value = r.ref_ttv_id;
    document.getElementById('parameter').value = r.parameter;
    document.getElementById('satuan').value = r.satuan;
    document.getElementById('usia_min_hari').value = r.usia_min_hari;
    document.getElementById('usia_max_hari').value = r.usia_max_hari;
    document.getElementById('kritis_rendah').value = r.kritis_rendah ?? '';
    document.getElementById('kritis_tinggi').value = r.kritis_tinggi ?? '';
    document.getElementById('normal_min').value = r.normal_min;
    document.getElementById('normal_max').value = r.normal_max;
    document.getElementById('status_aktif').checked = !!r.status_aktif;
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
        parameter: document.getElementById('parameter').value,
        satuan: document.getElementById('satuan').value,
        usia_min_hari: document.getElementById('usia_min_hari').value,
        usia_max_hari: document.getElementById('usia_max_hari').value,
        kritis_rendah: document.getElementById('kritis_rendah').value,
        kritis_tinggi: document.getElementById('kritis_tinggi').value,
        normal_min: document.getElementById('normal_min').value,
        normal_max: document.getElementById('normal_max').value,
        status_aktif: document.getElementById('status_aktif').checked,
    };
    const res = await SimrsAdmin.apiRequest(id ? `${API_URL}/${id}` : API_URL, { method: id ? 'PUT' : 'POST', body });
    SimrsAdmin.toast(res.message);
    closeModal();
    table.reload();
});
</script>
<?= $this->endSection() ?>
