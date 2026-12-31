<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
$isPasienRole     = strtoupper((string) ($currentUser['kode_role'] ?? '')) === 'PASIEN';
$todayDate        = (string) ($todayDate ?? $today ?? date('Y-m-d'));
$tomorrowDate     = (string) ($tomorrowDate ?? date('Y-m-d', strtotime($todayDate . ' +1 day')));
$maxBookingDays   = (int) ($maxBookingDays ?? 1);
$statusVerifikasi = (string) ($statusVerifikasi ?? 'TERVERIFIKASI_LOKET');
$noRm             = (string) ($noRm ?? '');
$isPraReg         = $isPasienRole && $statusVerifikasi === 'BELUM_VERIFIKASI_LOKET';
?>
<div id="portalConfig" hidden
     data-is-pasien="<?= $isPasienRole ? '1' : '0' ?>"
     data-today="<?= esc($todayDate, 'attr') ?>"
     data-tomorrow="<?= esc($tomorrowDate, 'attr') ?>"
     data-max-days="<?= esc((string) $maxBookingDays, 'attr') ?>"
     data-search-url="<?= esc(base_url('api/pasien/search'), 'attr') ?>"
     data-slots-url="<?= esc(base_url('api/portal/slots'), 'attr') ?>"
     data-booking-url="<?= esc(base_url('api/portal/booking'), 'attr') ?>"></div>
