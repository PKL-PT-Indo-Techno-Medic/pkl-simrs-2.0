<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Master Interaksi Obat KFT</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Interaksi</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari zat aktif, ringkasan, referensi...">
                <select id="filterLevel" class="select">
                    <option value="">Semua Keparahan</option>
                    <option value="MINOR">MINOR</option>
                    <option value="MODERATE">MODERATE</option>
                    <option value="MAJOR">MAJOR</option>
                    <option value="CONTRAINDICATED">CONTRAINDICATED</option>
                </select>
                <select id="filterVerify" class="select">
                    <option value="">Semua Verifikasi</option>
                    <option value="1">Terverifikasi KFT</option>
                    <option value="0">Belum Verifikasi</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Pasangan Zat Aktif</th>
                        <th class="sortable" data-sort="tingkat_keparahan">Keparahan ⇅</th>
                        <th>Ringkasan Klinis</th>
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
            <h3 id="modalTitle">Tambah Interaksi Obat</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="zat_aktif_a_id">Zat Aktif A</label>
                        <select id="zat_aktif_a_id" class="select" required>
                            <?php foreach ($zatAktifList as $z): ?>
                                <option value="<?= esc((string) $z['zat_aktif_id']) ?>"><?= esc($z['nama_zat']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="zat_aktif_b_id">Zat Aktif B</label>
                        <select id="zat_aktif_b_id" class="select" required>
                            <?php foreach ($zatAktifList as $z): ?>
                                <option value="<?= esc((string) $z['zat_aktif_id']) ?>"><?= esc($z['nama_zat']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="tingkat_keparahan">Tingkat Keparahan</label>
                        <select id="tingkat_keparahan" class="select" required>
                            <option value="MINOR">MINOR</option>
                            <option value="MODERATE" selected>MODERATE</option>
                            <option value="MAJOR">MAJOR</option>
                            <option value="CONTRAINDICATED">CONTRAINDICATED</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="versi">Versi</label>
                        <input type="text" id="versi" class="input" value="2026.1">
                    </div>
                    <div class="form-field full">
                        <label for="ringkasan_klinis">Ringkasan Klinis</label>
                        <textarea id="ringkasan_klinis" class="input" rows="3" required></textarea>
                    </div>
                    <div class="form-field full">
                        <label for="sumber_referensi">Sumber Referensi</label>
                        <input type="text" id="sumber_referensi" class="input" placeholder="Lexicomp / PIONAS">
                    </div>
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
const API_URL = '<?= base_url('master-klinis/kft/api/interaksi') ?>';
const esc = SimrsAdmin.escapeHtml;
const rowStore = new Map();

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { tingkat_keparahan: '#filterLevel', verified_by_kft: '#filterVerify' },
    defaultSort: 'interaksi_id',
    defaultDir: 'desc',
    colCount: 6,
    renderRow: (row) => {
        rowStore.set(Number(row.interaksi_id), row);
        const cls = ['MAJOR', 'CONTRAINDICATED'].includes(row.tingkat_keparahan) ? 'badge-danger' : 'badge-warning';
        return `
            <tr>
                <td><strong>${esc(row.nama_zat_a)}</strong> <svg class="ui-icon ui-icon-sm" style="margin:0 4px;color:#64748b;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m17 3 4 4-4 4"/><path d="M3 7h18"/><path d="m7 21-4-4 4-4"/><path d="M21 17H3"/></svg> <strong>${esc(row.nama_zat_b)}</strong></td>
                <td><span class="badge ${cls}">${esc(row.tingkat_keparahan)}</span></td>
                <td>${esc(row.ringkasan_klinis)}</td>
                <td>${esc(row.sumber_referensi || '-')} <div style="font-size:12px;color:#64748b;">v${esc(row.versi || '-')}</div></td>
                <td><span class="badge ${row.verified_by_kft ? 'badge-success' : 'badge-warning'}">${row.verified_by_kft ? 'Terverifikasi' : 'Belum'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.interaksi_id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="verifyRow(${Number(row.interaksi_id)})">${row.verified_by_kft ? 'Batal Verif' : 'Verifikasi'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() { document.getElementById('formModal').classList.remove('open'); }
document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Interaksi Obat';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('zat_aktif_a_id').disabled = false;
    document.getElementById('zat_aktif_b_id').disabled = false;
    document.getElementById('formModal').classList.add('open');
});
window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Interaksi Obat';
    document.getElementById('fieldId').value = r.interaksi_id;
    document.getElementById('zat_aktif_a_id').value = r.zat_aktif_a_id;
    document.getElementById('zat_aktif_b_id').value = r.zat_aktif_b_id;
    document.getElementById('zat_aktif_a_id').disabled = true;
    document.getElementById('zat_aktif_b_id').disabled = true;
    document.getElementById('tingkat_keparahan').value = r.tingkat_keparahan;
    document.getElementById('ringkasan_klinis').value = r.ringkasan_klinis;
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
        zat_aktif_a_id: document.getElementById('zat_aktif_a_id').value,
        zat_aktif_b_id: document.getElementById('zat_aktif_b_id').value,
        tingkat_keparahan: document.getElementById('tingkat_keparahan').value,
        ringkasan_klinis: document.getElementById('ringkasan_klinis').value,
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
