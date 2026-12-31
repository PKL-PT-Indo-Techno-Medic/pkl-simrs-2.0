<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= esc(\Config\SimrsBrand::pageTitle('Etiket Obat Thermal')) ?></title>
    <style>
        @page { size: 80mm auto; margin: 4mm; }
        body { font-family: monospace; font-size: 12px; width: 72mm; margin: 0 auto; }
        .box { border-bottom: 1px dashed #000; padding: 6px 0; margin-bottom: 6px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<button class="no-print" onclick="window.print()" style="margin:8px 0;display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#0f172a;cursor:pointer;font-size:12px;font-weight:600;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak Etiket Obat</button>
<?php if (! $dispensing): ?>
    <p>Data dispensing tidak ditemukan.</p>
<?php else: ?>
    <?php foreach ($items as $it): ?>
        <?php $batch = null; foreach ($details as $d) { if ((int) $d['resep_item_id'] === (int) $it['item_id'] && ! empty($d['no_batch'])) { $batch = $d; break; } } ?>
        <div class="box">
            <strong><?= esc($rsNama) ?> - INSTALASI FARMASI</strong><br>
            No: <?= esc($dispensing['no_resep']) ?> | <?= esc($dispensing['tgl_lahir'] ?? '') ?><br>
            Pasien: <strong><?= esc($dispensing['nama_lengkap']) ?></strong> (<?= esc($dispensing['no_rm']) ?>)<br>
            Obat: <strong><?= esc($it['nama_dagang']) ?></strong> (<?= esc($it['qty_diminta']) ?> <?= esc($it['satuan']) ?>)<br>
            Aturan: <strong><?= esc($it['signa_terstruktur']) ?></strong><br>
            Batch: <?= esc($batch['no_batch'] ?? '-') ?> | ED: <?= esc($batch['tgl_kadaluarsa'] ?? '-') ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
