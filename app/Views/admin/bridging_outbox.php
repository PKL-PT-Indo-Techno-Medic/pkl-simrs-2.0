<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue"><span>Monitor Bridging Outbox Terenkripsi AES-256-GCM (FIFO)</span></div>
    <div class="card-panel-body">
        <div class="toolbar">
            <div class="filter-group">
                <input type="text" id="searchInput" class="input" placeholder="Cari kodebooking, endpoint, error...">
                <select id="filterTarget" class="select">
                    <option value="">Semua Target</option>
                    <option value="BPJS_ANTROL">BPJS_ANTROL</option>
                    <option value="SATUSEHAT">SATUSEHAT</option>
                </select>
                <select id="filterStatus" class="select">
                    <option value="">Semua Status</option>
                    <option value="PENDING">PENDING</option>
                    <option value="BLOCKED_DEPENDENCY">BLOCKED_DEPENDENCY</option>
                    <option value="SENT">SENT</option>
                    <option value="FAILED">FAILED</option>
                    <option value="DEAD_LETTER">DEAD_LETTER</option>
                </select>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Booking &amp; Seq</th><th>Target &amp; Aksi</th><th>Preview Ter-Masking</th><th>Status &amp; Retry</th><th>Error Ter-Masking</th><th>Aksi</th></tr></thead>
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
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const API_URL = '<?= base_url('api/admin/bridging-outbox') ?>';
const esc = SimrsAdmin.escapeHtml;
const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { target_sistem: '#filterTarget', status: '#filterStatus' },
    defaultSort: 'outbox_id',
    defaultDir: 'desc',
    colCount: 6,
    renderRow: (r) => {
        const cls = r.status === 'SENT' ? 'badge-success' : (['DEAD_LETTER', 'BLOCKED_DEPENDENCY'].includes(r.status) ? 'badge-danger' : 'badge-warning');
        return `
            <tr>
                <td><strong>${esc(r.kodebooking)}</strong><div>Seq #${esc(r.sequence_no)}</div></td>
                <td><span class="badge badge-info">${esc(r.target_sistem)}</span><div><code>${esc(r.endpoint_action)}</code></div></td>
                <td><pre style="margin:0;font-size:11px;max-width:260px;overflow:auto;">${esc(r.payload_masked_preview || '-')}</pre></td>
                <td><span class="badge ${cls}">${esc(r.status)}</span><div style="font-size:11.5px;">Retry: ${esc(r.retry_count)} | HTTP ${esc(r.last_http_code || '-')}</div></td>
                <td style="font-size:12px;color:#b91c1c;">${esc(r.last_error_masked || '-')}</td>
                <td>${r.status !== 'SENT' ? `<button class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:5px;" onclick="retrigger(${Number(r.outbox_id)})"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg> Re-Trigger</button>` : '<span style="color:#059669;">Terkirim</span>'}</td>
            </tr>
        `;
    }
});

window.retrigger = async (id) => {
    const res = await SimrsAdmin.apiRequest(`${API_URL}/${id}/retrigger`, { method: 'POST', body: {} });
    SimrsAdmin.toast(res.message);
    table.reload();
};
</script>
<?= $this->endSection() ?>
