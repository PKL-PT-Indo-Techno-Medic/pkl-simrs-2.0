<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Manajemen Data Pasien (Anti-Delete PMK 24/2022)</span>
        <button type="button" class="btn btn-sm" style="background:#fff;color:#1e88e5;" onclick="openMergeModal()">Merge No. RM</button>
    </div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="ptSearch" class="input" placeholder="Cari No. RM, Nama, NIK, BPJS..." oninput="debouncedLoad()">
                <select id="ptVerifFilter" class="select" onchange="loadPasien(1)">
                    <option value="">Semua Status Verifikasi</option>
                    <option value="BELUM_VERIFIKASI_LOKET">BELUM_VERIFIKASI_LOKET</option>
                    <option value="TERVERIFIKASI_LOKET">TERVERIFIKASI_LOKET</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No. RM &amp; Pasien</th><th>NIK / BPJS</th><th>Status Pasien</th><th>Portal &amp; Verifikasi</th><th>Aksi (Tanpa Delete)</th></tr></thead>
                <tbody id="ptBody"><tr><td colspan="5" style="text-align:center;color:#64748b;">Memuat data pasien...</td></tr></tbody>
            </table>
        </div>
        <div class="pagination-bar">
            <span id="ptMeta">-</span>
            <div class="pagination-controls">
                <button type="button" class="btn btn-outline btn-sm" id="ptPrev">&larr; Sebelumnya</button>
                <button type="button" class="btn btn-outline btn-sm" id="ptNext">Berikutnya &rarr;</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Koreksi Biodata -->
<div class="modal-backdrop" id="korModal">
    <div class="modal">
        <div class="modal-header"><h3>Koreksi Biodata Pasien (Audit PMK 24/2022)</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeM('korModal')">&times;</button></div>
        <form id="korForm">
            <div class="modal-body">
                <input type="hidden" id="korId">
                <div class="form-grid">
                    <div class="form-field full"><label>Nama Lengkap</label><input type="text" id="korNama" class="input" required></div>
                    <div class="form-field"><label>No. HP</label><input type="text" id="korHp" class="input"></div>
                    <div class="form-field"><label>No. BPJS</label><input type="text" id="korBpjs" class="input"></div>
                    <div class="form-field full"><label>Alamat</label><input type="text" id="korAlamat" class="input"></div>
                    <div class="form-field full"><label>Alasan Koreksi (Wajib Min 5 Karakter) *</label><textarea id="korAlasan" class="input" rows="2" required></textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeM('korModal')">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Koreksi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Merge No. RM -->
<div class="modal-backdrop" id="mergeModal">
    <div class="modal">
        <div class="modal-header"><h3>Merge No. RM Ganda</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeM('mergeModal')">&times;</button></div>
        <form id="mergeForm">
            <div class="modal-body">
                <div class="form-field"><label>ID Pasien Sumber (akan MERGED)</label><input type="number" id="mSrc" class="input" required></div>
                <div class="form-field"><label>ID Pasien Tujuan (AKTIF utama)</label><input type="number" id="mTgt" class="input" required></div>
                <div class="form-field"><label>Alasan Merge *</label><input type="text" id="mAlasan" class="input" required placeholder="Misal: Duplikasi RM pasien IGD"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeM('mergeModal')">Batal</button>
                <button type="submit" class="btn btn-warning">Proses Merge</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Sandi Sementara 1x Tampil -->
<div class="modal-backdrop" id="tempPwdModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header"><h3>Sandi Sementara (Tampil 1 Kali)</h3><button type="button" class="btn btn-outline btn-sm" onclick="closeM('tempPwdModal')">&times;</button></div>
        <div class="modal-body">
            <p style="margin-top:0;font-size:13px;color:#475569;">Salin sandi sementara ini dan serahkan ke pasien. Sistem akan memaksa penggantian sandi saat login berikutnya.</p>
            <div style="display:flex;gap:8px;">
                <input type="text" id="tempPwdValue" class="input" readonly style="font-family:monospace;font-weight:700;font-size:16px;">
                <button type="button" class="btn btn-primary btn-sm" onclick="copyTempPwd()">Salin</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const PT_API = '<?= base_url('api/admin/pasien') ?>';
const esc = SimrsAdmin.escapeHtml;
const ptStore = new Map();
let ptPage = 1, ptTotalPages = 1;

function closeM(id) { document.getElementById(id).classList.remove('open'); }
function openMergeModal() { document.getElementById('mergeModal').classList.add('open'); }
function copyTempPwd() {
    navigator.clipboard?.writeText(document.getElementById('tempPwdValue').value);
    SimrsAdmin.toast('Sandi sementara disalin ke clipboard.');
}

