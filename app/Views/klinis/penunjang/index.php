<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="form-grid" style="grid-template-columns: 1fr 1.25fr; align-items:start; gap:16px;">
    <div class="card card-panel">
        <div class="card-header-blue">
            <span>Antrean Order Penunjang (Lab, Radiologi &amp; Rehab)</span>
            <button type="button" class="btn btn-sm" style="background:#fff;color:#1e88e5;" onclick="loadOrders()">Segarkan</button>
        </div>
        <div class="card-panel-body">
            <div class="toolbar" style="margin-bottom:10px;">
                <div class="filter-group">
                    <select id="filterUnit" class="select" onchange="loadOrders()">
                        <option value="">Semua Unit</option>
                        <option value="LAB">LAB</option>
                        <option value="RADIOLOGI">RADIOLOGI</option>
                        <option value="REHAB">REHAB</option>
                    </select>
                    <select id="filterOrderStatus" class="select" onchange="loadOrders()">
                        <option value="">Semua Status</option>
                        <option value="DIMINTA">DIMINTA</option>
                        <option value="DITERIMA">DITERIMA</option>
                        <option value="DIPROSES">DIPROSES</option>
                        <option value="TERVALIDASI">TERVALIDASI</option>
                    </select>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>No. Order &amp; Pasien</th><th>Unit</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody id="orderQueueBody"><tr><td colspan="4" style="text-align:center;color:#64748b;">Memuat order...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card card-panel">
        <div class="card-header-blue">
            <span>Input &amp; Validasi Hasil Penunjang</span>
            <span id="orderBadge" class="badge badge-muted">Pilih Order</span>
        </div>
        <div class="card-panel-body" id="orderEmpty"><p style="color:#64748b;margin:0;">Pilih order di sebelah kiri untuk memproses dan memvalidasi hasil.</p></div>
        <div class="card-panel-body" id="orderDetailBody" style="display:none;">
            <div id="orderMetaBox" style="padding:10px 12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:12px;"></div>
            <div id="orderItemsWrap"></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
                <button type="button" id="btnAcceptOrder" class="btn btn-outline btn-sm" onclick="acceptOrder()">Terima / Mulai Proses</button>
                <button type="button" id="btnValidateOrder" class="btn btn-primary btn-sm" onclick="validateOrder()">Validasi &amp; Kunci Hasil (Re-Visit Dokter)</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const PNJ_API = '<?= base_url('penunjang/api') ?>';
const esc = SimrsAdmin.escapeHtml;
let curOrder = null;

