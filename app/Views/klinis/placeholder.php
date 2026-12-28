<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span><?= esc($moduleCode ?? 'Modul Klinis Titik 2') ?></span>
    </div>
    <div class="card-panel-body">
        <h3 style="margin-top:0;">Halo, <?= esc($currentUser['nama_lengkap'] ?? '') ?></h3>
        <p style="color:#475569;line-height:1.6;">
            <?= esc($description ?? 'Ruang kerja klinis siap diaktifkan pada siklus berikutnya.') ?>
        </p>
        <div class="alert alert-success" style="margin-top:12px;">
            Navigasi eksklusif role <strong><?= esc($currentUser['kode_role'] ?? '') ?></strong> dan Per-Tab Session Lock aktif.
        </div>
    </div>
</div>
<?= $this->endSection() ?>
