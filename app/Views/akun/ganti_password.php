<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel" style="max-width:560px;">
    <div class="card-header-blue">
        <span><?= esc($forced ? 'Wajib Ganti Kata Sandi Sementara' : 'Ganti Kata Sandi Akun') ?></span>
    </div>
    <div class="card-panel-body">
        <?php if (! empty($forced)): ?>
            <div class="alert alert-danger" style="margin-bottom:14px;">
                <strong>Perhatian Keamanan:</strong> Kata sandi Anda baru saja di-reset oleh Administrator. Anda wajib membuat kata sandi baru sebelum membuka halaman lain.
            </div>
        <?php endif; ?>

        <div id="pwdAlert" class="alert" style="display:none;margin-bottom:12px;"></div>

        <form id="changePwdForm">
            <div class="form-field">
                <label for="curPwd">Kata Sandi Saat Ini *</label>
                <input type="password" id="curPwd" class="input" required autocomplete="current-password">
            </div>
            <div class="form-field">
                <label for="newPwd">Kata Sandi Baru *</label>
                <input type="password" id="newPwd" class="input" minlength="8" required autocomplete="new-password" placeholder="Min 8: huruf besar, kecil, angka &amp; simbol">
            </div>
            <div class="form-field">
                <label for="confPwd">Konfirmasi Kata Sandi Baru *</label>
                <input type="password" id="confPwd" class="input" minlength="8" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;margin-top:8px;">Simpan Kata Sandi Baru</button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.getElementById('changePwdForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const alertEl = document.getElementById('pwdAlert');
    alertEl.style.display = 'none';
    try {
        const res = await SimrsAdmin.apiRequest('<?= base_url('api/akun/ganti-password') ?>', {
            method: 'POST',
            body: {
                current_password: document.getElementById('curPwd').value,
                new_password: document.getElementById('newPwd').value,
                confirm_password: document.getElementById('confPwd').value,
            }
        });
        alertEl.className = 'alert alert-success';
        alertEl.textContent = res.message || 'Kata sandi diperbarui.';
        alertEl.style.display = 'block';
        setTimeout(() => {
            window.location.href = res.redirect_url || '<?= base_url('/') ?>';
        }, 700);
    } catch (err) {
        alertEl.className = 'alert alert-danger';
        alertEl.textContent = err.message || 'Gagal mengganti kata sandi.';
        alertEl.style.display = 'block';
    }
});
</script>
<?= $this->endSection() ?>
