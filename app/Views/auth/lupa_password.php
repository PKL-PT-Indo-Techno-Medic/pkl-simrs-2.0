<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-name" content="<?= esc(csrf_token()) ?>">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <meta name="csrf-header" content="<?= esc(config('Security')->headerName) ?>">
    <title><?= esc(\Config\SimrsBrand::pageTitle($title ?? 'Lupa Kata Sandi Pasien (OTP Mandiri)')) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body class="login-page">
    <div class="login-split-card" style="max-width:640px;grid-template-columns:1fr;">
        <div class="login-form-pane" style="padding:28px 32px;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <img src="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>" alt="Logo" width="34" height="34" style="border-radius:8px;">
                    <div>
                        <strong style="color:#0f62fe;font-size:15px;display:block;"><?= esc(\Config\SimrsBrand::SHORT_NAME) ?> — Lupa Kata Sandi Pasien</strong>
                        <small style="color:#64748b;"><?= esc(\Config\SimrsBrand::FULL_NAME) ?></small>
                    </div>
                </div>
                <a href="<?= base_url('login') ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Login</a>
            </div>

            <div id="otpAlert" class="alert" style="display:none;margin-bottom:14px;"></div>
            <div id="devOtpBox" style="display:none;margin-bottom:14px;padding:12px 14px;border-radius:10px;border:1px solid #93c5fd;background:#eff6ff;color:#1e3a8a;font-size:13px;"></div>

            <!-- LANGKAH 1: REQUEST OTP -->
            <form id="formOtpRequest">
                <p style="font-size:13px;color:#475569;margin-top:0;">
                    Masukkan <strong>NIK (16 digit)</strong>, <strong>Tanggal Lahir</strong>, dan <strong>Nomor HP</strong> yang terdaftar untuk menerbitkan kode OTP 6 digit (berlaku 5 menit, maksimal 5 percobaan).
                </p>
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="otpNik">NIK (16 digit) *</label>
                        <input type="text" id="otpNik" class="input" maxlength="16" placeholder="16 digit angka sesuai KTP" required>
                    </div>
                    <div class="form-field">
                        <label for="otpTgl">Tanggal Lahir *</label>
                        <input type="date" id="otpTgl" class="input" required>
                    </div>
                    <div class="form-field">
                        <label for="otpHp">No. HP Terdaftar *</label>
                        <input type="text" id="otpHp" class="input" maxlength="16" placeholder="08xxxx atau +628xxxx" required>
                    </div>
                </div>
                <button type="submit" id="btnReqOtp" class="btn btn-primary" style="width:100%;margin-top:12px;">Kirim Kode OTP</button>
            </form>

            <!-- LANGKAH 2: VERIFIKASI OTP & SIMPAN SANDI BARU -->
            <form id="formOtpConfirm" style="display:none;">
                <p style="font-size:13px;color:#475569;margin-top:0;">
                    Masukkan kode OTP 6 digit dan buat kata sandi baru akun portal Anda.
                </p>
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="cfmOtpCode">Kode OTP (6 digit) *</label>
                        <input type="text" id="cfmOtpCode" class="input" maxlength="6" placeholder="6 digit angka" style="letter-spacing:4px;font-weight:700;font-size:16px;" required>
                    </div>
                    <div class="form-field">
                        <label for="cfmNewPass">Kata Sandi Baru *</label>
                        <input type="password" id="cfmNewPass" class="input" minlength="8" placeholder="Min 8: Besar, kecil, angka, simbol" required>
                    </div>
                    <div class="form-field">
                        <label for="cfmConfPass">Konfirmasi Kata Sandi Baru *</label>
                        <input type="password" id="cfmConfPass" class="input" minlength="8" required>
                    </div>
                </div>
                <div style="display:flex;gap:8px;margin-top:12px;">
                    <button type="button" class="btn btn-outline" onclick="backToStep1()">Ulangi Langkah 1</button>
                    <button type="submit" id="btnCfmOtp" class="btn btn-primary" style="flex:1;">Simpan Kata Sandi Baru</button>
                </div>
            </form>

            <div class="login-helper-links" style="margin-top:16px;">
                <div>Nomor HP sudah tidak aktif? Silakan minta bantuan <strong>Reset Sandi Sementara</strong> di Loket Admisi dengan membawa KTP asli.</div>
            </div>
        </div>
    </div>

    <script>
    let savedNik = '';

    function showOtpAlert(msg, type) {
        const el = document.getElementById('otpAlert');
        el.className = 'alert ' + (type === 'success' ? 'alert-success' : 'alert-danger');
        el.textContent = msg;
        el.style.display = 'block';
    }

    function backToStep1() {
        document.getElementById('formOtpConfirm').style.display = 'none';
        document.getElementById('formOtpRequest').style.display = 'block';
        document.getElementById('devOtpBox').style.display = 'none';
    }

    async function postOtpJson(url, payload) {
        const csrfName = document.querySelector('meta[name="csrf-name"]')?.content || '';
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const csrfHeader = document.querySelector('meta[name="csrf-header"]')?.content || 'X-CSRF-TOKEN';
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (csrfHeader && csrfToken) headers[csrfHeader] = csrfToken;
        if (csrfName && csrfToken) payload[csrfName] = csrfToken;

        const resp = await fetch(url, { method: 'POST', headers, body: JSON.stringify(payload), credentials: 'same-origin' });
        const nextTok = resp.headers.get('X-CSRF-TOKEN') || resp.headers.get('X-CSRF-HASH') || resp.headers.get(csrfHeader);
        if (nextTok) {
            const m = document.querySelector('meta[name="csrf-token"]');
            if (m) m.content = nextTok;
        }
        const json = await resp.json().catch(() => ({}));
        return { ok: resp.ok, status: resp.status, json };
    }

    document.getElementById('formOtpRequest').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btnReqOtp');
        btn.disabled = true;
        try {
            savedNik = document.getElementById('otpNik').value.trim();
            const r = await postOtpJson('<?= base_url('api/public/pasien/lupa-password/request') ?>', {
                nik: savedNik,
                tgl_lahir: document.getElementById('otpTgl').value,
                no_hp: document.getElementById('otpHp').value,
            });
            if (!r.ok) {
                showOtpAlert(r.json?.message || 'Gagal meminta kode OTP.', 'error');
                return;
            }
            showOtpAlert(r.json?.message || 'Kode OTP diterbitkan.', 'success');
            const preview = r.json?.data?.dev_otp_preview;
            const devBox = document.getElementById('devOtpBox');
            if (preview) {
                devBox.style.display = 'block';
                devBox.textContent = '';
                const label = document.createElement('strong');
                label.textContent = 'Simulasi OTP Lokal (mode non-production): ';
                const code = document.createElement('code');
                code.style.cssText = 'font-size:16px;font-weight:800;letter-spacing:3px;padding:2px 8px;background:#dbeafe;border-radius:6px;';
                code.textContent = preview;
                devBox.appendChild(label);
                devBox.appendChild(code);
            } else {
                devBox.style.display = 'none';
            }
            document.getElementById('formOtpRequest').style.display = 'none';
            document.getElementById('formOtpConfirm').style.display = 'block';
            document.getElementById('cfmOtpCode').focus();
        } finally {
            btn.disabled = false;
        }
    });

    document.getElementById('formOtpConfirm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btnCfmOtp');
        btn.disabled = true;
        try {
            const r = await postOtpJson('<?= base_url('api/public/pasien/lupa-password/confirm') ?>', {
                nik: savedNik,
                otp_code: document.getElementById('cfmOtpCode').value,
                new_password: document.getElementById('cfmNewPass').value,
                confirm_password: document.getElementById('cfmConfPass').value,
            });
            if (!r.ok) {
                showOtpAlert(r.json?.message || 'Gagal menyimpan kata sandi baru.', 'error');
                return;
            }
            showOtpAlert(r.json?.message || 'Kata sandi baru berhasil disimpan.', 'success');
            document.getElementById('devOtpBox').style.display = 'none';
            e.target.reset();
        } finally {
            btn.disabled = false;
        }
    });
    </script>
</body>
</html>
