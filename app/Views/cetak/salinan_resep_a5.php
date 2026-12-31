<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= esc(\Config\SimrsBrand::pageTitle('Salinan Resep A5')) ?></title>
    <style>
        @page { size: A5 portrait; margin: 10mm; }
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; max-width: 148mm; margin: 0 auto; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #334155; padding: 6px; text-align: left; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<button class="no-print" onclick="window.print()" style="margin-bottom:10px;display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#0f172a;cursor:pointer;font-size:12px;font-weight:600;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak Salinan Resep A5</button>
<?php if (! $dispensing): ?>
    <p>Data resep tidak ditemukan.</p>
<?php else: ?>
    <h3 style="margin:0;"><?= esc($rsNama) ?></h3>
    <div>SALINAN RESEP (APOTEK / BELI LUAR)</div>
    <hr>
    <div>No. Resep: <strong><?= esc($dispensing['no_resep']) ?></strong> (v<?= esc((string) $dispensing['versi_ke']) ?>) | Dokter: <?= esc($dispensing['nama_dokter']) ?></div>
    <div>Pasien: <strong><?= esc($dispensing['nama_lengkap']) ?></strong> (No. RM: <?= esc($dispensing['no_rm']) ?>)</div>
    <table>
        <thead><tr><th>Nama Obat</th><th>Signa</th><th>Diminta</th><th>Diserahkan RS</th><th>Sisa (Beli Luar / det)</th></tr></thead>
        <tbody>
            <?php foreach ($items as $it): ?>
                <?php
                $serah = 0; $luar = 0;
                foreach ($details as $d) {
                    if ((int) $d['resep_item_id'] === (int) $it['item_id']) {
                        $serah += (int) $d['qty_diserahkan'] + (int) $d['qty_terkunci'];
                        $luar  += (int) $d['qty_beli_luar'];
                    }
                }
                ?>
                <tr>
                    <td><?= esc($it['nama_dagang']) ?></td>
                    <td><?= esc($it['signa_terstruktur']) ?></td>
                    <td><?= esc((string) $it['qty_diminta']) ?></td>
                    <td><?= esc((string) $serah) ?></td>
                    <td><strong><?= esc((string) $luar) ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</body>
</html>