async function loadOrders() {
    const unit = document.getElementById('filterUnit').value;
    const st = document.getElementById('filterOrderStatus').value;
    const qs = new URLSearchParams();
    if (unit) qs.set('unit', unit);
    if (st) qs.set('status', st);
    const res = await SimrsAdmin.apiRequest(`${PNJ_API}/queue${qs.toString() ? '?' + qs.toString() : ''}`);
    const rows = res.data || [];
    const tbody = document.getElementById('orderQueueBody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#64748b;">Belum ada order penunjang.</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(r => `
        <tr>
            <td>
                <strong>${esc(r.no_order)}</strong>
                ${r.prioritas === 'CITO' ? '<span class="badge badge-danger" style="margin-left:4px;">CITO</span>' : ''}
                ${r.perlu_isolasi_ppi ? `<span class="badge badge-warning" style="margin-left:4px;">PPI: ${esc(r.kewaspadaan_ppi)}</span>` : ''}
                <div style="font-size:12px;color:#475569;">${esc(r.nama_lengkap)} (${esc(r.no_rm)}) | ${esc(r.nama_poli)}</div>
            </td>
            <td><span class="badge badge-info">${esc(r.unit_penunjang)}</span></td>
            <td><span class="badge ${r.status_order === 'TERVALIDASI' ? 'badge-success' : 'badge-warning'}">${esc(r.status_order)}</span></td>
            <td><button class="btn btn-outline btn-sm" onclick="openOrder(${Number(r.order_penunjang_id)})">Buka</button></td>
        </tr>
    `).join('');
}

window.openOrder = async (id) => {
    const res = await SimrsAdmin.apiRequest(`${PNJ_API}/orders/${id}`);
    curOrder = res.data;
    document.getElementById('orderEmpty').style.display = 'none';
    document.getElementById('orderDetailBody').style.display = 'block';
    document.getElementById('orderBadge').textContent = curOrder.status_order;
    document.getElementById('orderMetaBox').innerHTML = `
        <strong>${esc(curOrder.no_order)}</strong> (${esc(curOrder.unit_penunjang)} - ${esc(curOrder.prioritas)})
        <div style="font-size:12.5px;color:#475569;margin-top:4px;">
            Pasien: <strong>${esc(curOrder.nama_lengkap)}</strong> (${esc(curOrder.no_rm)}) | Pengirim: ${esc(curOrder.nama_dokter)} (${esc(curOrder.nama_poli)})<br>
            Indikasi Klinis: ${esc(curOrder.indikasi_klinis)}
            ${curOrder.perlu_isolasi_ppi ? `<br><span class="badge badge-warning">Kewaspadaan Isolasi PPI: ${esc(curOrder.kewaspadaan_ppi)}</span>` : ''}
        </div>
    `;
    const locked = !!curOrder.is_locked;
    document.getElementById('btnAcceptOrder').disabled = locked;
    document.getElementById('btnValidateOrder').disabled = locked;
    document.getElementById('orderItemsWrap').innerHTML = (curOrder.items || []).map(it => `
        <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:8px;">
            <strong>${esc(it.kode_pemeriksaan)} - ${esc(it.nama_pemeriksaan)}</strong>
            <div style="font-size:11.5px;color:#64748b;margin-bottom:6px;">Rujukan: ${esc(it.nilai_rujukan || '-')} (${esc(it.satuan || '-')})</div>
            <div class="form-grid">
                <div class="form-field"><label>Hasil Nilai *</label><input type="text" class="input pnj-val" data-iid="${Number(it.item_penunjang_id)}" value="${esc(it.hasil_nilai || '')}" ${locked ? 'disabled' : ''}></div>
                <div class="form-field"><label>Flag</label><select class="select pnj-flag" data-iid="${Number(it.item_penunjang_id)}" ${locked ? 'disabled' : ''}>
                    ${['NORMAL','TINGGI','RENDAH','KRITIS'].map(f => `<option value="${f}" ${(it.flag_abnormal || 'NORMAL') === f ? 'selected' : ''}>${f}</option>`).join('')}
                </select></div>
                <div class="form-field full"><label>Kesan / Expertise (Opsional)</label><input type="text" class="input pnj-exp" data-iid="${Number(it.item_penunjang_id)}" value="${esc(it.kesan_expertise || '')}" ${locked ? 'disabled' : ''}></div>
            </div>
        </div>
    `).join('');
};

window.acceptOrder = async () => {
    if (!curOrder) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${PNJ_API}/orders/${curOrder.order_penunjang_id}/accept`, { method: 'POST', body: {} });
        SimrsAdmin.toast(res.message);
        await loadOrders();
        await openOrder(curOrder.order_penunjang_id);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.validateOrder = async () => {
    if (!curOrder) return;
    const results = {};
    document.querySelectorAll('.pnj-val').forEach(el => {
        const iid = el.dataset.iid;
        results[iid] = {
            hasil_nilai: el.value,
            flag_abnormal: document.querySelector(`.pnj-flag[data-iid="${iid}"]`)?.value || 'NORMAL',
            kesan_expertise: document.querySelector(`.pnj-exp[data-iid="${iid}"]`)?.value || '',
        };
    });
    try {
        const res = await SimrsAdmin.apiRequest(`${PNJ_API}/orders/${curOrder.order_penunjang_id}/validate`, {
            method: 'POST',
            body: { results }
        });
        SimrsAdmin.toast(res.message);
        await loadOrders();
        await openOrder(curOrder.order_penunjang_id);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

loadOrders();
</script>
<?= $this->endSection() ?>
