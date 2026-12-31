<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= esc(\Config\SimrsBrand::pageTitle($title ?? 'Surat Rencana Kontrol (SKDP)')) ?></title>
    <style>
        @page { size: A5 landscape; margin: 10mm; }
        body { font-family: Arial, sans-serif; font-size: 12px; color: #0f172a; max-width: 195mm; margin: 0 auto; }
        .sheet { border: 1px solid #0f172a; padding: 14px 18px; }
        .kop { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
        .kop h2 { margin: 0; font-size: 15px; }
        .row { display: flex; gap: 8px; margin-bottom: 5px; }
        .lbl { width: 170px; color: #475569; flex-shrink: 0; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<div class="no-print" style="margin:10px 0;">
    <button onclick="window.print()" style="padding:6px 12px;cursor:pointer;font-weight:600;">Cetak SKDP A5</button>
</div>
<?php if (! $skdp): ?>
    <div class="sheet"><p>Data SKDP tidak ditemukan atau akses ditolak.</p></div>
<?php else: ?>
    <div class="sheet">
        <div class="kop">
            <h2>SURAT RENCANA KONTROL (SKDP)</h2>
            <div><?= esc($rsNama) ?> — <?= esc(\Config\SimrsBrand::FULL_NAME) ?></div>
        </div>
        <div class="row"><span class="lbl">No. SKDP Lokal</span><strong>: <?= esc($skdp['no_skdp_lokal']) ?></strong></div>
        <div class="row"><span class="lbl">No. Surat Kontrol BPJS</span><strong>: <?= esc($skdp['no_surat_kontrol_bpjs'] ?? 'Menunggu sinkron VClaim') ?></strong></div>
        <div class="row"><span class="lbl">No. RM / Nama Pasien</span><span>: <?= esc($skdp['no_rm']) ?> — <strong><?= esc($skdp['nama_lengkap']) ?></strong></span></div>
        <div class="row"><span class="lbl">Penjamin</span><span>: <?= esc($skdp['nama_penjamin']) ?></span></div>
        <div class="row"><span class="lbl">Poliklinik Tujuan</span><span>: <?= esc($skdp['nama_poli']) ?></span></div>
        <div class="row"><span class="lbl">Dokter Tujuan</span><span>: <?= esc($skdp['nama_dokter']) ?></span></div>
        <div class="row"><span class="lbl">Tanggal Rencana Kontrol</span><strong>: <?= esc($skdp['tgl_rencana_kontrol']) ?></strong></div>
        <div class="row"><span class="lbl">Alasan Kontrol</span><span>: <?= esc($skdp['alasan_kontrol']) ?></span></div>
        <div class="row"><span class="lbl">Rencana Tindak Lanjut</span><span>: <?= esc($skdp['rencana_tindak_lanjut'] ?? '-') ?></span></div>
        <div class="row"><span class="lbl">Status</span><span>: <?= esc($skdp['status_skdp']) ?></span></div>
    </div>
<?php endif; ?>
</body>
</html>
