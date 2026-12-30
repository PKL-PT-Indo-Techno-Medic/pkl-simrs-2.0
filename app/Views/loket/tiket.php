<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card" style="margin-bottom:20px;" id="tiketConfig"
     data-tiket-url="<?= esc(base_url('api/loket/tiket'), 'attr') ?>">
    <h3 style="margin-top:0;margin-bottom:6px;color:var(--simrs-ink, #0E2425);">Ambil Tiket Antrean Loket Admisi</h3>
    <p style="margin-top:0;color:var(--simrs-muted-aa, #4F6868);font-size:14px;">
        Pilih zona layanan poliklinik dan kategori antrean Anda.
    </p>

    <div class="form-grid" style="margin-top:16px;gap:20px;">
        <div class="card" style="border:1.5px solid var(--simrs-border-strong, #CBE0DF);background:var(--simrs-surface-soft, #F2F8F7);box-shadow:none;border-radius:18px;">
            <h3 style="margin-top:0;margin-bottom:4px;color:var(--simrs-pine, #0B3536);font-size:17px;">Zona 1</h3>
            <p style="margin:0 0 14px;font-size:13px;color:var(--simrs-muted-aa, #4F6868);">Mata, THT, Saraf, Gigi, Kebidanan, Onkologi</p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <button type="button" class="btn btn-primary" style="min-height:60px;font-size:15px;" onclick="takeTicket(1, 'BARU')">
                    Pasien Baru (KTP)
                </button>
                <button type="button" class="btn simrs-btn-warning-soft" style="min-height:60px;font-size:15px;" onclick="takeTicket(1, 'ESKALASI')">
                    Eskalasi BPJS / SEP
                </button>
                <button type="button" class="btn btn-outline" style="min-height:56px;font-size:15px;" onclick="takeTicket(1, 'UMUM')">
                    Loket Umum
                </button>
                <button type="button" class="btn simrs-btn-danger-outline" style="min-height:56px;font-size:15px;" onclick="takeTicket(1, 'PRIORITAS')">
                    Prioritas Lansia/Difabel
                </button>
            </div>
        </div>

        <div class="card" style="border:1.5px solid var(--kpi-mint-accent, #248578);background:var(--simrs-teal-soft, #E0F2F0);box-shadow:none;border-radius:18px;">
            <h3 style="margin-top:0;margin-bottom:4px;color:var(--simrs-pine, #0B3536);font-size:17px;">Zona 2</h3>
            <p style="margin:0 0 14px;font-size:13px;color:var(--simrs-muted-aa, #4F6868);">Penyakit Dalam, Paru, Jantung</p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <button type="button" class="btn btn-primary" style="min-height:60px;font-size:15px;" onclick="takeTicket(2, 'BARU')">
                    Pasien Baru (KTP)
                </button>
                <button type="button" class="btn simrs-btn-warning-soft" style="min-height:60px;font-size:15px;" onclick="takeTicket(2, 'ESKALASI')">
                    Eskalasi BPJS / SEP
                </button>
                <button type="button" class="btn btn-outline" style="min-height:56px;font-size:15px;" onclick="takeTicket(2, 'UMUM')">
                    Loket Umum
                </button>
                <button type="button" class="btn simrs-btn-danger-outline" style="min-height:56px;font-size:15px;" onclick="takeTicket(2, 'PRIORITAS')">
                    Prioritas Lansia/Difabel
                </button>
            </div>
        </div>
    </div>
</div>

<div class="card" id="ticketResultCard" style="display:none;max-width:440px;">
    <div style="text-align:center;border:1.5px dashed var(--simrs-border-strong, #CBE0DF);padding:22px;border-radius:16px;background:var(--simrs-surface-soft, #F2F8F7);">
        <div style="font-size:12px;text-transform:uppercase;letter-spacing:0.06em;color:var(--simrs-muted-aa, #4F6868);font-weight:700;">Tiket Antrean Loket Admisi</div>
        <div id="resKode" class="simrs-num" style="font-size:44px;font-weight:700;color:var(--simrs-pine, #0B3536);margin:8px 0;letter-spacing:-0.02em;">-</div>
        <div id="resMeta" class="simrs-num" style="font-size:14px;font-weight:600;color:var(--simrs-body, #3D5455);">-</div>
        <div id="resTask" class="simrs-num" style="font-size:12px;color:var(--simrs-muted-aa, #4F6868);margin-top:8px;">-</div>
        <button type="button" class="btn btn-primary" style="margin-top:16px;min-height:48px;padding:0 24px;" onclick="window.print()">Cetak Tiket</button>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const tiketUrl = document.getElementById('tiketConfig').dataset.tiketUrl;
async function takeTicket(zona, jenis) {
    try {
        const res = await SimrsAdmin.apiRequest(tiketUrl, {
            method: 'POST',
            body: { zona_layanan: zona, jenis_antrean: jenis }
        });
        const t = res.data;
        const hook = res.task_hook || {};
        const zonaText = String(t.zona_layanan || '').replace(/^ZONA_/i, '');
        const nomorTiket = t.nomor_antrean_loket || t.kode_tiket || '-';
        const taskMs = hook.waktu_ms ?? t.task_id_1_ms ?? '-';
        document.getElementById('ticketResultCard').style.display = 'block';
        document.getElementById('resKode').textContent = nomorTiket;
        document.getElementById('resMeta').textContent = `Zona ${zonaText} · Kategori ${t.jenis_antrean} · ${t.waktu_ambil}`;
        document.getElementById('resTask').textContent = `Tercatat Task ID ${hook.task_id || 1} (${taskMs} ms)`;
        SimrsAdmin.toast(res.message);
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
}
</script>
<?= $this->endSection() ?>
