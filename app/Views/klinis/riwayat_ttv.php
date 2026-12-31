<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<style>
.ttv-filter-bar {
    display: grid;
    grid-template-columns: minmax(220px, 1.4fr) minmax(180px, 1fr) repeat(2, minmax(145px, 0.8fr)) auto;
    gap: 10px;
    align-items: end;
}
.ttv-record-list {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.ttv-card {
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 10px;
    background: #ffffff;
    overflow: hidden;
}
.ttv-card-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    padding: 10px 14px;
    background: #f8fafc;
    border-bottom: 1px solid var(--border, #e2e8f0);
}
.ttv-card-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    padding: 12px 14px;
}
.ttv-block {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 10px 12px;
    font-size: 12.5px;
    line-height: 1.55;
    min-width: 0;
}
.ttv-block-title {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #0369a1;
    margin-bottom: 6px;
}
.ttv-kv {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    border-bottom: 1px dashed #e2e8f0;
    padding: 2px 0;
}
.ttv-kv:last-child {
    border-bottom: none;
}
.ttv-kv span:first-child {
    color: #64748b;
}
.ttv-kv strong {
    color: #0f172a;
    text-align: right;
    word-break: break-word;
}
.ttv-copy-btn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    padding: 5px 10px;
    white-space: nowrap;
}
.ttv-readonly-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
    font-weight: 600;
    padding: 3px 8px;
    border-radius: 999px;
    background: #e0f2fe;
    color: #075985;
}
@media (max-width: 1100px) {
    .ttv-filter-bar { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .ttv-card-grid { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .ttv-filter-bar { grid-template-columns: 1fr; }
}
</style>

<div class="card card-panel">
    <div class="card-header-blue">
        <span>Log Kronologis Riwayat TTV Pasien (PMK No. 24 Tahun 2022)</span>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <span class="ttv-readonly-pill" title="Dikunci permanen oleh Trigger PostgreSQL BEFORE UPDATE OR DELETE">Read-Only · Immutable</span>
            <button type="button" id="btnAutoRefreshToggle" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;white-space:nowrap;">Auto-Refresh: ON (30d)</button>
            <button type="button" id="btnManualRefreshTtv" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;white-space:nowrap;">Segarkan</button>
        </div>
    </div>

    <div class="card-panel-body">
        <div class="ttv-filter-bar" style="margin-bottom:14px;">
            <div class="form-field" style="margin-bottom:0;">
                <label for="ttvSearch">Cari No. RM / Nama Pasien / Petugas</label>
                <input type="text" id="ttvSearch" class="input" placeholder="Ketik RM-2026-0001 atau nama pasien...">
            </div>
            <div class="form-field" style="margin-bottom:0;">
                <label for="ttvUnit">Unit Layanan</label>
                <select id="ttvUnit" class="select">
                    <option value="">Semua Unit</option>
                    <?php foreach ($units ?? [] as $u): ?>
                        <option value="<?= esc((string) $u['nama_poli'], 'attr') ?>"><?= esc((string) $u['nama_poli']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field" style="margin-bottom:0;">
                <label for="ttvTglDari">Dari Tanggal</label>
                <input type="date" id="ttvTglDari" class="input">
            </div>
            <div class="form-field" style="margin-bottom:0;">
                <label for="ttvTglSampai">Sampai Tanggal</label>
                <input type="date" id="ttvTglSampai" class="input">
            </div>
            <div style="display:flex;gap:6px;">
                <button type="button" id="btnFilterTtv" class="btn btn-primary btn-sm" style="min-height:38px;padding:0 14px;">Terapkan</button>
                <button type="button" id="btnResetTtv" class="btn btn-outline btn-sm" style="min-height:38px;padding:0 12px;">Reset</button>
            </div>
        </div>

        <div id="ttvSummaryBar" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px;font-size:12.5px;color:#475569;">
            <span id="ttvMetaText">Memuat riwayat TTV...</span>
            <span id="ttvSyncTime"></span>
        </div>

        <div id="ttvListContainer" class="ttv-record-list">
            <div style="text-align:center;padding:28px;color:#64748b;border:1px dashed #cbd5e1;border-radius:10px;">
                Memuat data riwayat tanda-tanda vital...
            </div>
        </div>

        <div id="ttvPagination" style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;gap:8px;flex-wrap:wrap;"></div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/simrs-ttv-sync.js?v=1') ?>"></script>
<script>
(() => {
    const API_URL = '<?= base_url('api/ttv/riwayat') ?>';
    const esc = SimrsAjax.esc;
    const state = { page: 1, perPage: 20, auto: true };
    const copyMap = new Map();

    function statusBadge(status) {
        if (status === 'KRITIS') return '<span class="badge badge-danger">KRITIS</span>';
        if (status === 'WASPADA') return '<span class="badge badge-warning">WASPADA</span>';
        return '<span class="badge badge-success">STABIL</span>';
    }

    function fmtWaktu(iso) {
        if (!iso) return '-';
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) return String(iso);
        const pad = (n) => String(n).padStart(2, '0');
        return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
    }

    function buildQuery() {
        const params = new URLSearchParams();
        params.set('page', String(state.page));
        params.set('per_page', String(state.perPage));
        const s = document.getElementById('ttvSearch').value.trim();
        const u = document.getElementById('ttvUnit').value.trim();
        const d1 = document.getElementById('ttvTglDari').value;
        const d2 = document.getElementById('ttvTglSampai').value;
        if (s) params.set('search', s);
        if (u) params.set('unit_layanan', u);
        if (d1) params.set('tgl_dari', d1);
        if (d2) params.set('tgl_sampai', d2);
        return params.toString();
    }

    async function fetchHistory() {
        const resp = await SimrsAjax.request(`${API_URL}?${buildQuery()}`, { method: 'GET', cancelKey: 'ttv_history' });
        if (!resp || resp.aborted || !resp.ok) return null;
        return resp.json;
    }

    function renderHistory(payload) {
        const rows = payload?.data || [];
        const meta = payload?.meta || { page: 1, total: 0, total_pages: 1 };
        const box = document.getElementById('ttvListContainer');
        copyMap.clear();

        document.getElementById('ttvMetaText').textContent = `Menampilkan ${rows.length} catatan (Total: ${meta.total} riwayat valid · urutan terbaru → terlama)`;
        document.getElementById('ttvSyncTime').textContent = `Sinkron terakhir: ${new Date().toLocaleTimeString('id-ID')}`;

        if (rows.length === 0) {
            box.innerHTML = `<div style="text-align:center;padding:30px;color:#64748b;border:1px dashed #cbd5e1;border-radius:10px;">
                Belum ada catatan riwayat TTV yang cocok dengan filter saat ini.
            </div>`;
        } else {
            box.innerHTML = rows.map((r) => {
                const id = Number(r.ttv_id);
                copyMap.set(id, String(r.copy_text || ''));
                const o2 = r.status_oksigen === 'UDARA_RUANGAN'
                    ? 'Udara Ruangan'
                    : `${String(r.status_oksigen).replace(/_/g, ' ')} (${r.o2_flow_lpm ?? '-'} L/mnt)`;
                const copyFrom = r.sumber_copy_ttv_id
                    ? `<span class="badge badge-info" style="font-size:10.5px;">Copy-Forward #${Number(r.sumber_copy_ttv_id)}</span>`
                    : '';
                return `
                <article class="ttv-card" data-ttv-id="${id}">
                    <div class="ttv-card-head">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <strong style="font-size:14px;color:#0f172a;">${esc(r.nama_pasien)}</strong>
                            <span class="badge badge-muted">${esc(r.no_rm_snapshot)}</span>
                            ${statusBadge(r.status_klinis)}
                            ${copyFrom}
                        </div>
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <span style="font-size:12px;color:#475569;">${esc(fmtWaktu(r.waktu_pemeriksaan))}</span>
                            <button type="button" class="btn btn-outline btn-sm ttv-copy-btn" data-copy-id="${id}">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                </svg>
                                <span>Salin Teks</span>
                            </button>
                        </div>
                    </div>
                    <div class="ttv-card-grid">
                        <div class="ttv-block">
                            <div class="ttv-block-title">1. Parameter Klinis Utama</div>
                            <div class="ttv-kv"><span>Tekanan Darah</span><strong>${esc(r.td_sistolik)}/${esc(r.td_diastolik)} mmHg (${esc(r.posisi_td)})</strong></div>
                            <div class="ttv-kv"><span>Nadi</span><strong>${esc(r.nadi_bpm)} bpm · ${esc(r.irama_nadi)}, ${esc(r.kekuatan_nadi)}</strong></div>
                            <div class="ttv-kv"><span>Respirasi (RR)</span><strong>${esc(r.rr_per_menit)} x/menit</strong></div>
                            <div class="ttv-kv"><span>Suhu</span><strong>${esc(r.suhu_c)} °C (${esc(r.lokasi_suhu)})</strong></div>
                            <div class="ttv-kv"><span>SpO2 / O2</span><strong>${esc(r.spo2_persen)}% · ${esc(o2)}</strong></div>
                        </div>
                        <div class="ttv-block">
                            <div class="ttv-block-title">2. Antropometri &amp; Kesadaran</div>
                            <div class="ttv-kv"><span>BB / TB / IMT</span><strong>${esc(r.bb_kg ?? '-')} kg / ${esc(r.tb_cm ?? '-')} cm / ${esc(r.imt ?? '-')}</strong></div>
                            <div class="ttv-kv"><span>Nyeri</span><strong>${esc(r.skor_nyeri)}/10 (${esc(r.metode_nyeri)})${r.lokasi_nyeri ? ' · ' + esc(r.lokasi_nyeri) : ''}</strong></div>
                            <div class="ttv-kv"><span>AVPU / GCS</span><strong>${esc(r.kesadaran_avpu)} · GCS ${esc(r.gcs_total)} (E${esc(r.gcs_e)} V${esc(r.gcs_v)} M${esc(r.gcs_m)})</strong></div>
                            <div class="ttv-kv"><span>LK / LILA</span><strong>${esc(r.lingkar_kepala_cm ?? '-')} cm / ${esc(r.lingkar_lengan_cm ?? '-')} cm</strong></div>
                        </div>
                        <div class="ttv-block">
                            <div class="ttv-block-title">3. Metadata &amp; Konteks</div>
                            <div class="ttv-kv"><span>Unit Layanan</span><strong>${esc(r.unit_layanan)}</strong></div>
                            <div class="ttv-kv"><span>Pemeriksa</span><strong>${esc(r.nama_petugas_snapshot)}</strong></div>
                            <div class="ttv-kv"><span>Indikasi Admisi</span><strong>${esc(r.indikasi_admisi || '-')}</strong></div>
                            <div class="ttv-kv"><span>Catatan</span><strong>${esc(r.catatan_kondisi || '-')}</strong></div>
                        </div>
                    </div>
                </article>`;
            }).join('');

            box.querySelectorAll('.ttv-copy-btn').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.dataset.copyId);
                    window.SimrsTtvSync.copyRecordText(copyMap.get(id) || '', btn);
                });
            });
        }

        const pag = document.getElementById('ttvPagination');
        pag.innerHTML = `
            <span style="font-size:12.5px;color:#475569;">Halaman ${Number(meta.page)} / ${Number(meta.total_pages)}</span>
            <div style="display:flex;gap:6px;">
                <button type="button" class="btn btn-outline btn-sm" id="ttvPrevPage" ${meta.page <= 1 ? 'disabled' : ''}>&laquo; Sebelumnya</button>
                <button type="button" class="btn btn-outline btn-sm" id="ttvNextPage" ${meta.page >= meta.total_pages ? 'disabled' : ''}>Berikutnya &raquo;</button>
            </div>
        `;
        document.getElementById('ttvPrevPage')?.addEventListener('click', () => {
            if (state.page > 1) { state.page--; poller.refreshNow(); }
        });
        document.getElementById('ttvNextPage')?.addEventListener('click', () => {
            if (state.page < meta.total_pages) { state.page++; poller.refreshNow(); }
        });
    }

    const poller = SimrsAjax.createSmartPoller({
        fetcher: fetchHistory,
        onChange: renderHistory,
        intervalMs: 30000,
    });

    const debouncedSearch = SimrsAjax.debounce(() => {
        state.page = 1;
        poller.refreshNow();
    }, 300);

    document.getElementById('ttvSearch').addEventListener('input', debouncedSearch);
    document.getElementById('ttvUnit').addEventListener('change', () => { state.page = 1; poller.refreshNow(); });
    document.getElementById('ttvTglDari').addEventListener('change', () => { state.page = 1; poller.refreshNow(); });
    document.getElementById('ttvTglSampai').addEventListener('change', () => { state.page = 1; poller.refreshNow(); });
    document.getElementById('btnFilterTtv').addEventListener('click', () => { state.page = 1; poller.refreshNow(); });
    document.getElementById('btnResetTtv').addEventListener('click', () => {
        document.getElementById('ttvSearch').value = '';
        document.getElementById('ttvUnit').value = '';
        document.getElementById('ttvTglDari').value = '';
        document.getElementById('ttvTglSampai').value = '';
        state.page = 1;
        poller.refreshNow();
    });
    document.getElementById('btnManualRefreshTtv').addEventListener('click', () => poller.refreshNow());
    document.getElementById('btnAutoRefreshToggle').addEventListener('click', (e) => {
        state.auto = !state.auto;
        if (state.auto) {
            poller.start();
            e.currentTarget.textContent = 'Auto-Refresh: ON (30d)';
        } else {
            poller.stop();
            e.currentTarget.textContent = 'Auto-Refresh: PAUSED';
        }
    });

    poller.start();
})();
</script>
<?= $this->endSection() ?>
