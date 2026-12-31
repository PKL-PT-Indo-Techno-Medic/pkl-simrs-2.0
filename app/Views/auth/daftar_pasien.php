<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-name" content="<?= esc(csrf_token()) ?>">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <meta name="csrf-header" content="<?= esc(config('Security')->headerName) ?>">
    <title><?= esc(\Config\SimrsBrand::pageTitle($title ?? 'Aktivasi & Pendaftaran Mandiri Pasien')) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body class="login-page">
    <div class="login-split-card" style="max-width:920px;grid-template-columns:1fr;">
        <div class="login-form-pane" style="padding:28px 32px;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <img src="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>" alt="Logo" width="34" height="34" style="border-radius:8px;">
                    <div>
                        <strong style="color:#0f62fe;font-size:15px;display:block;"><?= esc(\Config\SimrsBrand::SHORT_NAME) ?> — Portal Mandiri Pasien</strong>
                        <small style="color:#64748b;"><?= esc(\Config\SimrsBrand::FULL_NAME) ?></small>
                    </div>
                </div>
                <a href="<?= base_url('login') ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Login</a>
            </div>

            <div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap;">
                <button type="button" id="tabBtnLama" class="btn btn-primary btn-sm" onclick="switchRegTab('lama')">Aktivasi Pasien Lama</button>
                <button type="button" id="tabBtnBaru" class="btn btn-outline btn-sm" onclick="switchRegTab('baru')">Pra-Registrasi Pasien Baru</button>
            </div>

            <div id="pubAlert" class="alert" style="display:none;margin-bottom:14px;"></div>

            <!-- TAB A: AKTIVASI PASIEN LAMA -->
            <form id="formAktivasi">
                <p style="font-size:13px;color:#475569;margin-top:0;">Sudah pernah berobat di RS? Cukup masukkan <strong>NIK (16 digit) &amp; Tanggal Lahir</strong> untuk mengaktifkan akun portal. No. RM &amp; Username bersifat opsional (setelah aktif, Anda bisa langsung login memakai NIK, No. RM, atau No. BPJS).</p>
                <div class="form-grid">
                    <div class="form-field"><label for="actNik">NIK (16 digit) *</label><input type="text" id="actNik" class="input" maxlength="16" placeholder="16 digit angka sesuai KTP" required></div>
                    <div class="form-field"><label for="actTgl">Tanggal Lahir *</label><input type="date" id="actTgl" class="input" required></div>
                    <div class="form-field"><label for="actNoRm">No. Rekam Medis (Opsional)</label><input type="text" id="actNoRm" class="input" placeholder="Kosongkan jika lupa No. RM"></div>
                    <div class="form-field"><label for="actUsername">Username (Opsional)</label><input type="text" id="actUsername" class="input" placeholder="Kosongkan untuk dibuat otomatis"></div>
                    <div class="form-field"><label for="actPass">Kata Sandi *</label><input type="password" id="actPass" class="input" minlength="8" required placeholder="Min 8: Besar, kecil, angka, simbol"></div>
                    <div class="form-field"><label for="actPassConf">Konfirmasi Kata Sandi *</label><input type="password" id="actPassConf" class="input" minlength="8" required></div>
                </div>
                <button type="submit" class="btn btn-primary" style="margin-top:12px;">Aktifkan Akun Portal</button>
            </form>

            <!-- TAB B: PRA-REGISTRASI PASIEN BARU -->
            <form id="formBaru" style="display:none;">
                <p style="font-size:13px;color:#475569;margin-top:0;">Belum pernah terdaftar? Isi biodata berikut untuk mendapatkan No. RM &amp; akun portal. Bawa KTP asli saat kunjungan pertama di loket admisi.</p>
                <div class="form-grid">
                    <div class="form-field"><label for="newNik">NIK (16 digit) *</label><input type="text" id="newNik" class="input" maxlength="16" required></div>
                    <div class="form-field"><label for="newNama">Nama Lengkap (sesuai KTP) *</label><input type="text" id="newNama" class="input" maxlength="150" required></div>
                    <div class="form-field"><label for="newTgl">Tanggal Lahir *</label><input type="date" id="newTgl" class="input" required></div>
                    <div class="form-field"><label for="newJk">Jenis Kelamin *</label><select id="newJk" class="select" required><option value="L">Laki-laki (L)</option><option value="P">Perempuan (P)</option></select></div>
                    <div class="form-field"><label for="newHp">No. HP Aktif *</label><input type="text" id="newHp" class="input" maxlength="16" placeholder="08xxxxxxxxxx" required></div>
                    <div class="form-field"><label for="newBpjs">No. Kartu BPJS (Opsional)</label><input type="text" id="newBpjs" class="input" maxlength="13" placeholder="13 digit angka"></div>
                    <div class="form-field full"><label for="newAlamat">Alamat Domisili *</label><input type="text" id="newAlamat" class="input" maxlength="255" required></div>
                    <div class="form-field"><label for="newUsername">Buat Username *</label><input type="text" id="newUsername" class="input" placeholder="huruf kecil / angka" required></div>
                    <div class="form-field"><label for="newPass">Kata Sandi *</label><input type="password" id="newPass" class="input" minlength="8" required placeholder="Min 8: Besar, kecil, angka, simbol"></div>
                    <div class="form-field"><label for="newPassConf">Konfirmasi Kata Sandi *</label><input type="password" id="newPassConf" class="input" minlength="8" required></div>
                </div>
                <button type="submit" class="btn btn-primary" style="margin-top:12px;">Daftar &amp; Buat Akun Pasien</button>
            </form>
        </div>
    </div>

    <script>
    function switchRegTab(tab) {
        const isLama = tab === 'lama';
        document.getElementById('formAktivasi').style.display = isLama ? 'block' : 'none';
        document.getElementById('formBaru').style.display = isLama ? 'none' : 'block';
        document.getElementById('tabBtnLama').className = isLama ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
        document.getElementById('tabBtnBaru').className = isLama ? 'btn btn-outline btn-sm' : 'btn btn-primary btn-sm';
        document.getElementById('pubAlert').style.display = 'none';
    }

    function showPubAlert(msg, type) {
        const el = document.getElementById('pubAlert');
        el.className = 'alert ' + (type === 'success' ? 'alert-success' : 'alert-danger');
        el.textContent = msg;
        el.style.display = 'block';
    }

    async function postPublicJson(url, payload) {
        const csrfName = document.querySelector('meta[name="csrf-name"]')?.content || '';
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const csrfHeader = document.querySelector('meta[name="csrf-header"]')?.content || 'X-CSRF-TOKEN';
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (csrfHeader && csrfToken) headers[csrfHeader] = csrfToken;
        if (csrfName && csrfToken) payload[csrfName] = csrfToken;

        const resp = await fetch(url, { method: 'POST', headers, body: JSON.stringify(payload), credentials: 'same-origin' });
        const nextTok = resp.headers.get('X-CSRF-TOKEN') || resp.headers.get(csrfHeader);
        if (nextTok) {
            const m = document.querySelector('meta[name="csrf-token"]');
            if (m) m.content = nextTok;
        }
        const json = await resp.json().catch(() => ({}));
        return { ok: resp.ok, status: resp.status, json };
    }

    document.getElementById('formAktivasi').addEventListener('submit', async (e) => {
        e.preventDefault();
        const r = await postPublicJson('<?= base_url('api/public/pasien/aktivasi') ?>', {
            no_rm: document.getElementById('actNoRm').value,
            nik: document.getElementById('actNik').value,
            tgl_lahir: document.getElementById('actTgl').value,
            username: document.getElementById('actUsername').value,
            password: document.getElementById('actPass').value,
            password_confirm: document.getElementById('actPassConf').value,
        });
        if (!r.ok) return showPubAlert(r.json?.message || 'Aktivasi gagal.', 'error');
        showPubAlert(r.json?.message || 'Aktivasi berhasil!', 'success');
        e.target.reset();
    });

    document.getElementById('formBaru').addEventListener('submit', async (e) => {
        e.preventDefault();
        const r = await postPublicJson('<?= base_url('api/public/pasien/pra-registrasi') ?>', {
            nik: document.getElementById('newNik').value,
            nama_lengkap: document.getElementById('newNama').value,
            tgl_lahir: document.getElementById('newTgl').value,
            jenis_kelamin: document.getElementById('newJk').value,
            no_hp: document.getElementById('newHp').value,
            no_bpjs: document.getElementById('newBpjs').value,
            alamat: document.getElementById('newAlamat').value,
            username: document.getElementById('newUsername').value,
            password: document.getElementById('newPass').value,
            password_confirm: document.getElementById('newPassConf').value,
        });
        if (!r.ok) return showPubAlert(r.json?.message || 'Pra-registrasi gagal.', 'error');
        showPubAlert(r.json?.message || 'Pra-registrasi berhasil!', 'success');
        e.target.reset();
    });
    </script>
</body>
</html>
