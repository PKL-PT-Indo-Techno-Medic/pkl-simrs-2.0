<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<style>
.farmasi-split-grid {
    display: grid;
    grid-template-columns: minmax(430px, 1.05fr) minmax(0, 1.35fr);
    align-items: start;
    gap: 16px;
}
.farmasi-split-grid > .card {
    min-width: 0;
}
.rx-queue-body {
    padding: 14px 16px 16px;
}
.rx-queue-table th,
.rx-queue-table td {
    padding: 10px 8px;
    font-size: 13px;
}
.rx-queue-table th:first-child,
.rx-queue-table td:first-child {
    padding-left: 10px;
}
.rx-queue-table th:last-child,
.rx-queue-table td:last-child {
    padding-right: 10px;
    text-align: right;
    white-space: nowrap;
    width: 1%;
}
.rx-queue-table .rx-col-status {
    white-space: nowrap;
    width: 1%;
}
.rx-queue-table .rx-col-status .badge {
    font-size: 10.5px;
    padding: 3px 8px;
    line-height: 1.25;
}
.rx-queue-table .rx-code-row {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    margin-bottom: 2px;
}
.rx-queue-table .rx-patient-name {
    font-size: 13px;
    color: #1e293b;
    line-height: 1.3;
}
.rx-queue-table .rx-patient-meta {
    font-size: 11.5px;
    color: #64748b;
    line-height: 1.3;
    margin-top: 2px;
}
@media (max-width: 1180px) {
    .farmasi-split-grid {
        grid-template-columns: 1fr;
    }
}
.rx-strip-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}
@media (max-width: 900px) {
    .rx-strip-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.rx-stat-tile {
    padding: 14px 18px;
    border-radius: 16px;
    border: 1px solid rgba(11, 53, 54, 0.06);
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.rx-stat-tile .num {
    font-size: 24px;
    font-weight: 700;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
}
.rx-stat-tile .lbl {
    font-size: 12px;
    font-weight: 600;
    opacity: 0.85;
}
</style>

<div class="rx-strip-stats" aria-label="Ringkasan antrean resep">
    <div class="rx-stat-tile simrs-kpi-indigo"><span class="num" id="rxStatMenunggu">0</span><span class="lbl">Menunggu Telaah</span></div>
    <div class="rx-stat-tile simrs-kpi-coral"><span class="num" id="rxStatKlarifikasi">0</span><span class="lbl">Perlu Klarifikasi</span></div>
    <div class="rx-stat-tile simrs-kpi-lime"><span class="num" id="rxStatSiap">0</span><span class="lbl">Siap Serah</span></div>
    <div class="rx-stat-tile simrs-kpi-mint"><span class="num" id="rxStatSelesai">0</span><span class="lbl">Sudah Diserahkan</span></div>
</div>

<div class="farmasi-split-grid">
    <!-- ANTREAN RESEP MASUK -->
    <div class="card card-panel">
        <div class="card-header-clean">
            <span>Antrean Resep Masuk</span>
            <button type="button" class="btn btn-outline btn-sm" onclick="loadQueue()">Segarkan</button>
        </div>
        <div class="card-panel-body rx-queue-body">
            <select id="filterDisp" class="select" style="margin-bottom:10px;width:100%;" onchange="loadQueue()">
                <option value="">Semua Status</option>
                <option value="MENUNGGU_TELAAH">MENUNGGU_TELAAH</option>
                <option value="DITELAAH">DITELAAH</option>
                <option value="KLARIFIKASI">KLARIFIKASI</option>
                <option value="DISIAPKAN">DISIAPKAN</option>
                <option value="DISERAHKAN_SEBAGIAN">DISERAHKAN_SEBAGIAN</option>
                <option value="SIAP_SERAH">SIAP_SERAH</option>
                <option value="DISERAHKAN">DISERAHKAN</option>
            </select>
            <div class="table-wrap">
                <table class="rx-queue-table">
                    <thead><tr><th>Resep &amp; Pasien</th><th class="rx-col-status">Status</th><th>Aksi</th></tr></thead>
                    <tbody id="rxQueueBody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- WORKSPACE DISPENSING APOTEKER -->
    <div class="card card-panel">
        <div class="card-header-clean">
            <span>Telaah, Penyiapan FEFO &amp; Serah Obat</span>
            <span id="rxBadge" class="badge badge-muted">Pilih Resep</span>
        </div>
        <div class="card-panel-body" id="rxEmpty"><p style="color:#64748b;margin:0;">Pilih resep di sebelah kiri untuk memulai telaah &amp; penyiapan FEFO.</p></div>
        <div class="card-panel-body" id="rxBody" style="display:none;">
            <div id="rxInfo" style="padding:10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:12px;"></div>
            <div id="rxItemsTable" class="table-wrap" style="margin-bottom:12px;"></div>
            <div id="rxBatchDetails" class="table-wrap" style="margin-bottom:12px;"></div>

            <!-- Checklist Telaah 3 Aspek -->
            <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:12px;">
                <strong>Checklist Telaah 3 Aspek (Task 6)</strong>
                <div style="display:flex;gap:14px;flex-wrap:wrap;margin:8px 0;">
                    <label><input type="checkbox" id="telAdm" checked> Administratif</label>
                    <label><input type="checkbox" id="telFarm" checked> Farmasetik</label>
                    <label><input type="checkbox" id="telKlinis" checked> Klinis</label>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <button type="button" id="btnTelaah" class="btn btn-primary btn-sm" onclick="startReview()">1. Mulai Telaah (Task 6)</button>
                    <button type="button" id="btnKlarifikasi" class="btn simrs-btn-warning-soft btn-sm" onclick="openClarifyModal()">Kirim Klarifikasi ke Dokter</button>
                </div>
            </div>

            <!-- FEFO & Serah -->
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
                <button type="button" id="btnFefoFull" class="btn btn-primary btn-sm" onclick="prepareFefo(false)">2. Siapkan Obat (FEFO Penuh)</button>
                <button type="button" id="btnFefoPartial" class="btn simrs-btn-warning-soft btn-sm" onclick="prepareFefo(true)">2b. Siapkan Sebagian / Beli Luar</button>
                <button type="button" id="btnObatSiap" class="btn btn-primary btn-sm" onclick="markReady()">3. Obat Siap (Task 7)</button>
                <a id="btnCetakEtiket" href="#" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Etiket Thermal</a>
                <a id="btnCetakSalinan" href="#" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Salinan Resep A5</a>
            </div>

            <div style="padding:12px 14px;border:1px solid var(--simrs-border-strong, #CBE0DF);background:var(--simrs-surface-soft, #F2F8F7);border-radius:14px;margin-bottom:12px;">
                <label style="font-weight:600;color:var(--simrs-ink, #0E2425);">4. Verifikasi 2 Identitas Pasien &amp; Serahkan Obat + KIE</label>
                <div style="display:flex;gap:8px;margin-top:8px;">
                    <input type="text" id="kieInput" class="input" style="flex:1;" placeholder="Catatan KIE (mis. 5 benar obat sudah dijelaskan)">
                    <button type="button" id="btnSerahkan" class="btn btn-primary btn-sm" onclick="handover()">Serahkan Obat + KIE</button>
                </div>
            </div>

            <!-- Retur -->
            <div style="padding:12px 14px;border:1px solid var(--simrs-border, #E2EFEF);border-radius:14px;">
                <strong>Retur Dispensing</strong>
                <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;">
                    <select id="retDetailId" class="select" style="max-width:220px;"></select>
                    <input type="number" id="retQty" class="input" value="1" min="1" style="max-width:90px;">
                    <input type="text" id="retAlasan" class="input" style="flex:1;min-width:160px;" placeholder="Alasan retur...">
                    <button type="button" id="btnRetur" class="btn simrs-btn-danger-outline btn-sm" onclick="submitReturn()">Proses Retur</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Klarifikasi -->
<div class="modal-backdrop" id="clarifyModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header"><h3>Kirim Klarifikasi Resep ke Dokter</h3><button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="document.getElementById('clarifyModal').classList.remove('open')"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button></div>
        <div class="modal-body">
            <div class="form-field"><label>Kategori</label><select id="clarKat" class="select"><option value="STOK_KOSONG">STOK_KOSONG</option><option value="DOSIS">DOSIS</option><option value="INTERAKSI">INTERAKSI</option><option value="ALERGI">ALERGI</option></select></div>
            <div class="form-field full"><label>Pesan Klarifikasi *</label><textarea id="clarPesan" class="input" rows="3"></textarea></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="document.getElementById('clarifyModal').classList.remove('open')">Batal</button>
            <button type="button" class="btn btn-primary" onclick="sendClarify()">Kirim</button>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const BASE_API = '<?= base_url('farmasi/api') ?>';
const esc = SimrsAdmin.escapeHtml;
let curResepId = null;

function openClarifyModal() { document.getElementById('clarifyModal').classList.add('open'); }

async function loadQueue() {
    const st = document.getElementById('filterDisp').value;
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/queue${st ? `?status=${encodeURIComponent(st)}` : ''}`);
    const rows = res.data || [];
    const cMen = rows.filter(r => r.status_dispensing === 'MENUNGGU_TELAAH').length;
    const cKlr = rows.filter(r => r.status_dispensing === 'KLARIFIKASI').length;
    const cSia = rows.filter(r => r.status_dispensing === 'SIAP_SERAH').length;
    const cSel = rows.filter(r => r.status_dispensing === 'DISERAHKAN' || r.status_dispensing === 'DISERAHKAN_SEBAGIAN').length;
    const setTxt = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = String(v); };
    setTxt('rxStatMenunggu', cMen);
    setTxt('rxStatKlarifikasi', cKlr);
    setTxt('rxStatSiap', cSia);
    setTxt('rxStatSelesai', cSel);

    const DISP_BADGE = {
        MENUNGGU_TELAAH: { label: 'Menunggu Telaah', cls: 'badge-info' },
        DITELAAH: { label: 'Ditelaah', cls: 'badge-info' },
        KLARIFIKASI: { label: 'Klarifikasi', cls: 'badge-danger' },
        DISIAPKAN: { label: 'Disiapkan', cls: 'badge-warning' },
        DISERAHKAN_SEBAGIAN: { label: 'Sebagian', cls: 'badge-warning' },
        SIAP_SERAH: { label: 'Siap Serah', cls: 'badge-success' },
        DISERAHKAN: { label: 'Diserahkan', cls: 'badge-success' },
    };

    document.getElementById('rxQueueBody').innerHTML = rows.length === 0
        ? '<tr><td colspan="3" class="simrs-table-empty">Belum ada resep masuk.</td></tr>'
        : rows.map(r => {
            const bm = DISP_BADGE[r.status_dispensing] || { label: r.status_dispensing, cls: 'badge-muted' };
            const cleanNo = String(r.no_resep || '-').replace(/-V\d+$/i, '');
            return `
            <tr>
                <td>
                    <div class="rx-code-row">
                        <strong class="simrs-num" style="white-space:nowrap;">${esc(cleanNo)}</strong>
                        <span class="badge badge-muted" style="padding:2px 7px;font-size:10.5px;">v${esc(r.versi_ke)}</span>
                    </div>
                    <div class="rx-patient-name">${esc(r.nama_lengkap)}</div>
                    <div class="rx-patient-meta">${esc(r.no_rm)} &middot; ${esc(r.nama_poli)}</div>
                </td>
                <td class="rx-col-status"><span class="badge ${bm.cls}">${esc(bm.label)}</span></td>
                <td><button class="btn btn-primary btn-sm" onclick="openResep(${Number(r.resep_id)})">Proses</button></td>
            </tr>`;
        }).join('');
}

function applyPharmacyStepButtons(statusDispensing) {
    const st = String(statusDispensing || 'MENUNGGU_TELAAH').toUpperCase();
    const map = {
        btnTelaah: st === 'MENUNGGU_TELAAH',
        btnKlarifikasi: st === 'MENUNGGU_TELAAH' || st === 'DITELAAH',
        btnFefoFull: st === 'DITELAAH',
        btnFefoPartial: st === 'DITELAAH',
        btnObatSiap: st === 'DISIAPKAN' || st === 'DISERAHKAN_SEBAGIAN',
        btnSerahkan: st === 'SIAP_SERAH',
        btnRetur: st === 'DISERAHKAN' || st === 'DISERAHKAN_SEBAGIAN',
    };
    Object.entries(map).forEach(([id, enabled]) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.disabled = !enabled;
        el.style.opacity = enabled ? '1' : '0.45';
    });
}

window.openResep = async (resepId) => {
    curResepId = resepId;
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${resepId}`);
    const d = res.data;
    const dp = d.dispensing;
    document.getElementById('rxEmpty').style.display = 'none';
    document.getElementById('rxBody').style.display = 'block';
    document.getElementById('rxBadge').textContent = dp.status_dispensing;
    document.getElementById('btnCetakEtiket').href = `<?= base_url('cetak/farmasi/etiket') ?>/${resepId}`;
    document.getElementById('btnCetakSalinan').href = `<?= base_url('cetak/farmasi/salinan-resep') ?>/${resepId}`;

    document.getElementById('rxInfo').innerHTML = `<strong>${esc(dp.no_resep)} (v${esc(dp.versi_ke)})</strong> | <span class="badge badge-info">${esc(dp.status_dispensing)}</span> | ${esc(dp.nama_lengkap)} (${esc(dp.no_rm)}) | Dokter: ${esc(dp.nama_dokter)}<div style="font-size:12px;color:#475569;margin-top:4px;">Order: ${esc(dp.status_order)} | Obat Siap: ${esc(dp.obat_siap_at || '-')} | Diserahkan: ${esc(dp.diserahkan_at || '-')}</div>`;
    applyPharmacyStepButtons(dp.status_dispensing);

    document.getElementById('rxItemsTable').innerHTML = `<table><thead><tr><th>Obat</th><th>Signa</th><th>Qty Diminta</th><th>Stok Depo</th></tr></thead><tbody>${
        (d.items || []).map(it => `<tr><td>${esc(it.nama_dagang)}</td><td>${esc(it.signa_terstruktur)}</td><td>${esc(it.qty_diminta)} ${esc(it.satuan)}</td><td><strong>${esc(it.stok_tersedia)}</strong></td></tr>`).join('')
    }</tbody></table>`;

    const dets = d.details || [];
    document.getElementById('rxBatchDetails').innerHTML = dets.length === 0 ? '' : `<table><thead><tr><th>Batch FEFO</th><th>Kadaluarsa</th><th>Terkunci</th><th>Diserahkan</th><th>Beli Luar</th><th>Retur</th></tr></thead><tbody>${
        dets.map(b => `<tr><td>${esc(b.nama_dagang)} (${esc(b.no_batch || 'NON-STOK')})</td><td>${esc(b.tgl_kadaluarsa || '-')}</td><td>${b.qty_terkunci}</td><td>${b.qty_diserahkan}</td><td>${b.qty_beli_luar}</td><td>${b.qty_retur}</td></tr>`).join('')
    }</tbody></table>`;

    document.getElementById('retDetailId').innerHTML = dets.filter(b => b.qty_diserahkan > 0).map(b => `<option value="${b.disp_detail_id}">${esc(b.nama_dagang)} (${esc(b.no_batch)})</option>`).join('');
};

window.startReview = async () => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${curResepId}/review`, {
        method: 'POST',
        body: { administratif: document.getElementById('telAdm').checked, farmasetik: document.getElementById('telFarm').checked, klinis: document.getElementById('telKlinis').checked }
    });
    SimrsAdmin.toast(res.message); loadQueue(); openResep(curResepId);
};
window.sendClarify = async () => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${curResepId}/clarify`, {
        method: 'POST',
        body: { kategori: document.getElementById('clarKat').value, pesan: document.getElementById('clarPesan').value }
    });
    SimrsAdmin.toast(res.message); document.getElementById('clarifyModal').classList.remove('open'); loadQueue(); openResep(curResepId);
};
window.prepareFefo = async (partial) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${curResepId}/prepare-fefo`, { method: 'POST', body: { allow_partial: partial } });
        SimrsAdmin.toast(res.message); loadQueue(); openResep(curResepId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};
window.markReady = async () => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${curResepId}/ready`, { method: 'POST', body: {} });
    SimrsAdmin.toast(res.message); loadQueue(); openResep(curResepId);
};
window.handover = async () => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${curResepId}/handover`, { method: 'POST', body: { catatan_kie: document.getElementById('kieInput').value } });
    SimrsAdmin.toast(res.message); loadQueue(); openResep(curResepId);
};
window.submitReturn = async () => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${curResepId}/return`, {
            method: 'POST',
            body: { disp_detail_id: document.getElementById('retDetailId').value, qty_retur: document.getElementById('retQty').value, alasan: document.getElementById('retAlasan').value }
        });
        SimrsAdmin.toast(res.message); loadQueue(); openResep(curResepId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

loadQueue();
</script>
<?= $this->endSection() ?>