async function loadPasien(page = ptPage) {
    ptPage = page;
    const qs = new URLSearchParams({
        page: String(page),
        per_page: '20',
        search: document.getElementById('ptSearch').value.trim(),
        status_verifikasi: document.getElementById('ptVerifFilter').value,
    });
    const res = await SimrsAdmin.apiRequest(`${PT_API}?${qs.toString()}`);
    const rows = res.data || [];
    const meta = res.meta || {};
    ptTotalPages = Number(meta.total_pages || 1);
    document.getElementById('ptMeta').textContent = `Halaman ${meta.page || 1} / ${ptTotalPages} (Total: ${meta.total || 0} pasien)`;
    document.getElementById('ptPrev').disabled = ptPage <= 1;
    document.getElementById('ptNext').disabled = ptPage >= ptTotalPages;

    document.getElementById('ptBody').innerHTML = rows.length === 0
        ? '<tr><td colspan="5" style="text-align:center;color:#64748b;">Tidak ada data pasien.</td></tr>'
        : rows.map(r => {
            ptStore.set(Number(r.id), r);
            const stCls = r.status_pasien === 'AKTIF' ? 'badge-success' : (r.status_pasien === 'MERGED' ? 'badge-warning' : 'badge-danger');
            const isAktif = r.status_pasien === 'AKTIF';
            return `
                <tr>
                    <td><strong>${esc(r.no_rm)}</strong><div>${esc(r.nama_lengkap)}</div><small style="color:#64748b;">ID #${Number(r.id)} | ${esc(r.tgl_lahir || '-')}</small></td>
                    <td><div>NIK: ${esc(r.nik || '-')}</div><small style="color:#64748b;">BPJS: ${esc(r.no_bpjs || '-')}</small></td>
                    <td><span class="badge ${stCls}">${esc(r.status_pasien)}</span></td>
                    <td>
                        ${r.portal_username ? `<div><strong>${esc(r.portal_username)}</strong></div>` : '<div style="color:#64748b;font-size:12px;">Belum punya akun portal</div>'}
                        ${r.status_verifikasi ? `<span class="badge ${r.status_verifikasi === 'TERVERIFIKASI_LOKET' ? 'badge-success' : 'badge-warning'}">${esc(r.status_verifikasi)}</span>` : ''}
                    </td>
                    <td style="display:flex;gap:4px;flex-wrap:wrap;">
                        ${r.status_pasien !== 'MERGED' ? `<button class="btn btn-outline btn-sm" onclick="openKor(${Number(r.id)})">Koreksi</button>` : ''}
                        ${r.status_pasien !== 'MERGED' ? `<button class="btn btn-outline btn-sm" onclick="toggleArch(${Number(r.id)}, ${isAktif ? 'false' : 'true'})">${isAktif ? 'Arsipkan' : 'Aktifkan'}</button>` : ''}
                        ${r.portal_user_id ? `<button class="btn btn-warning btn-sm" onclick="resetPtPwd(${Number(r.id)})">Reset Sandi</button>` : ''}
                    </td>
                </tr>
            `;
        }).join('');
}

const debouncedLoad = SimrsAjax.debounce(() => loadPasien(1), 250);
document.getElementById('ptPrev').onclick = () => { if (ptPage > 1) loadPasien(ptPage - 1); };
document.getElementById('ptNext').onclick = () => { if (ptPage < ptTotalPages) loadPasien(ptPage + 1); };

window.openKor = (id) => {
    const r = ptStore.get(id);
    if (!r) return;
    document.getElementById('korId').value = id;
    document.getElementById('korNama').value = r.nama_lengkap || '';
    document.getElementById('korHp').value = r.no_hp || '';
    document.getElementById('korBpjs').value = r.no_bpjs || '';
    document.getElementById('korAlamat').value = r.alamat || '';
    document.getElementById('korAlasan').value = '';
    document.getElementById('korModal').classList.add('open');
};

document.getElementById('korForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = Number(document.getElementById('korId').value);
    try {
        const res = await SimrsAdmin.apiRequest(`${PT_API}/${id}`, {
            method: 'PATCH',
            body: {
                nama_lengkap: document.getElementById('korNama').value,
                no_hp: document.getElementById('korHp').value,
                no_bpjs: document.getElementById('korBpjs').value,
                alamat: document.getElementById('korAlamat').value,
                alasan_koreksi: document.getElementById('korAlasan').value,
            }
        });
        SimrsAdmin.toast(res.message);
        closeM('korModal');
        loadPasien();
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

window.toggleArch = async (id, aktif) => {
    const alasan = prompt(aktif ? 'Alasan mengaktifkan kembali pasien (min 5 karakter):' : 'Alasan mengarsipkan/menonaktifkan pasien (min 5 karakter):');
    if (!alasan) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${PT_API}/${id}/arsip`, { method: 'POST', body: { status_aktif: aktif, alasan } });
        SimrsAdmin.toast(res.message);
        loadPasien();
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
};

window.resetPtPwd = async (id) => {
    if (!confirm('Generate sandi sementara baru untuk akun portal pasien ini?')) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${PT_API}/${id}/reset-password`, { method: 'POST', body: {} });
        document.getElementById('tempPwdValue').value = res.data?.temporary_password || '';
        document.getElementById('tempPwdModal').classList.add('open');
        SimrsAdmin.toast(res.message);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
};

document.getElementById('mergeForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(`${PT_API}/merge`, {
            method: 'POST',
            body: {
                source_pasien_id: Number(document.getElementById('mSrc').value),
                target_pasien_id: Number(document.getElementById('mTgt').value),
                alasan_merge: document.getElementById('mAlasan').value,
            }
        });
        SimrsAdmin.toast(res.message);
        closeM('mergeModal');
        loadPasien();
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

loadPasien(1);
</script>
<?= $this->endSection() ?>
