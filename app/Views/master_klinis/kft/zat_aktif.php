<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Master Zat Aktif, Kode ATC &amp; Kelompok Alergi Silang</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Zat Aktif</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari nama zat, kode ATC, grup alergi...">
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
                        <th class="sortable" data-sort="nama_zat">Nama Zat Aktif ⇅</th>
                        <th class="sortable" data-sort="kode_atc">Kode ATC ⇅</th>
                        <th class="sortable" data-sort="kelompok_alergi_silang">Kelompok Alergi Silang ⇅</th>
                        <th>Hamil / Menyusui</th>
                        <th class="sortable" data-sort="verified_by_kft">Verifikasi KFT ⇅</th>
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
            <h3 id="modalTitle">Tambah Zat Aktif</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="nama_zat">Nama Zat Aktif</label>
                        <input type="text" id="nama_zat" class="input" required>
                    </div>
                    <div class="form-field">
                        <label for="kode_atc">Kode ATC</label>
                        <input type="text" id="kode_atc" class="input" placeholder="J01CA04">
                    </div>
                    <div class="form-field">
                        <label for="kelompok_alergi_silang">Kelompok Alergi Silang</label>
                        <input type="text" id="kelompok_alergi_silang" class="input" placeholder="BETA_LAKTAM_PENISILIN / NSAID">
                    </div>
                    <div class="form-field">
                        <label for="kategori_hamil">Kategori Hamil</label>
                        <select id="kategori_hamil" class="select">
                            <option value="BOLEH">Boleh</option>
                            <option value="TIDAK_BOLEH">Tidak Boleh</option>
                            <option value="HATI_HATI">Hati-Hati</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="kategori_menyusui">Kategori Menyusui</label>
                        <select id="kategori_menyusui" class="select">
                            <option value="BOLEH">Boleh</option>
                            <option value="TIDAK_BOLEH">Tidak Boleh</option>
                            <option value="HATI_HATI">Hati-Hati</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label><input type="checkbox" id="verified_by_kft"> Terverifikasi KFT</label>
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
const API_URL = '<?= base_url('master-klinis/kft/api/zat-aktif') ?>';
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
    defaultSort: 'nama_zat',
    defaultDir: 'asc',
    colCount: 6,
    renderRow: (row) => {
        rowStore.set(Number(row.zat_aktif_id), row);
        return `
            <tr>
                <td><strong>${esc(row.nama_zat)}</strong></td>
                <td><code>${esc(row.kode_atc || '-')}</code></td>
                <td>${row.kelompok_alergi_silang ? `<span class="badge badge-warning">${esc(row.kelompok_alergi_silang)}</span>` : '-'}</td>
                <td>Hamil: ${esc(row.kategori_hamil || '-')} | Menyusui: ${esc(row.kategori_menyusui || '-')}</td>
                <td><span class="badge ${row.verified_by_kft ? 'badge-success' : 'badge-warning'}">${row.verified_by_kft ? 'Terverifikasi' : 'Belum'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.zat_aktif_id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="verifyRow(${Number(row.zat_aktif_id)})">${row.verified_by_kft ? 'Batal Verif' : 'Verifikasi'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Zat Aktif';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('formModal').classList.add('open');
});
window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Zat Aktif';
    document.getElementById('fieldId').value = r.zat_aktif_id;
    document.getElementById('nama_zat').value = r.nama_zat;
    document.getElementById('kode_atc').value = r.kode_atc || '';
    document.getElementById('kelompok_alergi_silang').value = r.kelompok_alergi_silang || '';
    const normKat = (val) => {
        const v = String(val || '').trim().toUpperCase();
        if (v === 'AMAN' || v === 'BOLEH') return 'BOLEH';
        if (v === 'TIDAK_BOLEH' || v === 'KONTRAINDIKASI' || v === 'HINDARI') return 'TIDAK_BOLEH';
        if (v === 'HATI_HATI') return 'HATI_HATI';
        return 'HATI_HATI';
    };
    document.getElementById('kategori_hamil').value = normKat(r.kategori_hamil);
    document.getElementById('kategori_menyusui').value = normKat(r.kategori_menyusui);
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
        nama_zat: document.getElementById('nama_zat').value,
        kode_atc: document.getElementById('kode_atc').value,
        kelompok_alergi_silang: document.getElementById('kelompok_alergi_silang').value,
        kategori_hamil: document.getElementById('kategori_hamil').value,
        kategori_menyusui: document.getElementById('kategori_menyusui').value,
        verified_by_kft: document.getElementById('verified_by_kft').checked,
    };
    const res = await SimrsAdmin.apiRequest(id ? `${API_URL}/${id}` : API_URL, { method: id ? 'PUT' : 'POST', body });
    SimrsAdmin.toast(res.message);
    closeModal();
    table.reload();
});
</script>
<?= $this->endSection() ?>
