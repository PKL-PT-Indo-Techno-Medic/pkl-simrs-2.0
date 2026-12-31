<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel" id="usersPanel"
     data-api-url="<?= esc(base_url('api/admin/users'), 'attr') ?>"
     data-current-admin-id="<?= (int) ($currentUser['id'] ?? 0) ?>">
    <div class="card-header-blue">
        <span>Tabel Pengguna &amp; Role (RBAC)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah User</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari username, nama lengkap, email...">
            <select id="filterRole" class="select">
                <option value="">Semua Role</option>
                <?php foreach ($roleOptions as $role): ?>
                    <option value="<?= esc((string) $role['id']) ?>"><?= esc($role['kode_role']) ?> - <?= esc($role['nama_role']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="1">Aktif</option>
                <option value="0">Nonaktif</option>
            </select>
            <select id="perPageSelect" class="select">
                <option value="10">10 / hal</option>
                <option value="20" selected>20 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
            </select>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="username">Username ⇅</th>
                    <th class="sortable" data-sort="nama_lengkap">Nama Lengkap ⇅</th>
                    <th class="sortable" data-sort="kode_role">Role (RBAC) ⇅</th>
                    <th>Kontak</th>
                    <th>Login Terakhir</th>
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

<!-- Modal Tambah/Ubah User -->
<div class="modal-backdrop" id="formModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Tambah Pengguna</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="username">Username *</label>
                        <input type="text" id="username" class="input" maxlength="60" required>
                    </div>
                    <div class="form-field">
                        <label for="role_id">Role RBAC *</label>
                        <select id="role_id" class="select" required>
                            <?php foreach ($roleOptions as $role): ?>
                                <option value="<?= esc((string) $role['id']) ?>"><?= esc($role['kode_role']) ?> - <?= esc($role['nama_role']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="nama_lengkap">Nama Lengkap *</label>
                        <input type="text" id="nama_lengkap" class="input" maxlength="150" required>
                    </div>
                    <div class="form-field">
                        <label for="email">Email</label>
                        <input type="email" id="email" class="input" maxlength="120">
                    </div>
                    <div class="form-field">
                        <label for="no_hp">No. HP</label>
                        <input type="text" id="no_hp" class="input" maxlength="20">
                    </div>
                    <div class="form-field full" id="passwordFieldWrap">
                        <label for="password">Kata Sandi (min. 8 karakter, Argon2id) *</label>
                        <input type="password" id="password" class="input" minlength="8" maxlength="128">
                    </div>
                    <div class="form-field full">
                        <div class="checkbox-row">
                            <input type="checkbox" id="status_aktif" checked> <label for="status_aktif" style="margin:0;">Akun Aktif</label>
                        </div>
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

<!-- Modal Sandi Sementara 1x Tampil -->
<div class="modal-backdrop" id="pwModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header">
            <h3 id="pwModalTitle">Sandi Sementara (Tampil 1 Kali)</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closePwModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <div class="modal-body">
            <p style="margin-top:0;font-size:13px;color:#475569;">Salin sandi sementara ini dan serahkan ke pemilik akun. Sistem akan memaksa penggantian sandi saat login berikutnya.</p>
            <div style="display:flex;gap:8px;">
                <input type="text" id="new_password" class="input" readonly style="font-family:monospace;font-weight:700;font-size:16px;">
                <button type="button" class="btn btn-primary btn-sm" onclick="copyTempPassword()">Salin</button>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closePwModal()">Tutup</button>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const rowStore = new Map();
const esc = SimrsAdmin.escapeHtml;
const usersCfg = document.getElementById('usersPanel').dataset;
const API_URL = usersCfg.apiUrl;
const currentAdminId = Number(usersCfg.currentAdminId || 0);

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { role_id: '#filterRole', status: '#filterStatus' },
    defaultSort: 'id',
    defaultDir: 'desc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const isSelf = Number(row.id) === currentAdminId;
        return `
            <tr>
                <td><strong>${esc(row.username)}</strong></td>
                <td>${esc(row.nama_lengkap)}</td>
                <td><span class="badge badge-info">${esc(row.kode_role)}</span></td>
                <td>
                    <div>${esc(row.email || '-')}</div>
                    <div style="font-size:12px;color:#64748b;">${esc(row.no_hp || '-')}</div>
                </td>
                <td style="font-size:12px;color:#64748b;">${esc(row.last_login_at || 'Belum pernah')}</td>
                <td><span class="badge ${row.status_aktif ? 'badge-success' : 'badge-danger'}">${row.status_aktif ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.id)})">Ubah</button>
                    ${isSelf ? '' : `<button class="btn btn-outline btn-sm" onclick="openPw(${Number(row.id)})">Reset Sandi</button>`}
                    ${isSelf ? '' : `<button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.id)})">${row.status_aktif ? 'Nonaktifkan' : 'Aktifkan'}</button>`}
                </td>
            </tr>
        `;
    }
});

function closeModal() {
    document.getElementById('formModal').classList.remove('open');
}

function closePwModal() {
    document.getElementById('pwModal').classList.remove('open');
}

document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Pengguna';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('passwordFieldWrap').style.display = 'flex';
    document.getElementById('password').required = true;
    document.getElementById('status_aktif').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Pengguna';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('username').value = r.username;
    document.getElementById('role_id').value = r.role_id;
    document.getElementById('nama_lengkap').value = r.nama_lengkap;
    document.getElementById('email').value = r.email || '';
    document.getElementById('no_hp').value = r.no_hp || '';
    document.getElementById('status_aktif').checked = !!r.status_aktif;
    document.getElementById('passwordFieldWrap').style.display = 'none';
    document.getElementById('password').required = false;
    document.getElementById('formModal').classList.add('open');
};

window.openPw = async (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    if (!confirm(`Generate sandi sementara acak untuk akun "${r.username}"? Pengguna wajib mengganti sandi saat login berikutnya.`)) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${API_URL}/${id}/reset-password`, { method: 'POST', body: {} });
        document.getElementById('pwModalTitle').textContent = `Sandi Sementara: ${r.username} (1x Tampil)`;
        document.getElementById('new_password').value = res.data?.temporary_password || '';
        document.getElementById('pwModal').classList.add('open');
        SimrsAdmin.toast(res.message);
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
};

function copyTempPassword() {
    navigator.clipboard?.writeText(document.getElementById('new_password').value);
    SimrsAdmin.toast('Sandi sementara disalin ke clipboard.');
}

window.toggleRow = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${API_URL}/${id}/status`, { method: 'PATCH', body: {} });
        SimrsAdmin.toast(res.message);
        table.reload();
    } catch (e) {
        SimrsAdmin.toast(e.message, 'error');
    }
};

document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = {
        username: document.getElementById('username').value,
        role_id: document.getElementById('role_id').value,
        nama_lengkap: document.getElementById('nama_lengkap').value,
        email: document.getElementById('email').value,
        no_hp: document.getElementById('no_hp').value,
        status_aktif: document.getElementById('status_aktif').checked,
    };
    if (!id) {
        body.password = document.getElementById('password').value;
    }
    try {
        const url = id ? `${API_URL}/${id}` : API_URL;
        const res = await SimrsAdmin.apiRequest(url, { method: id ? 'PUT' : 'POST', body });
        SimrsAdmin.toast(res.message);
        closeModal();
        table.reload();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});
</script>
<?= $this->endSection() ?>
