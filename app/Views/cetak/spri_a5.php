<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= esc(\Config\SimrsBrand::pageTitle($title ?? 'Surat Pengantar Rawat Inap (SPRI)')) ?></title>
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
    <button onclick="window.print()" style="padding:6px 12px;cursor:pointer;font-weight:600;">Cetak SPRI A5</button>
</div>
<?php if (! $spri): ?>
    <div class="sheet"><p>Data SPRI tidak ditemukan.</p></div>
<?php else: ?>
    <div class="sheet">
        <div class="kop">
            <h2>SURAT PENGANTAR RAWAT INAP (SPRI)</h2>
            <div><?= esc($rsNama) ?> — <?= esc(\Config\SimrsBrand::FULL_NAME) ?></div>
        </div>
        <div class="row"><span class="lbl">No. SPRI Lokal</span><strong>: <?= esc($spri['no_spri_lokal']) ?></strong></div>
        <div class="row"><span class="lbl">No. SPRI BPJS</span><strong>: <?= esc($spri['no_spri_bpjs'] ?? 'Menunggu sinkron VClaim') ?></strong></div>
        <div class="row"><span class="lbl">No. RM / Nama Pasien</span><span>: <?= esc($spri['no_rm']) ?> — <strong><?= esc($spri['nama_lengkap']) ?></strong></span></div>
        <div class="row"><span class="lbl">Poli Asal / DPJP</span><span>: <?= esc($spri['nama_poli']) ?> / <?= esc($spri['nama_dokter']) ?></span></div>
        <div class="row"><span class="lbl">Penjamin</span><span>: <?= esc($spri['nama_penjamin']) ?></span></div>
        <div class="row"><span class="lbl">Diagnosa Masuk (ICD-10)</span><span>: <?= esc($spri['kode_icd10_masuk']) ?></span></div>
        <div class="row"><span class="lbl">Indikasi Rawat Inap</span><span>: <?= esc($spri['indikasi_rawat']) ?></span></div>
        <div class="row"><span class="lbl">Ruang Target</span><strong>: <?= esc($spri['ruang_target']) ?></strong></div>
        <div class="row"><span class="lbl">Rencana Tanggal Masuk</span><span>: <?= esc($spri['rencana_tgl_masuk']) ?></span></div>
        <div class="row"><span class="lbl">Status TPPRI</span><span>: <?= esc($spri['status_tppri']) ?></span></div>
    </div>
<?php endif; ?>
</body>
</html>
