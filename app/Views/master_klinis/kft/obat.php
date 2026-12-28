<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Master Obat &amp; BHP (Kategori Item OBAT / BHP)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Obat/BHP</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari KFA, generik, dagang, sediaan...">
                <select id="filterKategori" class="select">
                    <option value="">Semua Kategori</option>
                    <option value="OBAT">OBAT</option>
                    <option value="BHP">BHP</option>
                </select>
                <select id="filterFornas" class="select">
                    <option value="">Semua Fornas</option>
                    <option value="1">Fornas</option>
                    <option value="0">Non-Fornas</option>
                </select>
                <select id="filterStatus" class="select">
                    <option value="">Semua Status</option>
                    <option value="1">Aktif</option>
                    <option value="0">Nonaktif</option>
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
                        <th class="sortable" data-sort="kode_kfa">Kode KFA ⇅</th>
                        <th class="sortable" data-sort="nama_dagang">Nama Dagang &amp; Generik ⇅</th>
                        <th class="sortable" data-sort="kategori_item">Kategori ⇅</th>
                        <th>Bentuk &amp; Berat</th>
                        <th class="sortable" data-sort="harga_jual">Harga Jual ⇅</th>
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
            <h3 id="modalTitle">Tambah Obat / BHP</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="kode_kfa">Kode KFA</label>
                        <input type="text" id="kode_kfa" class="input" maxlength="50">
                    </div>
                    <div class="form-field">
                        <label for="kategori_item">Kategori Item</label>
                        <select id="kategori_item" class="select" required>
                            <option value="OBAT">OBAT</option>
                            <option value="BHP">BHP</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="nama_generik">Nama Generik</label>
                        <input type="text" id="nama_generik" class="input" required>
                    </div>
                    <div class="form-field">
                        <label for="nama_dagang">Nama Dagang</label>
                        <input type="text" id="nama_dagang" class="input" required>
                    </div>
                    <div class="form-field">
                        <label for="bentuk_sediaan">Bentuk</label>
                        <select id="bentuk_sediaan" class="select" required>
                            <option value="Tablet">Tablet</option>
                            <option value="Cair">Cair</option>
                            <option value="Bubuk">Bubuk</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="kekuatan">Berat</label>
                        <input type="text" id="kekuatan" class="input" placeholder="500 mg">
                    </div>
                    <div class="form-field">
                        <label for="satuan">Satuan</label>
                        <input type="text" id="satuan" class="input" placeholder="Tablet / Pcs" required>
                    </div>
                    <div class="form-field">
                        <label for="harga_jual">Harga Jual (Rp)</label>
                        <input type="number" id="harga_jual" class="input" min="0" step="0.01" value="0">
                    </div>
                    <div class="form-field full">
                        <label for="restriksi_fornas">Restriksi Fornas</label>
                        <input type="text" id="restriksi_fornas" class="input">
                    </div>
                    <div class="form-field">
                        <label><input type="checkbox" id="is_fornas" checked> Masuk Fornas</label>
                    </div>
                    <div class="form-field">
                        <label><input type="checkbox" id="is_active" checked> Item Aktif</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Komposisi Zat Aktif (obat_zat_aktif) -->
