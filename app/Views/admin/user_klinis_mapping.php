<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Mapping Akun Nakes Klinis (Anti-IDOR Penugasan Poli/Dokter)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Mapping</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari username, nama nakes, poli, dokter...">
                <select id="filterRole" class="select">
                    <option value="">Semua Role Nakes</option>
                    <option value="PERAWAT">PERAWAT</option>
                    <option value="DOKTER">DOKTER</option>
                    <option value="APOTEKER">APOTEKER</option>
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
                        <th class="sortable" data-sort="username">Akun Nakes ⇅</th>
                        <th class="sortable" data-sort="kode_role">Role ⇅</th>
                        <th>Poliklinik Tugas</th>
                        <th>Dokter Tertaut</th>
                        <th>Depo ID</th>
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
            <h3 id="modalTitle">Tambah Mapping Nakes</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="user_id">Akun Nakes *</label>
                        <select id="user_id" class="select" required>
                            <option value="">-- Pilih Akun --</option>
                            <?php foreach ($nakesOptions as $u): ?>
                                <option value="<?= esc((string) $u['id']) ?>"><?= esc($u['kode_role']) ?> — <?= esc($u['nama_lengkap']) ?> (<?= esc($u['username']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="poliklinik_id">Poliklinik Tugas</label>
                        <select id="poliklinik_id" class="select">
                            <option value="">- Tidak terikat poli (Farmasi) -</option>
                            <?php foreach ($poliOptions as $p): ?>
                                <option value="<?= esc((string) $p['id']) ?>"><?= esc($p['nama_poli']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="dokter_id">Dokter Tertaut (Khusus DOKTER)</label>
                        <select id="dokter_id" class="select">
                            <option value="">- Tidak tertaut dokter -</option>
                            <?php foreach ($dokterOptions as $d): ?>
                                <option value="<?= esc((string) $d['id']) ?>"><?= esc($d['nama_dokter']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="depo_id">Depo Farmasi ID</label>
                        <input type="number" id="depo_id" class="input" value="1" min="1">
                    </div>
                    <div class="form-field">
                        <label><input type="checkbox" id="is_active" checked> Mapping Aktif</label>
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
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const API_URL = '<?= base_url('api/admin/user-klinis-mapping') ?>';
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
    filterSelectors: { kode_role: '#filterRole', status: '#filterStatus' },
    defaultSort: 'mapping_id',
    defaultDir: 'desc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.mapping_id), row);
        return `
            <tr>
                <td><strong>${esc(row.nama_lengkap)}</strong><div style="font-size:12px;color:#64748b;">@${esc(row.username)}</div></td>
                <td><span class="badge badge-info">${esc(row.kode_role)}</span></td>
                <td>${esc(row.nama_poli || '-')}</td>
                <td>${esc(row.nama_dokter || '-')}</td>
                <td>Depo ${esc(row.depo_id || 1)}</td>
                <td><span class="badge ${row.is_active ? 'badge-success' : 'badge-danger'}">${row.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.mapping_id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.mapping_id)})">${row.is_active ? 'Nonaktifkan' : 'Aktifkan'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }

document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Mapping Akun Nakes';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('user_id').disabled = false;
    document.getElementById('is_active').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Mapping Akun Nakes';
    document.getElementById('fieldId').value = r.mapping_id;
    document.getElementById('user_id').value = r.user_id;
    document.getElementById('user_id').disabled = true;
    document.getElementById('poliklinik_id').value = r.poliklinik_id || '';
    document.getElementById('dokter_id').value = r.dokter_id || '';
    document.getElementById('depo_id').value = r.depo_id || 1;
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
        user_id: document.getElementById('user_id').value,
        poliklinik_id: document.getElementById('poliklinik_id').value || null,
        dokter_id: document.getElementById('dokter_id').value || null,
        depo_id: document.getElementById('depo_id').value || 1,
        is_active: document.getElementById('is_active').checked,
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
