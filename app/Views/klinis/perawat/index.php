<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<style>
.perawat-split-grid {
    display: grid;
    grid-template-columns: minmax(430px, 1.05fr) minmax(0, 1.35fr);
    align-items: start;
    gap: 16px;
}
.perawat-split-grid > .card {
    min-width: 0;
}
.nurse-queue-body {
    padding: 14px 16px 16px;
}
.nurse-queue-table th,
.nurse-queue-table td {
    padding: 10px 8px;
    font-size: 13px;
}
.nurse-queue-table th:first-child,
.nurse-queue-table td:first-child {
    padding-left: 10px;
}
.nurse-queue-table th:last-child,
.nurse-queue-table td:last-child {
    padding-right: 10px;
    width: 148px;
}
.nurse-queue-table .nq-badges {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
    margin-top: 4px;
}
.nurse-queue-table .nq-badges .badge,
.nurse-queue-table .nq-status .badge {
    font-size: 10.5px;
    padding: 2px 7px;
    line-height: 1.25;
}
.nurse-queue-table .nq-status {
    white-space: nowrap;
}
.nurse-queue-table .nq-actions {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
}
@media (max-width: 1220px) {
    .perawat-split-grid {
        grid-template-columns: 1fr;
    }
}
/* Skala Visual IMT (BMI Meter) */
.bmi-meter-wrap {
    margin: 12px 0 14px;
    padding: 12px 16px;
    border-radius: 14px;
    background: var(--simrs-surface-soft, #F2F8F7);
    border: 1px solid var(--simrs-border, #E2EFEF);
}
.bmi-meter-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 10px;
    font-size: 13px;
}
.bmi-meter-track {
    position: relative;
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 4px;
    height: 10px;
}
.bmi-seg {
    border-radius: 999px;
    height: 100%;
}
.bmi-seg-under { background: #D0D5FA; }
.bmi-seg-norm  { background: #BCEAE0; }
.bmi-seg-over  { background: #F9C6CB; }
.bmi-marker {
    position: absolute;
    top: -5px;
    width: 10px;
    height: 20px;
    border-radius: 999px;
    background: var(--simrs-pine, #0B3536);
    border: 2px solid #FFFFFF;
    box-shadow: 0 2px 6px rgba(11, 53, 54, 0.28);
    transform: translateX(-50%);
    transition: left 200ms ease;
    display: none;
}
.bmi-meter-labels {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    margin-top: 6px;
    font-size: 11px;
    color: var(--simrs-muted-aa, #4F6868);
    text-align: center;
    font-weight: 500;
}
.nurse-actions-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px solid var(--simrs-border, #E2EFEF);
}
</style>
<div class="perawat-split-grid">
    <!-- PANEL KIRI: ANTREAN NURSE STATION -->
    <div class="card card-panel">
        <div class="card-header-clean">
            <span>Antrean Nurse Station</span>
            <div class="card-header-actions">
                <a href="<?= esc(base_url('display-poli')) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Display TV Poli</a>
                <button type="button" class="btn btn-outline btn-sm" onclick="loadQueue()">Segarkan</button>
            </div>
        </div>
        <div class="card-panel-body nurse-queue-body">
            <div class="toolbar" style="margin-bottom:10px;">
                <div class="filter-group">
                    <select id="filterStatus" class="select" onchange="loadQueue()">
                        <option value="">Semua Status Aktif</option>
                        <option value="MENUNGGU_PERAWAT">MENUNGGU_PERAWAT</option>
                        <option value="ASESMEN_PERAWAT">ASESMEN_PERAWAT</option>
                        <option value="SIAP_DOKTER">SIAP_DOKTER</option>
                        <option value="TIDAK_HADIR">TIDAK_HADIR</option>
                        <option value="ESKALASI_IGD">ESKALASI_IGD</option>
                    </select>
                </div>
            </div>
            <div class="table-wrap">
                <table class="nurse-queue-table">
                    <thead>
                        <tr>
                            <th>Antrean &amp; Pasien</th>
                            <th class="nq-status">Status</th>
                            <th>Aksi Cepat</th>
                        </tr>
                    </thead>
                    <tbody id="queueBody">
                        <tr><td colspan="3" style="text-align:center;color:#64748b;">Memuat antrean poli...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- PANEL KANAN: WORKSPACE ASESMEN TTV, ALERGI, IGD & ADDENDUM -->
    <div class="card card-panel">
        <div class="card-header-clean">
            <span id="wsHeaderTitle">Asesmen Keperawatan &amp; TTV</span>
            <span id="wsEpisodeBadge" class="badge badge-muted">Pilih Pasien</span>
        </div>
        <div class="card-panel-body" id="workspaceEmpty">
            <p style="color:#64748b;margin:0;">Klik tombol <strong>Panggil</strong> atau <strong>Buka</strong> pada antrean di sebelah kiri untuk memulai asesmen TTV.</p>
        </div>

        <div class="card-panel-body" id="workspaceBody" style="display:none;">
            <!-- Banner Identitas & Alert Kritis -->
            <div id="patientBanner" style="padding:12px;border-radius:8px;background:#f8fafc;border:1px solid #cbd5e1;margin-bottom:12px;"></div>

            <div id="criticalTtvBanner" class="alert alert-danger" style="display:none;font-weight:700;border:2px solid #dc2626;">
                <div style="display:flex;align-items:center;gap:8px;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><span>PERINGATAN TTV ZONA KRITIS! Pertimbangkan eskalasi gawat darurat segera.</span></div>
                <div style="margin-top:8px;">
                    <button type="button" class="btn btn-danger" style="background:#dc2626;color:#fff;font-weight:700;display:inline-flex;align-items:center;gap:6px;" onclick="openIgdModal()">
                        <svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 18v-6a5 5 0 1 1 10 0v6"/><path d="M5 21a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-1a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2Z"/><path d="M21 12h1"/><path d="M18.5 4.5 18 5"/><path d="M2 12h1"/><path d="M12 2v1"/><path d="m4.929 4.929.707.707"/><path d="M12 12v6"/></svg> Eskalasi IGD Segera
                    </button>
                </div>
            </div>

            <form id="ttvForm">
                <div class="form-grid">
                    <div class="form-field"><label for="sistol">Sistol (mmHg) *</label><input type="number" id="sistol" class="input ttv-watch" required><small id="ind_SISTOL" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="diastol">Diastol (mmHg) *</label><input type="number" id="diastol" class="input ttv-watch" required><small id="ind_DIASTOL" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="nadi">Nadi (x/mnt) *</label><input type="number" id="nadi" class="input ttv-watch" required><small id="ind_NADI" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="suhu">Suhu (°C) *</label><input type="number" id="suhu" class="input ttv-watch" step="0.1" required><small id="ind_SUHU" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="rr">RR (x/mnt) *</label><input type="number" id="rr" class="input ttv-watch" required><small id="ind_RR" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="spo2">SpO2 (%) *</label><input type="number" id="spo2" class="input ttv-watch" required><small id="ind_SPO2" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="bb_kg">Berat Badan (kg)</label><input type="number" id="bb_kg" class="input ttv-watch" step="0.1"></div>
                    <div class="form-field"><label for="tb_cm">Tinggi Badan (cm)</label><input type="number" id="tb_cm" class="input ttv-watch" step="0.1"></div>
                </div>

                <div class="bmi-meter-wrap">
                    <div class="bmi-meter-head">
                        <span>IMT Otomatis: <strong id="imtValue" class="simrs-num">-</strong> <span id="imtCategory" class="simrs-cell-sub"></span></span>
                        <span>Status TTV Usia: <strong id="ttvOverallBadge" class="badge badge-info">-</strong></span>
                    </div>
                    <div class="bmi-meter-track" aria-hidden="true">
                        <div class="bmi-seg bmi-seg-under"></div>
                        <div class="bmi-seg bmi-seg-norm"></div>
                        <div class="bmi-seg bmi-seg-over"></div>
                        <div class="bmi-marker" id="imtMarker"></div>
                    </div>
                    <div class="bmi-meter-labels">
                        <span>Kurus (&lt; 18.5)</span>
                        <span>Normal (18.5–24.9)</span>
                        <span>Berlebih (&ge; 25)</span>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-field full"><label for="keluhan_utama">Keluhan Utama</label><input type="text" id="keluhan_utama" class="input"></div>
                    <div class="form-field"><label for="skala_nyeri">Skala Nyeri (0-10)</label><input type="number" id="skala_nyeri" class="input" min="0" max="10" value="0"></div>
                    <div class="form-field"><label for="risiko_jatuh">Risiko Jatuh</label><select id="risiko_jatuh" class="select"><option value="RENDAH">RENDAH</option><option value="SEDANG">SEDANG</option><option value="TINGGI">TINGGI</option></select></div>
                </div>

                <!-- Konfirmasi Alergi Eksplisit -->
                <div style="margin-top:10px;padding:12px;border:1px solid #cbd5e1;border-radius:8px;">
                    <div class="form-field">
                        <label for="status_konfirmasi_alergi">Konfirmasi Eksplisit Alergi *</label>
                        <select id="status_konfirmasi_alergi" class="select" required onchange="toggleAllergyBox()">
                            <option value="">Wajib Pilih</option>
                            <option value="TIDAK_ADA_ALERGI">Tidak Ada Alergi</option>
                            <option value="ADA_ALERGI">Ada Alergi</option>
                            <option value="TIDAK_DIKETAHUI_PASIEN">Tidak Diketahui Pasien</option>
                        </select>
                    </div>
                    <div id="allergyInputBox" style="display:none;margin-top:8px;">
                        <label for="zatSearchInput">Autocomplete Zat Aktif / Grup Alergi Silang</label>
                        <div style="display:flex;gap:8px;margin-bottom:6px;">
                            <input type="text" id="zatSearchInput" class="input" placeholder="Ketik Amoxicillin, NSAID, Penisilin..." oninput="searchZatAktif()">
                            <select id="zatSearchResult" class="select"><option value="">Pilih Zat / Grup</option></select>
                            <button type="button" class="btn btn-outline btn-sm" onclick="addAllergyItem()">+ Tambah</button>
                        </div>
                        <div id="allergySelectedList" style="font-size:13px;"></div>
                    </div>
                </div>

                <!-- Status Hamil / Menyusui (Otomatis Wajib Perempuan 12-55 thn) -->
                <div id="reproBox" class="form-grid" style="margin-top:10px;padding:12px;border:1px solid #f59e0b;background:#fffbeb;border-radius:8px;display:none;">
                    <div class="form-field">
                        <label for="status_hamil">Status Hamil (Wajib Wanita 12–55 th) *</label>
                        <select id="status_hamil" class="select">
                            <option value="">Pilih</option>
                            <option value="TIDAK">Tidak</option>
                            <option value="YA">Ya</option>
                            <option value="TIDAK_DIKETAHUI">Tidak Diketahui</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="status_menyusui">Status Menyusui (Wajib Wanita 12–55 th) *</label>
                        <select id="status_menyusui" class="select">
                            <option value="">Pilih</option>
                            <option value="TIDAK">Tidak</option>
                            <option value="YA">Ya</option>
                            <option value="TIDAK_DIKETAHUI">Tidak Diketahui</option>
                        </select>
                    </div>
                </div>

                <div id="actionButtonsRow" class="nurse-actions-bar">
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <button type="submit" id="btnLockSave" class="btn btn-primary">Validasi &amp; Siap Periksa Dokter</button>
                        <button type="button" class="btn btn-outline" onclick="openFlagAdmisiModal()">Flag Koreksi Admisi</button>
                    </div>
                    <button type="button" id="btnEscalateIgd" class="btn btn-danger" style="background:#DC2626;border-color:#B91C1C;color:#FFFFFF;" onclick="openIgdModal()">Eskalasi IGD Segera</button>
                </div>
            </form>

            <!-- Panel Addendum Perawat (Aktif setelah is_locked = TRUE) -->
            <div id="addendumSection" style="display:none;margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
                <h4 style="margin:0 0 8px;">Addendum Asesmen Perawat (Append-Only Pasca Kunci)</h4>
                <form id="addendumForm" class="form-grid">
                    <div class="form-field"><label for="addAlasan">Alasan Perubahan *</label><input type="text" id="addAlasan" class="input" required></div>
                    <div class="form-field"><label for="addIsi">Isi Koreksi Addendum *</label><input type="text" id="addIsi" class="input" required></div>
                    <div class="form-field full"><button type="submit" class="btn btn-primary btn-sm">Simpan Addendum</button></div>
                </form>
                <div id="addendumList" style="margin-top:8px;font-size:13px;"></div>
            </div>

            <!-- Panel Riwayat Transisi -->
            <div style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
                <h4 style="margin:0 0 8px;">Riwayat Status Klinis (Audit Trail)</h4>
                <div id="historyList" style="font-size:12.5px;color:#475569;"></div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Eskalasi IGD -->
<div class="modal-backdrop" id="igdModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header"><h3 style="color:#b91c1c;">Eskalasi Gawat Darurat (IGD)</h3><button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal('igdModal')"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button></div>
        <form id="igdForm">
            <div class="modal-body">
                <div class="form-field full">
                    <label for="igdAlasan">Alasan &amp; Kondisi Kritis Serah Terima IGD *</label>
                    <textarea id="igdAlasan" class="input" rows="3" required placeholder="Misal: SpO2 85%, sesak berat, serah terima langsung ke Triase IGD"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('igdModal')">Batal</button>
                <button type="submit" class="btn btn-danger" style="background:#dc2626;color:#fff;">Konfirmasi Eskalasi IGD</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Flag Koreksi Admisi -->
<div class="modal-backdrop" id="flagAdmisiModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header"><h3>Flag Koreksi Admisi</h3><button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal('flagAdmisiModal')"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button></div>
        <form id="flagAdmisiForm">
            <div class="modal-body">
                <div class="form-field full">
                    <label for="flagCatatan">Catatan Koreksi untuk Petugas Admisi *</label>
                    <textarea id="flagCatatan" class="input" rows="3" required placeholder="Misal: Tanggal lahir atau penjamin pasien perlu diperiksa ulang"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('flagAdmisiModal')">Batal</button>
                <button type="submit" class="btn btn-primary">Kirim Flag</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const BASE_API = '<?= base_url('perawat/api') ?>';
const esc = SimrsAdmin.escapeHtml;
let currentEpisodeId = null;
let currentEpisodeData = null;
let pendingAllergies = [];
let ttvTimer = null;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openIgdModal() { document.getElementById('igdModal').classList.add('open'); }
function openFlagAdmisiModal() { document.getElementById('flagAdmisiModal').classList.add('open'); }

function updateBmiMeter(imtVal) {
    const marker = document.getElementById('imtMarker');
    const catEl = document.getElementById('imtCategory');
    const v = parseFloat(String(imtVal ?? '').replace(',', '.'));
    if (!marker || !catEl) return;
    if (Number.isNaN(v) || v <= 0) {
        marker.style.display = 'none';
        catEl.textContent = '';
        return;
    }
    let pct = 50;
    let label = 'Normal';
    if (v < 18.5) {
        pct = Math.max(4, Math.min(32, (v / 18.5) * 32));
        label = 'Kurus';
    } else if (v < 25) {
        pct = 33.3 + ((v - 18.5) / 6.5) * 33.3;
        label = 'Normal';
    } else {
        pct = Math.min(96, 66.6 + ((v - 25) / 15) * 30);
        label = 'Berlebih';
    }
    marker.style.display = 'block';
    marker.style.left = `${pct.toFixed(1)}%`;
    catEl.textContent = `(${label})`;
}

async function loadQueue() {
    const status = document.getElementById('filterStatus').value;
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/queue${status ? `?status=${encodeURIComponent(status)}` : ''}`);
    const items = res.data?.items || [];
    const tbody = document.getElementById('queueBody');
    if (items.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:#64748b;">Belum ada pasien CHECKED_IN pada poliklinik Anda hari ini.</td></tr>';
        return;
    }
    tbody.innerHTML = items.map((r) => `
        <tr>
            <td>
                <strong>${esc(r.nomor_antrean_poli)}</strong> | ${esc(r.nama_lengkap)}
                <div style="font-size:11.5px;color:#64748b;margin-top:2px;">${esc(r.no_rm)} | ${esc(r.usia_tahun)} th | ${esc(r.nama_poli)}</div>
                ${(r.rekomendasi_igd || r.perlu_isolasi_ppi || Number(r.skrining_prioritas || 0) > 0 || r.is_lansia || r.is_hamil_prioritas || r.flag_koreksi_admisi) ? `<div class="nq-badges">
                    ${r.rekomendasi_igd ? '<span class="badge badge-danger">MERAH - IGD</span>' : ''}
                    ${r.perlu_isolasi_ppi ? '<span class="badge badge-warning">Isolasi PPI</span>' : ''}
                    ${(!r.rekomendasi_igd && !r.perlu_isolasi_ppi && Number(r.skrining_prioritas || 0) > 0) ? '<span class="badge badge-warning">Prioritas Awal</span>' : ''}
                    ${r.is_lansia ? '<span class="badge badge-warning">Lansia</span>' : ''}
                    ${r.is_hamil_prioritas ? '<span class="badge badge-danger">Hamil</span>' : ''}
                    ${r.flag_koreksi_admisi ? '<span class="badge badge-info">Flag Admisi</span>' : ''}
                </div>` : ''}
            </td>
            <td class="nq-status"><span class="badge badge-info">${esc(r.status_episode)}</span><div style="font-size:11px;color:#64748b;margin-top:2px;">Panggil: ${Number(r.jumlah_panggil || 0)}x</div></td>
            <td>
                <div class="nq-actions">
                    <button class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:4px;" onclick="callPatient(${Number(r.episode_id)})"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/></svg> Panggil</button>
                    <button class="btn btn-outline btn-sm" onclick="openEpisode(${Number(r.episode_id)})">Buka</button>
                    ${r.can_rollback ? `<button class="btn btn-outline btn-sm" style="display:inline-flex;align-items:center;gap:4px;" onclick="rollbackCall(${Number(r.episode_id)})"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg> Rollback</button>` : ''}
                    ${['MENUNGGU_PERAWAT','ASESMEN_PERAWAT'].includes(r.status_episode) ? `<button class="btn btn-outline btn-sm" onclick="markAbsent(${Number(r.episode_id)})">Tidak Hadir (${Number(r.jumlah_panggil || 0)}/3)</button>` : ''}
                </div>
            </td>
        </tr>
    `).join('');
}

window.callPatient = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}/call`, { method: 'POST', body: {} });
        SimrsAdmin.toast(res.message);
        await loadQueue();
        await openEpisode(id);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.rollbackCall = async (id) => {
    const reason = prompt('Masukkan alasan rollback panggilan (< 2 menit):', 'Salah tekan panggil');
    if (!reason) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}/rollback`, { method: 'POST', body: { reason } });
        SimrsAdmin.toast(res.message);
        loadQueue();
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.markAbsent = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}/absent`, { method: 'POST', body: {} });
        SimrsAdmin.toast(res.message);
        loadQueue();
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.openEpisode = async (id) => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}`);
    const d = res.data;
    const ep = d.episode;
    const as = d.asesmen;
    currentEpisodeId = Number(ep.episode_id);
    currentEpisodeData = ep;
    pendingAllergies = [];

    document.getElementById('workspaceEmpty').style.display = 'none';
    document.getElementById('workspaceBody').style.display = 'block';
    document.getElementById('wsEpisodeBadge').textContent = ep.status_episode;
    const sv = d.skrining_visual || null;
    const svFlags = [];
    if (sv) {
        if (sv.tanda_gawat_darurat) svFlags.push('Tanda Gawat Darurat');
        if (sv.gejala_infeksi_ppi) svFlags.push('Risiko Infeksi PPI (Wajib Masker)');
        if (sv.tampak_lemah_risiko_jatuh) svFlags.push('Tampak Lemah / Risiko Jatuh');
        if (sv.riwayat_luka_trauma) svFlags.push('Luka / Trauma Ringan');
    }
    const svBanner = sv
        ? `<div style="margin-top:6px;padding:6px 10px;border-radius:6px;font-size:12px;border:1px solid ${sv.tingkat_urgensi === 'MERAH' ? '#fecaca' : (sv.tingkat_urgensi === 'KUNING' ? '#fde68a' : '#a7f3d0')};background:${sv.tingkat_urgensi === 'MERAH' ? '#fef2f2' : (sv.tingkat_urgensi === 'KUNING' ? '#fffbeb' : '#ecfdf5')};color:${sv.tingkat_urgensi === 'MERAH' ? '#991b1b' : (sv.tingkat_urgensi === 'KUNING' ? '#92400e' : '#065f46')};">
            <strong>Skrining Visual Awal (${esc(sv.tingkat_urgensi)} - ${esc(sv.sumber_kanal)}):</strong>
            ${svFlags.length ? esc(svFlags.join(', ')) : 'Stabil / Reguler'}
            ${sv.catatan_singkat ? ` | Catatan: ${esc(sv.catatan_singkat)}` : ''}
            <span style="opacity:0.85;"> (Read-Only, bukan TTV/SOAP)</span>
           </div>`
        : '';
    document.getElementById('patientBanner').innerHTML = `
        <strong>${esc(ep.nomor_antrean_poli)} - ${esc(ep.nama_lengkap)}</strong> (${esc(ep.no_rm)})
        <div style="font-size:12.5px;color:#475569;margin-top:4px;">
            Usia: <strong>${esc(ep.usia_tahun)} th (${esc(ep.usia_hari)} hari)</strong> | Kelamin: <strong>${esc(ep.jenis_kelamin)}</strong> | Penjamin: ${esc(ep.nama_penjamin)}
        </div>
        ${svBanner}
    `;

    document.getElementById('reproBox').style.display = ep.is_usia_subur ? 'grid' : 'none';
    document.getElementById('status_hamil').required = !!ep.is_usia_subur;
    document.getElementById('status_menyusui').required = !!ep.is_usia_subur;

    const form = document.getElementById('ttvForm');
    form.reset();
    document.querySelectorAll('.ttv-ind').forEach(el => { el.textContent = ''; });
    document.getElementById('criticalTtvBanner').style.display = 'none';

    if (as) {
        const numericFields = new Set(['sistol','diastol','nadi','suhu','rr','spo2','bb_kg','tb_cm','skala_nyeri']);
        ['sistol','diastol','nadi','suhu','rr','spo2','bb_kg','tb_cm','keluhan_utama','skala_nyeri','risiko_jatuh','status_konfirmasi_alergi','status_hamil','status_menyusui'].forEach(f => {
            const el = document.getElementById(f);
            if (el && as[f] !== null && as[f] !== undefined) {
                el.value = numericFields.has(f) ? String(as[f]).replace(',', '.') : as[f];
            }
        });
        document.getElementById('imtValue').textContent = as.imt || '-';
        updateBmiMeter(as.imt);
        document.getElementById('ttvOverallBadge').textContent = as.status_ttv_keseluruhan || '-';
    }

    const isLocked = !!(as && as.is_locked);
    form.querySelectorAll('input, select, button[type="submit"]').forEach(el => { el.disabled = isLocked; });
    document.getElementById('addendumSection').style.display = isLocked ? 'block' : 'none';

    document.getElementById('allergySelectedList').innerHTML = (d.alergi || []).map(a =>
        `<span class="badge badge-danger" style="margin-right:4px;">${esc(a.deskripsi_alergen)} (${esc(a.kelompok_alergi_silang || 'Umum')})</span>`
    ).join('');

    document.getElementById('addendumList').innerHTML = (d.addendums || []).map(ad =>
        `<div style="padding:6px 8px;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:4px;"><strong>${esc(ad.alasan_perubahan)}</strong>: ${esc(ad.isi_addendum)} <small style="color:#64748b;">(${esc(ad.created_at)})</small></div>`
    ).join('') || '<span style="color:#64748b;">Belum ada addendum.</span>';

    document.getElementById('historyList').innerHTML = (d.history || []).map(h =>
        `<div>• [${esc(h.created_at)}] ${esc(h.from_state || '-')} → <strong>${esc(h.to_state)}</strong> - ${esc(h.reason || '')}</div>`
    ).join('') || 'Belum ada riwayat transisi.';

    toggleAllergyBox();
};

function toggleAllergyBox() {
    const val = document.getElementById('status_konfirmasi_alergi').value;
    document.getElementById('allergyInputBox').style.display = val === 'ADA_ALERGI' ? 'block' : 'none';
}

window.searchZatAktif = async () => {
    const q = document.getElementById('zatSearchInput').value.trim();
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/zat-aktif/search?q=${encodeURIComponent(q)}`);
    const sel = document.getElementById('zatSearchResult');
    sel.innerHTML = '<option value="">Pilih Zat / Grup</option>' + (res.data || []).map(z =>
        `<option value="${Number(z.zat_aktif_id)}" data-nama="${esc(z.nama_zat)}" data-grup="${esc(z.kelompok_alergi_silang || '')}">${esc(z.nama_zat)} ${z.kelompok_alergi_silang ? `[${esc(z.kelompok_alergi_silang)}]` : ''}</option>`
    ).join('');
};

window.addAllergyItem = () => {
    const sel = document.getElementById('zatSearchResult');
    const opt = sel.options[sel.selectedIndex];
    const custom = document.getElementById('zatSearchInput').value.trim();
    const desc = (opt && opt.value) ? opt.getAttribute('data-nama') : custom;
    if (!desc) return;
    pendingAllergies.push({
        kategori: 'OBAT',
        zat_aktif_id: opt && opt.value ? Number(opt.value) : null,
        kelompok_alergi_silang: opt && opt.value ? (opt.getAttribute('data-grup') || null) : null,
        deskripsi_alergen: desc,
        tingkat_reaksi: 'SEDANG',
    });
    document.getElementById('allergySelectedList').innerHTML += `<span class="badge badge-danger" style="margin-right:4px;">${esc(desc)}</span>`;
};

document.querySelectorAll('.ttv-watch').forEach(el => {
    el.addEventListener('input', () => {
        if (!currentEpisodeId) return;
        clearTimeout(ttvTimer);
        ttvTimer = setTimeout(async () => {
            const payload = {
                sistol: document.getElementById('sistol').value,
                diastol: document.getElementById('diastol').value,
                nadi: document.getElementById('nadi').value,
                suhu: document.getElementById('suhu').value,
                rr: document.getElementById('rr').value,
                spo2: document.getElementById('spo2').value,
                bb_kg: document.getElementById('bb_kg').value,
                tb_cm: document.getElementById('tb_cm').value,
            };
            const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/evaluate-ttv`, { method: 'POST', body: payload });
            const d = res.data;
            document.getElementById('imtValue').textContent = d.imt ?? '-';
            updateBmiMeter(d.imt);
            const ov = document.getElementById('ttvOverallBadge');
            ov.textContent = d.status_ttv_keseluruhan;
            ov.className = `badge ${d.status_ttv_keseluruhan === 'KRITIS' ? 'badge-danger' : (d.status_ttv_keseluruhan === 'ABNORMAL' ? 'badge-warning' : 'badge-success')}`;
            document.getElementById('criticalTtvBanner').style.display = d.status_ttv_keseluruhan === 'KRITIS' ? 'block' : 'none';
            Object.entries(d.details || {}).forEach(([k, v]) => {
                const span = document.getElementById(`ind_${k}`);
                if (span) {
                    span.textContent = `${v.level} (Normal: ${v.normal_min ?? '-'}–${v.normal_max ?? '-'} ${v.satuan})`;
                    span.style.color = v.level === 'KRITIS' ? '#dc2626' : (v.level === 'ABNORMAL' ? '#d97706' : '#059669');
                }
            });
        }, 250);
    });
});

document.getElementById('ttvForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!currentEpisodeId) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/save-lock`, {
            method: 'POST',
            body: {
                sistol: document.getElementById('sistol').value,
                diastol: document.getElementById('diastol').value,
                nadi: document.getElementById('nadi').value,
                suhu: document.getElementById('suhu').value,
                rr: document.getElementById('rr').value,
                spo2: document.getElementById('spo2').value,
                bb_kg: document.getElementById('bb_kg').value,
                tb_cm: document.getElementById('tb_cm').value,
                keluhan_utama: document.getElementById('keluhan_utama').value,
                skala_nyeri: document.getElementById('skala_nyeri').value,
                risiko_jatuh: document.getElementById('risiko_jatuh').value,
                status_konfirmasi_alergi: document.getElementById('status_konfirmasi_alergi').value,
                status_hamil: document.getElementById('status_hamil').value,
                status_menyusui: document.getElementById('status_menyusui').value,
                alergi_items: pendingAllergies,
            }
        });
        SimrsAdmin.toast(res.message);
        await loadQueue();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

document.getElementById('igdForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/escalate-igd`, {
            method: 'POST',
            body: { alasan: document.getElementById('igdAlasan').value }
        });
        SimrsAdmin.toast(res.message);
        closeModal('igdModal');
        await loadQueue();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

document.getElementById('flagAdmisiForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/flag-admisi`, {
            method: 'POST',
            body: { catatan: document.getElementById('flagCatatan').value }
        });
        SimrsAdmin.toast(res.message);
        closeModal('flagAdmisiModal');
        await loadQueue();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

document.getElementById('addendumForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/addendum`, {
            method: 'POST',
            body: {
                alasan_perubahan: document.getElementById('addAlasan').value,
                isi_addendum: document.getElementById('addIsi').value,
            }
        });
        SimrsAdmin.toast(res.message);
        document.getElementById('addendumForm').reset();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

loadQueue();
</script>
<?= $this->endSection() ?>