<div class="modal-backdrop" id="kompModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="kompTitle">Komposisi Zat Aktif</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeKompModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="kompObatId">
            <form id="kompForm" class="form-grid" style="margin-bottom:14px;">
                <div class="form-field">
                    <label for="kompZatId">Zat Aktif</label>
                    <select id="kompZatId" class="select" required>
                        <option value="">-- Pilih Zat Aktif --</option>
                        <?php foreach ($zatAktifList as $z): ?>
                            <option value="<?= esc((string) $z['zat_aktif_id']) ?>"><?= esc($z['nama_zat']) ?> (<?= esc($z['kode_atc'] ?? '-') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="kompKadar">Kadar per Satuan</label>
                    <input type="number" id="kompKadar" class="input" min="0.0001" step="0.0001" required>
                </div>
                <div class="form-field">
                    <label for="kompSatuan">Satuan Kadar</label>
                    <input type="text" id="kompSatuan" class="input" value="mg" required>
                </div>
                <div class="form-field" style="align-self:end;">
                    <button type="submit" class="btn btn-primary">Tambah / Update Komposisi</button>
                </div>
            </form>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Zat Aktif</th><th>Kode ATC</th><th>Alergi Silang</th><th>Kadar</th><th>Aksi</th></tr></thead>
                    <tbody id="kompBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const API_URL = '<?= base_url('master-klinis/kft/api/obat') ?>';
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
    filterSelectors: { kategori_item: '#filterKategori', is_fornas: '#filterFornas', status: '#filterStatus' },
    defaultSort: 'nama_generik',
    defaultDir: 'asc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.obat_id), row);
        return `
            <tr>
                <td><code>${esc(row.kode_kfa || '-')}</code></td>
                <td><strong>${esc(row.nama_dagang)}</strong><div style="font-size:12px;color:#64748b;">${esc(row.nama_generik)}</div></td>
                <td><span class="badge ${row.kategori_item === 'OBAT' ? 'badge-info' : 'badge-warning'}">${esc(row.kategori_item)}</span></td>
                <td>${esc(row.bentuk_sediaan)} ${esc(row.kekuatan || '')} (${esc(row.satuan)})</td>
                <td>Rp ${Number(row.harga_jual || 0).toLocaleString('id-ID')}</td>
                <td><span class="badge ${row.is_active ? 'badge-success' : 'badge-danger'}">${row.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.obat_id)})">Ubah</button>
                    ${row.kategori_item === 'OBAT' ? `<button class="btn btn-outline btn-sm" onclick="openKomp(${Number(row.obat_id)})">Komposisi</button>` : ''}
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.obat_id)})">${row.is_active ? 'Nonaktifkan' : 'Aktifkan'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
function closeKompModal() { document.getElementById('kompModal').classList.remove('open'); }

document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Obat / BHP';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('is_fornas').checked = true;
    document.getElementById('is_active').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Obat / BHP';
    document.getElementById('fieldId').value = r.obat_id;
    document.getElementById('kode_kfa').value = r.kode_kfa || '';
    document.getElementById('kategori_item').value = r.kategori_item;
    document.getElementById('nama_generik').value = r.nama_generik;
    document.getElementById('nama_dagang').value = r.nama_dagang;
    const rawBentuk = String(r.bentuk_sediaan || '').trim().toLowerCase();
    const bentukMap = { tablet: 'Tablet', cair: 'Cair', bubuk: 'Bubuk' };
    document.getElementById('bentuk_sediaan').value = bentukMap[rawBentuk] || 'Tablet';
    document.getElementById('kekuatan').value = r.kekuatan || '';
    document.getElementById('satuan').value = r.satuan;
    document.getElementById('harga_jual').value = r.harga_jual;
    document.getElementById('restriksi_fornas').value = r.restriksi_fornas || '';
    document.getElementById('is_fornas').checked = !!r.is_fornas;
    document.getElementById('is_active').checked = !!r.is_active;
    document.getElementById('formModal').classList.add('open');
};

window.toggleRow = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${API_URL}/${id}/status`, { method: 'PATCH', body: {} });
        SimrsAdmin.toast(res.message);
        table.reload();
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = {
        kode_kfa: document.getElementById('kode_kfa').value,
        kategori_item: document.getElementById('kategori_item').value,
        nama_generik: document.getElementById('nama_generik').value,
        nama_dagang: document.getElementById('nama_dagang').value,
        bentuk_sediaan: document.getElementById('bentuk_sediaan').value,
        kekuatan: document.getElementById('kekuatan').value,
        satuan: document.getElementById('satuan').value,
        harga_jual: document.getElementById('harga_jual').value,
        restriksi_fornas: document.getElementById('restriksi_fornas').value,
        is_fornas: document.getElementById('is_fornas').checked,
        is_active: document.getElementById('is_active').checked,
    };
    try {
        const res = await SimrsAdmin.apiRequest(id ? `${API_URL}/${id}` : API_URL, { method: id ? 'PUT' : 'POST', body });
        SimrsAdmin.toast(res.message);
        closeModal();
        table.reload();
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

function renderKomp(rows) {
    const obatId = document.getElementById('kompObatId').value;
    document.getElementById('kompBody').innerHTML = rows.length === 0
        ? '<tr><td colspan="5" style="text-align:center;color:#64748b;">Belum ada komposisi zat aktif.</td></tr>'
        : rows.map((r) => `
            <tr>
                <td><strong>${esc(r.nama_zat)}</strong></td>
                <td><code>${esc(r.kode_atc || '-')}</code></td>
                <td>${esc(r.kelompok_alergi_silang || '-')}</td>
                <td>${esc(r.kadar_per_satuan)} ${esc(r.satuan_kadar)}</td>
                <td><button type="button" class="btn btn-outline btn-sm" onclick="delKomp(${Number(obatId)}, ${Number(r.zat_aktif_id)})">Hapus</button></td>
            </tr>
        `).join('');
}

window.openKomp = async (obatId) => {
    const r = rowStore.get(obatId);
    document.getElementById('kompObatId').value = obatId;
    document.getElementById('kompTitle').textContent = `Komposisi Zat Aktif: ${r ? r.nama_dagang : obatId}`;
    document.getElementById('kompModal').classList.add('open');
    const res = await SimrsAdmin.apiRequest(`${API_URL}/${obatId}/komposisi`);
    renderKomp(res.data || []);
};

window.delKomp = async (obatId, zatId) => {
    const res = await SimrsAdmin.apiRequest(`${API_URL}/${obatId}/komposisi/${zatId}`, { method: 'DELETE' });
    SimrsAdmin.toast(res.message);
    renderKomp(res.data || []);
};

document.getElementById('kompForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const obatId = document.getElementById('kompObatId').value;
    const res = await SimrsAdmin.apiRequest(`${API_URL}/${obatId}/komposisi`, {
        method: 'POST',
        body: {
            zat_aktif_id: document.getElementById('kompZatId').value,
            kadar_per_satuan: document.getElementById('kompKadar').value,
            satuan_kadar: document.getElementById('kompSatuan').value,
        }
    });
    SimrsAdmin.toast(res.message);
    renderKomp(res.data || []);
});
</script>
<?= $this->endSection() ?>