<div class="patient-layout-shell">
    <div class="card patient-card-pad" style="margin-bottom:18px;">
        <div class="patient-header-row" style="margin-bottom:0;">
            <div>
                <h3 style="margin:0;">Portal E-Pasien - <?= esc($rsNama) ?></h3>
                <span style="font-size:13px;color:#475569;">Pendaftaran poli online dibuka untuk <strong>Hari Ini (H-0)</strong> dan <strong>Besok (H-1)</strong>.</span>
            </div>
            <div class="patient-action-group">
                <a href="<?= esc(base_url('e-pasien/status'), 'attr') ?>" class="btn btn-outline patient-btn-mobile-full">Cek Status &amp; Pembatalan →</a>
            </div>
        </div>
    </div>

    <?php if ($isPraReg): ?>
        <div class="alert" style="margin-bottom:16px;background:#fffbeb;border:1px solid #fcd34d;color:#92400e;">
            <strong>Akun pra-registrasi:</strong> Anda sudah dapat booking jadwal poli online di bawah ini. Pada kunjungan pertama, silakan verifikasi KTP asli di Loket Admisi untuk check-in.
        </div>
    <?php endif; ?>

    <div class="patient-layout-grid">
        <div class="patient-priority-2">
            <div id="slotWindowAlert" class="alert alert-danger" style="display:none;"></div>
            <div id="autoShiftNotice" class="alert" style="display:none;margin-bottom:12px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;"></div>
            <div id="bookingFormAlert" class="alert" style="display:none;margin-bottom:12px;"></div>

            <!-- Pilihan Cepat Tanggal H-0 & H-1 -->
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:14px;">
                <button type="button" id="pillH0" class="btn btn-primary btn-sm" data-date="<?= esc($todayDate, 'attr') ?>">
                    Hari Ini (H-0) · <?= esc(date('d/m/Y', strtotime($todayDate))) ?>
                </button>
                <button type="button" id="pillH1" class="btn btn-outline btn-sm" data-date="<?= esc($tomorrowDate, 'attr') ?>">
                    Besok (H-1) · <?= esc(date('d/m/Y', strtotime($tomorrowDate))) ?>
                </button>
            </div>

            <!-- Kartu Digital Reservasi (QR Code kode_booking + Estimasi Jam) -->
            <div class="card patient-card-pad" id="digitalCard" style="display:none;max-width:480px;margin-bottom:18px;">
                <div style="border:2px solid #0f766e;border-radius:12px;padding:20px;text-align:center;">
                    <div style="font-size:12px;font-weight:700;color:#0f766e;text-transform:uppercase;">Kartu Digital Reservasi E-Pasien</div>
                    <h3 id="cardKodeBooking" style="margin:6px 0;font-size:24px;">-</h3>
                    <div id="cardQrBox" style="display:flex;justify-content:center;margin:12px 0;"></div>
                    <div id="cardDetails" style="font-size:13px;color:#334155;text-align:left;background:#f8fafc;padding:12px;border-radius:8px;"></div>
                    <div class="patient-action-group" style="margin-top:12px;justify-content:center;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="window.print()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak Kartu</button>
                        <a href="<?= base_url('e-pasien/status') ?>" class="btn btn-primary btn-sm">Cek / Batalkan Reservasi</a>
                    </div>
                </div>
            </div>

            <div id="slotsGrid" class="stats-grid patient-card-grid"></div>

            <?php if ($isPasienRole): ?>
                <div class="card patient-card-pad" style="margin-top:16px;">
                    <h4 style="margin:0 0 8px;">Surat Rencana Kontrol (SKDP) Aktif Anda</h4>
                    <div id="skdpPatientBox" style="font-size:13px;color:#475569;">Memuat jadwal kontrol...</div>
                </div>
            <?php endif; ?>
        </div>

        <div class="card patient-card-pad patient-priority-1 patient-sticky-panel">
            <div class="form-grid patient-form-grid">
                <?php if (! $isPasienRole): ?>
                    <div class="form-field full patient-form-full">
                        <label for="portalPasienSearch">Pasien (Preview Mode <?= esc($currentUser['kode_role'] ?? '') ?> - Cari No. RM / Nama)</label>
                        <input type="text" id="portalPasienSearch" class="input" placeholder="Ketik minimal 2 huruf, misal: Siti">
                        <select id="portalPasienId" class="select" style="margin-top:6px;">
                            <option value="">Pilih Pasien</option>
                        </select>
                    </div>
                <?php else: ?>
                    <div class="form-field full patient-form-full">
                        <div class="alert alert-success" style="margin:0;">
                            Terhubung sebagai pasien: <strong><?= esc($currentUser['nama_lengkap'] ?? '') ?></strong>
                            (No. RM: <strong><?= esc($noRm !== '' ? $noRm : ('#' . (string) ($currentUser['pasien_id'] ?? '-'))) ?></strong>)
                            <?php if ($isPraReg): ?>
                                <div style="margin-top:4px;font-size:12px;color:#92400e;">Status: <strong>Belum Verifikasi Loket</strong> (tetap bisa booking online)</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-field patient-form-full">
                    <label for="portalPenjamin">1. Penjamin / Cara Bayar *</label>
                    <select id="portalPenjamin" class="select">
                        <?php foreach ($penjamins as $pen): ?>
                            <?php $effPenMax = min((int) ($pen['batas_hari_daftar'] ?? 1), $maxBookingDays); ?>
                            <option value="<?= esc((string) $pen['id'], 'attr') ?>"
                                    data-batas="<?= esc((string) $effPenMax, 'attr') ?>"
                                    data-jenis="<?= esc($pen['tipe_penjamin'] ?? $pen['jenis_penjamin'] ?? 'UMUM', 'attr') ?>">
                                <?= esc($pen['nama_penjamin']) ?> (Online H-0 / H-<?= esc((string) $effPenMax) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-field patient-form-full">
                    <label for="portalTanggal">2. Tanggal Periksa *</label>
                    <input type="date" id="portalTanggal" class="input" value="<?= esc($todayDate, 'attr') ?>" min="<?= esc($todayDate, 'attr') ?>" max="<?= esc($tomorrowDate, 'attr') ?>">
                    <span id="batasHint" style="font-size:12px;color:#0f766e;">Pendaftaran poli online dibuka untuk Hari Ini (H-0) dan Besok (H-1).</span>
                </div>

                <div class="form-field patient-form-full">
                    <label for="portalZona">3. Zona Layanan</label>
                    <select id="portalZona" class="select">
                        <option value="">Semua Zona</option>
                        <option value="1">Zona 1 (Mata, THT, Saraf, Gigi, Kebidanan, Onkologi)</option>
                        <option value="2">Zona 2 (Penyakit Dalam, Paru, Jantung)</option>
                    </select>
                </div>

                <div class="form-field patient-form-full">
                    <label for="portalPoli">4. Poliklinik Tujuan</label>
                    <select id="portalPoli" class="select">
                        <option value="">Semua Poliklinik</option>
                        <?php foreach ($polis as $p): ?>
                            <option value="<?= esc((string) $p['id']) ?>"><?= esc($p['nama_poli']) ?> (Zona <?= esc((string) $p['zona_layanan']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="patient-action-group" style="margin-top:6px;">
                <button type="button" id="btnLoadSlots" class="btn btn-primary patient-btn-mobile-full" style="width:100%;">
                    <svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    Tampilkan Jadwal &amp; Sisa Kuota Real-Time
                </button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/qrcode.js') ?>"></script>
<script>
const esc = SimrsAdmin.escapeHtml;
const portalCfg = document.getElementById('portalConfig').dataset;
const isPasienRole = portalCfg.isPasien === '1';
const maxConfigDays = parseInt(portalCfg.maxDays || '1', 10);
const slotStore = new Map();
let initialAutoShiftDone = false;

function syncQuickDatePills() {
    const tgl = document.getElementById('portalTanggal').value;
    const p0 = document.getElementById('pillH0');
    const p1 = document.getElementById('pillH1');
    if (p0) {
        const active0 = tgl === portalCfg.today;
        p0.className = `btn btn-sm ${active0 ? 'btn-primary' : 'btn-outline'}`;
    }
    if (p1) {
        const active1 = tgl === portalCfg.tomorrow;
        p1.className = `btn btn-sm ${active1 ? 'btn-primary' : 'btn-outline'}`;
    }
}

function syncDateLimit() {
    const sel = document.getElementById('portalPenjamin');
    const opt = sel.options[sel.selectedIndex];
    const penDays = parseInt(opt?.dataset?.batas || '1', 10);
    const maxDays = Math.max(0, Math.min(penDays, maxConfigDays));
    const [yy, mm, dd] = String(portalCfg.today || '').split('-').map(Number);
    const maxDate = new Date(Date.UTC(yy, mm - 1, dd + maxDays));
    const maxStr = maxDate.toISOString().slice(0, 10);
    const input = document.getElementById('portalTanggal');
    input.min = portalCfg.today;
    input.max = maxStr;
    if (input.value > maxStr) input.value = maxStr;
    if (input.value < portalCfg.today) input.value = portalCfg.today;
    document.getElementById('batasHint').textContent = `Pendaftaran poli online dibuka untuk Hari Ini (H-0) dan Besok (H-1, maks ${maxStr}).`;
    syncQuickDatePills();
}

const pillH0 = document.getElementById('pillH0');
const pillH1 = document.getElementById('pillH1');
if (pillH0) {
    pillH0.addEventListener('click', () => {
        initialAutoShiftDone = true;
        document.getElementById('autoShiftNotice').style.display = 'none';
        document.getElementById('portalTanggal').value = portalCfg.today;
        syncQuickDatePills();
        loadSlots();
    });
}
if (pillH1) {
    pillH1.addEventListener('click', () => {
        initialAutoShiftDone = true;
        document.getElementById('autoShiftNotice').style.display = 'none';
        document.getElementById('portalTanggal').value = portalCfg.tomorrow;
        syncQuickDatePills();
        loadSlots();
    });
}

document.getElementById('portalPenjamin').addEventListener('change', () => {
    syncDateLimit();
    loadSlots();
});
document.getElementById('portalTanggal').addEventListener('change', () => {
    initialAutoShiftDone = true;
    document.getElementById('autoShiftNotice').style.display = 'none';
    syncQuickDatePills();
    loadSlots();
});
document.getElementById('portalZona').addEventListener('change', loadSlots);
document.getElementById('portalPoli').addEventListener('change', loadSlots);
document.getElementById('btnLoadSlots').addEventListener('click', loadSlots);

if (!isPasienRole) {
    document.getElementById('portalPasienSearch').addEventListener('input', SimrsAjax.debounce(async (e) => {
        const q = e.target.value.trim();
        if (q.length < 2) return;
        const res = await SimrsAjax.request(
            `${portalCfg.searchUrl}?q=${encodeURIComponent(q)}&limit=10`,
            { method: 'GET', cancelKey: 'portal_pasien_search' }
        );
        if (res.aborted || !res.ok) return;
        const rows = res.json?.data || [];
        const sel = document.getElementById('portalPasienId');
        sel.innerHTML = '<option value="">Pilih Pasien</option>' + rows.map((p) =>
            `<option value="${Number(p.id)}">${SimrsAjax.esc(p.no_rm)} - ${SimrsAjax.esc(p.nama_lengkap)}</option>`
        ).join('');
    }, 250));
}

function showBookingAlert(message, type = 'success') {
    const el = document.getElementById('bookingFormAlert');
    if (!el) return;
    el.className = `alert ${type === 'error' ? 'alert-danger' : 'alert-success'}`;
    el.textContent = message;
    el.style.display = 'block';
}

let bookingInFlight = false;

async function loadSlots() {
    const tgl = document.getElementById('portalTanggal').value;
    const penjaminId = document.getElementById('portalPenjamin').value;
    const zona = document.getElementById('portalZona').value;
    const poliId = document.getElementById('portalPoli').value;

    const alertBox = document.getElementById('slotWindowAlert');
    const grid = document.getElementById('slotsGrid');
    alertBox.style.display = 'none';
    grid.innerHTML = '<div class="card">Memuat sisa kuota...</div>';

    const qs = new URLSearchParams({ tgl_periksa: tgl, penjamin_id: penjaminId });
    if (zona) qs.set('zona', zona);
    if (poliId) qs.set('poli_id', poliId);

    const req = await SimrsAjax.request(
        `${portalCfg.slotsUrl}?${qs.toString()}`,
        { method: 'GET', cancelKey: 'portal_slots' }
    );

    if (req.aborted) return;
    if (!req.ok) {
        grid.innerHTML = '';
        SimrsAdmin.toast(req.json?.message || 'Gagal memuat slot kuota.', 'error');
        return;
    }

    const res = req.json || {};
    if (!res.window_valid) {
        alertBox.textContent = res.window_message;
        alertBox.style.display = 'block';
        grid.innerHTML = '';
        return;
    }

    const slots = res.slots || [];
    slotStore.clear();

    // Auto-pindah ke Besok (H-1) saat pertama buka jika seluruh sesi Hari Ini (H-0) sudah tutup/berakhir
    const hasBookable = slots.some((s) => Boolean(s.bisa_daftar));
    if (!initialAutoShiftDone && tgl === portalCfg.today && !hasBookable && maxConfigDays >= 1) {
        initialAutoShiftDone = true;
        document.getElementById('portalTanggal').value = portalCfg.tomorrow;
        syncQuickDatePills();
        const notice = document.getElementById('autoShiftNotice');
        if (notice) {
            notice.textContent = 'Seluruh sesi Hari Ini (H-0) sudah berakhir atau penuh. Menampilkan otomatis jadwal Besok (H-1).';
            notice.style.display = 'block';
        }
        loadSlots();
        return;
    }
    initialAutoShiftDone = true;

    if (slots.length === 0) {
        grid.innerHTML = '<div class="card" style="grid-column:1/-1;color:#64748b;">Belum ada jadwal dokter atau kuota harian pada tanggal dan filter yang dipilih.</div>';
        return;
    }

    grid.innerHTML = slots.map((s) => {
        const jadwalId = Number(s.jadwal_dokter_id);
        slotStore.set(jadwalId, s);
        const badgeLabel = s.bisa_daftar
            ? `Sisa ${esc(s.sisa_kuota)}/${esc(s.kuota_maks)}`
            : (s.is_sesi_berakhir ? 'Sesi Berakhir' : esc(s.status_slot || 'TUTUP'));
        return `
        <div class="stat-card" style="display:flex;flex-direction:column;justify-content:space-between;gap:10px;">
            <div>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;">
                    <span class="badge badge-info" style="white-space:nowrap;">${esc(s.zona_layanan)} | ${esc(s.sesi)}</span>
                    <span class="badge ${s.bisa_daftar ? 'badge-success' : 'badge-danger'}" style="white-space:nowrap;" title="${esc(s.alasan_tutup || '')}">${badgeLabel}</span>
                </div>
                <h4 style="margin:8px 0 2px;">${esc(s.nama_poli)}</h4>
                <div style="font-size:13px;font-weight:600;color:#0f172a;">${esc(s.nama_dokter)}</div>
                <div style="font-size:12px;color:#475569;margin-top:4px;">
                    Jam Praktik: ${esc(s.jam_mulai)} – ${esc(s.jam_selesai)} | Estimasi dilayani: <strong>${esc(s.estimasi_jam)} WIB</strong>
                </div>
                ${!s.bisa_daftar && s.alasan_tutup ? `<div style="font-size:11.5px;color:#b91c1c;margin-top:4px;">${esc(s.alasan_tutup)}</div>` : ''}
            </div>
            <button type="button" class="btn btn-primary" ${s.bisa_daftar ? '' : 'disabled'}
                onclick="bookSlot(this, ${jadwalId})">
                ${s.bisa_daftar ? 'Daftar Sekarang' : 'Tidak Tersedia'}
            </button>
        </div>
    `;
    }).join('');
}

window.bookSlot = async (btnEl, jadwalId) => {
    if (bookingInFlight) return;
    const slot = slotStore.get(Number(jadwalId)) || {};
    const namaPoli = slot.nama_poli || '-';
    const namaDokter = slot.nama_dokter || '-';
    const estimasiJam = slot.estimasi_jam || '-';

    const tgl = document.getElementById('portalTanggal').value;
    const penjaminId = document.getElementById('portalPenjamin').value;
    const body = {
        jadwal_dokter_id: jadwalId,
        penjamin_id: penjaminId,
        tgl_periksa: tgl,
    };
    if (!isPasienRole) {
        const pid = document.getElementById('portalPasienId').value;
        if (!pid) {
            showBookingAlert('Pilih pasien terlebih dahulu pada panel preview di atas.', 'error');
            SimrsAdmin.toast('Pilih pasien terlebih dahulu pada panel preview di atas.', 'error');
            return;
        }
        body.pasien_id = pid;
    }

    bookingInFlight = true;
    const originalLabel = btnEl ? btnEl.textContent : '';
    if (btnEl) {
        btnEl.disabled = true;
        btnEl.textContent = 'Memproses...';
    }

    try {
        const req = await SimrsAjax.request(portalCfg.bookingUrl, {
            method: 'POST',
            data: body,
        });
        if (req.aborted) return;

        if (!req.ok) {
            const msg = req.json?.message || 'Pendaftaran gagal.';
            showBookingAlert(msg, 'error');
            SimrsAdmin.toast(msg, 'error');
            return;
        }

        const res = req.json || {};
        const d = res.data || {};
        const kode = d.kode_booking || 'BK-PREVIEW';
        showBookingAlert(`Berhasil! Kode Booking: ${kode}`, 'success');
        document.getElementById('digitalCard').style.display = 'block';
        document.getElementById('cardKodeBooking').textContent = kode;
        document.getElementById('cardQrBox').innerHTML = SimrsQr.toSvg(kode, 170);
        document.getElementById('cardDetails').innerHTML = `
            <div><strong>No. Rawat:</strong> ${esc(d.no_rawat || '-')}</div>
            <div><strong>No. Antrean Poli:</strong> ${esc(d.nomor_antrean || '-')}</div>
            <div><strong>Poliklinik:</strong> ${esc(namaPoli)}</div>
            <div><strong>Dokter:</strong> ${esc(namaDokter)}</div>
            <div><strong>Tanggal Periksa:</strong> ${esc(tgl)}</div>
            <div><strong>Estimasi Dilayani:</strong> ${esc(d.estimasi_jam || estimasiJam)} WIB</div>
        `;
        SimrsAdmin.toast(res.message || `Berhasil! Kode Booking: ${kode}`);
        loadSlots();
    } finally {
        bookingInFlight = false;
        if (btnEl && btnEl.isConnected) {
            btnEl.disabled = false;
            btnEl.textContent = originalLabel;
        }
    }
};

syncDateLimit();
loadSlots();
<?php if ($isPasienRole): ?>
(async () => {
    const skdpApiUrl = <?= json_encode(base_url('api/e-pasien/skdp')) ?>;
    const skdpPrintBase = <?= json_encode(base_url('cetak/skdp')) ?>;
    try {
        const req = await SimrsAjax.request(skdpApiUrl);
        const rows = req.json?.data || [];
        document.getElementById('skdpPatientBox').innerHTML = rows.length
            ? rows.map(s => `<div style="padding:8px;border:1px solid #cbd5e1;border-radius:6px;margin-bottom:6px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                <div><strong>${esc(s.no_skdp_lokal)}</strong> — ${esc(s.nama_poli)} (${esc(s.nama_dokter)})<div style="font-size:12px;">Tgl Kontrol: <strong>${esc(s.tgl_rencana_kontrol)}</strong> | ${esc(s.alasan_kontrol)}</div></div>
                <a href="${esc(skdpPrintBase)}/${Number(s.skdp_id)}" target="_blank" class="btn btn-outline btn-sm">Cetak SKDP</a>
            </div>`).join('')
            : 'Belum ada Surat Rencana Kontrol (SKDP diterbitkan dokter setelah pemeriksaan selesai). Anda tetap bisa mendaftar poli reguler di atas.';
    } catch (_) {
        document.getElementById('skdpPatientBox').textContent = 'Gagal memuat SKDP.';
    }
})();
<?php endif; ?>
</script>
<?= $this->endSection() ?>
