<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php $spriteUrl = base_url('assets/icons/simrs-icons.svg?v=1'); ?>
<div class="card" style="margin-bottom:20px;" id="laporanConfig"
     data-kunjungan-url="<?= esc(base_url('api/laporan/kunjungan'), 'attr') ?>"
     data-task-url="<?= esc(base_url('api/laporan/task-compliance'), 'attr') ?>"
     data-rekap-url="<?= esc(base_url('api/laporan/rekap'), 'attr') ?>"
     data-export-url="<?= esc(base_url('api/laporan/export'), 'attr') ?>"
     data-thermal-base-url="<?= esc(base_url('cetak/thermal'), 'attr') ?>"
     data-sep-base-url="<?= esc(base_url('cetak/sep'), 'attr') ?>">
    <div class="simrs-toolbar-inline" style="margin-bottom:0;">
        <input type="text" id="searchInput" class="input simrs-input-pill" placeholder="Cari booking, no. rawat, no. RM, nama...">
        <input type="date" id="filterTglMulai" class="input" value="<?= esc($today) ?>" aria-label="Tanggal mulai">
        <input type="date" id="filterTglSelesai" class="input" value="<?= esc($today) ?>" aria-label="Tanggal selesai">
        <select id="filterZona" class="select" aria-label="Filter zona">
            <option value="">Semua Zona</option>
            <option value="ZONA_1">Zona 1</option>
            <option value="ZONA_2">Zona 2</option>
        </select>
        <select id="filterPoli" class="select" aria-label="Filter poliklinik">
            <option value="">Semua Poliklinik</option>
            <?php foreach ($poliOptions as $p): ?>
                <option value="<?= esc((string) $p['id']) ?>"><?= esc($p['nama_poli']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="filterDokter" class="select" aria-label="Filter dokter">
            <option value="">Semua Dokter</option>
            <?php foreach ($dokterOptions as $d): ?>
                <option value="<?= esc((string) $d['id']) ?>"><?= esc($d['nama_dokter']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="filterPenjamin" class="select" aria-label="Filter penjamin">
            <option value="">Semua Penjamin</option>
            <?php foreach ($penjaminOptions as $pen): ?>
                <option value="<?= esc((string) $pen['id']) ?>"><?= esc($pen['nama_penjamin']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="filterKanal" class="select" aria-label="Filter kanal">
            <option value="">Semua Kanal</option>
            <option value="EPASIEN">E-Pasien</option>
            <option value="MJKN">Mobile JKN</option>
            <option value="APM">Kios APM</option>
            <option value="LOKET">Loket Admisi</option>
        </select>
        <select id="filterStatus" class="select" aria-label="Filter status">
            <option value="">Semua Status</option>
            <option value="BOOKED">Terdaftar</option>
            <option value="CHECKED_IN">Check-In</option>
            <option value="PENDING_BRIDGING">Menunggu Bridging</option>
            <option value="DIPANGGIL">Dipanggil</option>
            <option value="SELESAI">Selesai</option>
            <option value="BATAL">Batal</option>
        </select>
        <select id="perPageSelect" class="select" aria-label="Jumlah baris per halaman">
            <option value="20" selected>20 / hal</option>
            <option value="50">50 / hal</option>
            <option value="100">100 / hal</option>
        </select>
        <div class="card-header-actions" style="margin-left:auto;">
            <button type="button" class="btn btn-outline" id="btnExportCsv">
                <svg class="ui-icon" width="15" height="15" aria-hidden="true"><use href="<?= esc($spriteUrl . '#icon-laporan', 'attr') ?>"></use></svg>
                Export CSV
            </button>
            <button type="button" class="btn btn-primary" id="btnExportPdf">
                Export PDF
            </button>
        </div>
    </div>

    <div class="simrs-tab-strip">
        <button type="button" class="btn btn-primary btn-sm" id="tabBtnKunjungan" onclick="switchTab('kunjungan')">Riwayat Kunjungan Harian</button>
        <button type="button" class="btn btn-outline btn-sm" id="tabBtnTask" onclick="switchTab('task')">Kepatuhan Waktu Tunggu</button>
        <button type="button" class="btn btn-outline btn-sm" id="tabBtnRekap" onclick="switchTab('rekap')">Rekap Agregasi</button>
        <a href="<?= esc(base_url('cetak/thermal/PREVIEW-001?width=80')) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="margin-left:auto;">Preview Thermal 80mm</a>
        <a href="<?= esc(base_url('cetak/sep/SEP-PREVIEW-001?paper=A5')) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Preview SEP A5</a>
    </div>
</div>

<!-- TAB 1: KUNJUNGAN HARIAN -->
<div class="card card-panel" id="tabKunjungan">
    <div class="card-header-clean"><span>Kunjungan Harian</span></div>
    <div class="card-panel-body">
        <div id="kunjunganNotice" class="alert alert-success" style="display:none;"></div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="sortable" data-sort="tgl_periksa">Tanggal</th>
                        <th class="sortable" data-sort="kode_booking">Booking &amp; No. Rawat</th>
                        <th>Pasien (Masked)</th>
                        <th>Poli &amp; Dokter</th>
                        <th>Kanal &amp; Penjamin</th>
                        <th class="sortable" data-sort="status_antrean">Status</th>
                        <th>Cetak</th>
                    </tr>
                </thead>
                <tbody id="tableBody"></tbody>
            </table>
        </div>
        <div class="pagination-bar">
            <span id="metaInfo">Memuat...</span>
            <div class="pagination-controls">
                <button type="button" class="btn btn-outline btn-sm" id="btnPrev">Sebelumnya</button>
                <button type="button" class="btn btn-outline btn-sm" id="btnNext">Berikutnya</button>
            </div>
        </div>
    </div>
</div>

<!-- TAB 2: KEPATUHAN TASK ID -->
<div class="card card-panel" id="tabTask" style="display:none;">
    <div class="card-header-clean"><span>Kepatuhan Waktu Tunggu Task ID</span></div>
    <div class="card-panel-body">
        <div id="taskNotice" class="alert alert-success" style="display:none;"></div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kode Booking</th>
                        <th>Pasien &amp; Poli</th>
                        <th>Kanal</th>
                        <th class="simrs-num-right">Tunggu T1 ke T2</th>
                        <th class="simrs-num-right">Layan T2 ke T3</th>
                        <th class="simrs-num-right">Tunggu T3 ke T4</th>
                        <th>Urutan</th>
                    </tr>
                </thead>
                <tbody id="taskBody"></tbody>
            </table>
        </div>
        <div class="pagination-bar">
            <span id="taskMetaInfo">Memuat...</span>
            <div class="pagination-controls">
                <button type="button" class="btn btn-outline btn-sm" id="taskPrev">Sebelumnya</button>
                <button type="button" class="btn btn-outline btn-sm" id="taskNext">Berikutnya</button>
            </div>
        </div>
    </div>
</div>

<!-- TAB 3: REKAP AGREGASI -->
<div class="card card-panel" id="tabRekap" style="display:none;">
    <div class="card-header-clean">
        <span>Rekap Agregasi Kunjungan</span>
        <div class="card-header-actions">
            <select id="rekapDimension" class="select" aria-label="Dimensi pengelompokan">
                <option value="poli">Per Poliklinik</option>
                <option value="dokter">Per Dokter</option>
                <option value="zona">Per Zona Layanan</option>
                <option value="kanal">Per Kanal</option>
                <option value="penjamin">Per Penjamin</option>
            </select>
            <button type="button" class="btn btn-outline btn-sm" onclick="loadRekap()">Muat Rekap</button>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama / Dimensi</th>
                    <th class="simrs-num-right">Total</th>
                    <th class="simrs-num-right">Terdaftar</th>
                    <th class="simrs-num-right">Hadir / Selesai</th>
                    <th class="simrs-num-right">Menunggu Bridging</th>
                    <th class="simrs-num-right">Batal</th>
                </tr>
            </thead>
            <tbody id="rekapBody"></tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const esc = SimrsAdmin.escapeHtml;
const lapCfg = document.getElementById('laporanConfig').dataset;

const STATUS_LABEL = {
    BOOKED: 'Terdaftar',
    CHECKED_IN: 'Check-In',
    PENDING_BRIDGING: 'Menunggu Bridging',
    DIPANGGIL: 'Dipanggil',
    SELESAI: 'Selesai',
    BATAL: 'Batal',
};

const KANAL_LABEL = {
    EPASIEN: 'E-Pasien',
    MJKN: 'Mobile JKN',
    APM: 'Kios APM',
    LOKET: 'Loket',
};

function statusBadgeClass(st) {
    if (st === 'SELESAI' || st === 'CHECKED_IN') return 'badge-success';
    if (st === 'BATAL') return 'badge-danger';
    if (st === 'PENDING_BRIDGING') return 'badge-warning';
    return 'badge-info';
}

const table = SimrsAdmin.createServerTable({
    endpoint: lapCfg.kunjunganUrl,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: {
        tgl_mulai: '#filterTglMulai',
        tgl_selesai: '#filterTglSelesai',
        zona_layanan: '#filterZona',
        poli_id: '#filterPoli',
        dokter_id: '#filterDokter',
        penjamin_id: '#filterPenjamin',
        kanal: '#filterKanal',
        status: '#filterStatus',
    },
    defaultSort: 'tgl_periksa',
    defaultDir: 'desc',
    colCount: 7,
    renderRow: (row) => {
        const stRaw = String(row.status_antrean || '');
        const knRaw = String(row.kanal_daftar || '');
        return `
        <tr>
            <td class="simrs-num">${esc(row.tgl_periksa)}</td>
            <td>
                <strong class="simrs-num">${esc(row.kode_booking)}</strong>
                <div class="simrs-cell-sub simrs-num">${esc(row.no_rawat)} &middot; No. ${esc(row.nomor_antrean)}</div>
            </td>
            <td>
                <div><strong>${esc(row.nama_lengkap)}</strong> <span class="simrs-cell-sub simrs-num">(${esc(row.no_rm)})</span></div>
                <div class="simrs-cell-sub simrs-num">NIK: ${esc(row.nik_masked)} &middot; BPJS: ${esc(row.no_bpjs_masked)}</div>
            </td>
            <td>
                <div>${esc(row.nama_poli)} <span class="badge badge-info">Zona ${esc(String(row.zona_layanan || '').replace(/^ZONA_/i, ''))}</span></div>
                <div class="simrs-cell-sub">${esc(row.nama_dokter)} (${esc(row.sesi)})</div>
            </td>
            <td>
                <span class="badge badge-muted">${esc(KANAL_LABEL[knRaw] || knRaw)}</span>
                <div class="simrs-cell-sub">${esc(row.nama_penjamin)}</div>
            </td>
            <td><span class="badge ${statusBadgeClass(stRaw)}">${esc(STATUS_LABEL[stRaw] || stRaw)}</span></td>
            <td>
                <div class="simrs-action-group">
                    <a href="${lapCfg.thermalBaseUrl}/${encodeURIComponent(row.kode_booking)}?width=80" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Thermal</a>
                    ${row.no_sep ? `<a href="${lapCfg.sepBaseUrl}/${encodeURIComponent(row.no_sep)}?paper=A5" target="_blank" rel="noopener" class="btn btn-outline btn-sm">SEP A5</a>` : ''}
                </div>
            </td>
        </tr>
    `;
    }
});

table.state.filters.tgl_mulai = document.getElementById('filterTglMulai').value;
table.state.filters.tgl_selesai = document.getElementById('filterTglSelesai').value;
table.reload();

let taskPage = 1;
async function loadTaskCompliance() {
    const qs = new URLSearchParams({
        page: taskPage,
        per_page: document.getElementById('perPageSelect').value,
        tgl_mulai: document.getElementById('filterTglMulai').value,
        tgl_selesai: document.getElementById('filterTglSelesai').value,
        poli_id: document.getElementById('filterPoli').value,
        kanal: document.getElementById('filterKanal').value,
        search: document.getElementById('searchInput').value.trim(),
    });
    const res = await SimrsAdmin.apiRequest(`${lapCfg.taskUrl}?${qs.toString()}`);
    const body = document.getElementById('taskBody');
    const notice = document.getElementById('taskNotice');
    if (res.notice) {
        notice.textContent = res.notice;
        notice.style.display = 'block';
    } else {
        notice.style.display = 'none';
    }
    const rows = res.data || [];
    body.innerHTML = rows.length === 0
        ? '<tr><td colspan="8" class="simrs-table-empty">Belum ada data waktu tunggu pada filter ini.</td></tr>'
        : rows.map((r) => `
            <tr>
                <td class="simrs-num">${esc(r.tgl_periksa)}</td>
                <td><strong class="simrs-num">${esc(r.kode_booking)}</strong></td>
                <td>${esc(r.nama_lengkap)}<div class="simrs-cell-sub">${esc(r.nama_poli)}</div></td>
                <td><span class="badge badge-muted">${esc(KANAL_LABEL[r.kanal_daftar] || r.kanal_daftar)}</span></td>
                <td class="simrs-num-right">${r.tunggu_t1_t2_mnt !== null ? `${esc(r.tunggu_t1_t2_mnt)} menit` : '-'}</td>
                <td class="simrs-num-right">${r.layan_t2_t3_mnt !== null ? `${esc(r.layan_t2_t3_mnt)} menit` : '-'}</td>
                <td class="simrs-num-right">${r.tunggu_t3_t4_mnt !== null ? `${esc(r.tunggu_t3_t4_mnt)} menit` : '-'}</td>
                <td><span class="badge ${r.urutan_valid ? 'badge-success' : 'badge-danger'}">${r.urutan_valid ? 'Valid' : 'Anomali'}</span></td>
            </tr>
        `).join('');
    const m = res.meta || {};
    document.getElementById('taskMetaInfo').textContent = `Halaman ${m.current_page || 1} dari ${m.total_pages || 1} (Total ${m.total_data || 0} data)`;
    document.getElementById('taskPrev').disabled = !m.has_prev;
    document.getElementById('taskNext').disabled = !m.has_next;
}
document.getElementById('taskPrev').addEventListener('click', () => { if (taskPage > 1) { taskPage--; loadTaskCompliance(); } });
document.getElementById('taskNext').addEventListener('click', () => { taskPage++; loadTaskCompliance(); });

async function loadRekap() {
    const qs = new URLSearchParams({
        dimension: document.getElementById('rekapDimension').value,
        tgl_mulai: document.getElementById('filterTglMulai').value,
        tgl_selesai: document.getElementById('filterTglSelesai').value,
        poli_id: document.getElementById('filterPoli').value,
        penjamin_id: document.getElementById('filterPenjamin').value,
    });
    const res = await SimrsAdmin.apiRequest(`${lapCfg.rekapUrl}?${qs.toString()}`);
    const rows = res.data || [];
    document.getElementById('rekapBody').innerHTML = rows.length === 0
        ? '<tr><td colspan="7" class="simrs-table-empty">Belum ada data rekap pada filter ini.</td></tr>'
        : rows.map((r) => `
            <tr>
                <td><code class="simrs-code-clean">${esc(r.kode)}</code></td>
                <td><strong>${esc(r.label)}</strong></td>
                <td class="simrs-num-right"><strong>${esc(r.total_kunjungan)}</strong></td>
                <td class="simrs-num-right">${esc(r.total_booked)}</td>
                <td class="simrs-num-right">${esc(r.total_hadir)}</td>
                <td class="simrs-num-right">${esc(r.total_pending_bridging)}</td>
                <td class="simrs-num-right">${esc(r.total_batal)}</td>
            </tr>
        `).join('');
}

window.switchTab = (tab) => {
    document.getElementById('tabKunjungan').style.display = tab === 'kunjungan' ? 'block' : 'none';
    document.getElementById('tabTask').style.display = tab === 'task' ? 'block' : 'none';
    document.getElementById('tabRekap').style.display = tab === 'rekap' ? 'block' : 'none';

    document.getElementById('tabBtnKunjungan').className = tab === 'kunjungan' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
    document.getElementById('tabBtnTask').className = tab === 'task' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
    document.getElementById('tabBtnRekap').className = tab === 'rekap' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';

    if (tab === 'task') loadTaskCompliance();
    if (tab === 'rekap') loadRekap();
};

function buildExportUrl(format) {
    const qs = new URLSearchParams({
        format,
        tgl_mulai: document.getElementById('filterTglMulai').value,
        tgl_selesai: document.getElementById('filterTglSelesai').value,
        zona_layanan: document.getElementById('filterZona').value,
        poli_id: document.getElementById('filterPoli').value,
        dokter_id: document.getElementById('filterDokter').value,
        penjamin_id: document.getElementById('filterPenjamin').value,
        kanal: document.getElementById('filterKanal').value,
        status: document.getElementById('filterStatus').value,
        search: document.getElementById('searchInput').value.trim(),
    });
    return `${lapCfg.exportUrl}?${qs.toString()}`;
}

document.getElementById('btnExportCsv').addEventListener('click', () => {
    window.location.href = buildExportUrl('csv');
});
document.getElementById('btnExportPdf').addEventListener('click', () => {
    window.open(buildExportUrl('pdf'), '_blank', 'noopener');
});
</script>
<?= $this->endSection() ?>
