<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Master Aturan Dosis CDSS (Usia &amp; Berat Badan)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Aturan Dosis</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari zat aktif, referensi, versi...">
                <select id="filterVerify" class="select">
                    <option value="">Semua Verifikasi KFT</option>
                    <option value="1">Terverifikasi KFT</option>
                    <option value="0">Belum Verifikasi</option>
                </select>
                <select id="perPageSelect" class="select">
                    <option value="20" selected>20 / hal</option>
                    <option value="50">50 / hal</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="sortable" data-sort="nama_zat">Zat Aktif ⇅</th>
                        <th>Usia (Hari)</th>
                        <th>BB (kg)</th>
                        <th>Dosis mg/kg/hari</th>
                        <th class="sortable" data-sort="dosis_max_absolut_hari">Maks Absolut/Hari ⇅</th>
                        <th>Referensi &amp; Versi</th>
                        <th class="sortable" data-sort="verified_by_kft">KFT ⇅</th>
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
            <h3 id="modalTitle">Tambah Aturan Dosis</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="zat_aktif_id">Zat Aktif</label>
                        <select id="zat_aktif_id" class="select" required>
                            <?php foreach ($zatAktifList as $z): ?>
                                <option value="<?= esc((string) $z['zat_aktif_id']) ?>"><?= esc($z['nama_zat']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field"><label for="usia_min_hari">Usia Min (Hari)</label><input type="number" id="usia_min_hari" class="input" value="0"></div>
                    <div class="form-field"><label for="usia_max_hari">Usia Max (Hari)</label><input type="number" id="usia_max_hari" class="input" value="36500"></div>
                    <div class="form-field"><label for="bb_min_kg">BB Min (kg)</label><input type="number" id="bb_min_kg" class="input" step="0.1" value="0"></div>
                    <div class="form-field"><label for="bb_max_kg">BB Max (kg)</label><input type="number" id="bb_max_kg" class="input" step="0.1" value="300"></div>
                    <div class="form-field"><label for="dosis_min_mg_kg_hari">Dosis Min (mg/kg/hari)</label><input type="number" id="dosis_min_mg_kg_hari" class="input" step="0.01"></div>
                    <div class="form-field"><label for="dosis_max_mg_kg_hari">Dosis Max (mg/kg/hari)</label><input type="number" id="dosis_max_mg_kg_hari" class="input" step="0.01"></div>
                    <div class="form-field"><label for="dosis_max_absolut_hari">Dosis Max Absolut/Hari (mg)</label><input type="number" id="dosis_max_absolut_hari" class="input" step="0.01" required></div>
                    <div class="form-field"><label for="versi">Versi</label><input type="text" id="versi" class="input" value="2026.1"></div>
                    <div class="form-field full"><label for="sumber_referensi">Sumber Referensi</label><input type="text" id="sumber_referensi" class="input" placeholder="Fornas / PIONAS BPOM / IDAI"></div>
                    <div class="form-field"><label><input type="checkbox" id="verified_by_kft"> Terverifikasi KFT</label></div>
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
const API_URL = '<?= base_url('master-klinis/kft/api/aturan-dosis') ?>';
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
    filterSelectors: { verified_by_kft: '#filterVerify' },
    defaultSort: 'aturan_id',
    defaultDir: 'desc',
    colCount: 8,
    renderRow: (row) => {
        rowStore.set(Number(row.aturan_id), row);
        return `
            <tr>
                <td><strong>${esc(row.nama_zat)}</strong><div style="font-size:12px;color:#64748b;">${esc(row.kode_atc || '-')}</div></td>
                <td>${esc(row.usia_min_hari)} – ${esc(row.usia_max_hari)} hr</td>
                <td>${esc(row.bb_min_kg)} – ${esc(row.bb_max_kg)} kg</td>
                <td>${esc(row.dosis_min_mg_kg_hari ?? '-')} – ${esc(row.dosis_max_mg_kg_hari ?? '-')}</td>
                <td><strong>${esc(row.dosis_max_absolut_hari)} mg</strong></td>
                <td>${esc(row.sumber_referensi || '-')} <div style="font-size:12px;color:#64748b;">v${esc(row.versi || '-')}</div></td>
                <td><span class="badge ${row.verified_by_kft ? 'badge-success' : 'badge-warning'}">${row.verified_by_kft ? 'Terverifikasi' : 'Belum'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.aturan_id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="verifyRow(${Number(row.aturan_id)})">${row.verified_by_kft ? 'Batal Verif' : 'Verifikasi'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Aturan Dosis';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('formModal').classList.add('open');
});
window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Aturan Dosis';
    document.getElementById('fieldId').value = r.aturan_id;
    document.getElementById('zat_aktif_id').value = r.zat_aktif_id;
    document.getElementById('usia_min_hari').value = r.usia_min_hari;
    document.getElementById('usia_max_hari').value = r.usia_max_hari;
    document.getElementById('bb_min_kg').value = r.bb_min_kg;
    document.getElementById('bb_max_kg').value = r.bb_max_kg;
    document.getElementById('dosis_min_mg_kg_hari').value = r.dosis_min_mg_kg_hari ?? '';
    document.getElementById('dosis_max_mg_kg_hari').value = r.dosis_max_mg_kg_hari ?? '';
    document.getElementById('dosis_max_absolut_hari').value = r.dosis_max_absolut_hari;
    document.getElementById('sumber_referensi').value = r.sumber_referensi || '';
    document.getElementById('versi').value = r.versi || '';
    document.getElementById('verified_by_kft').checked = !!r.verified_by_kft;
    document.getElementById('formModal').classList.add('open');
};
window.verifyRow = async (id) => {
    const res = await SimrsAdmin.apiRequest(`${API_URL}/${id}/verify`, { method: 'PATCH', body: {} });
    SimrsAdmin.toast(res.message);
    table.reload();
};
document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = {
        zat_aktif_id: document.getElementById('zat_aktif_id').value,
        usia_min_hari: document.getElementById('usia_min_hari').value,
        usia_max_hari: document.getElementById('usia_max_hari').value,
        bb_min_kg: document.getElementById('bb_min_kg').value,
        bb_max_kg: document.getElementById('bb_max_kg').value,
        dosis_min_mg_kg_hari: document.getElementById('dosis_min_mg_kg_hari').value,
        dosis_max_mg_kg_hari: document.getElementById('dosis_max_mg_kg_hari').value,
        dosis_max_absolut_hari: document.getElementById('dosis_max_absolut_hari').value,
        sumber_referensi: document.getElementById('sumber_referensi').value,
        versi: document.getElementById('versi').value,
        verified_by_kft: document.getElementById('verified_by_kft').checked,
    };
    const res = await SimrsAdmin.apiRequest(id ? `${API_URL}/${id}` : API_URL, { method: id ? 'PUT' : 'POST', body });
    SimrsAdmin.toast(res.message);
    closeModal();
    table.reload();
});
</script>
<?= $this->endSection() ?>
