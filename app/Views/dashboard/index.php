<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php $role = strtoupper((string) ($currentUser['kode_role'] ?? '')); ?>

<?php if (in_array($role, ['ADMIN', 'ADMISI'], true)): ?>
    <!-- Vibrant Blue & Green KPI Cards (Matching Reference Design) -->
    <div class="stats-grid">
        <div class="kpi-card kpi-blue">
            <div class="kpi-top">
                <span>Total Pasien</span>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
            </div>
            <div class="kpi-number-row">
                <span class="kpi-number"><?= esc((string) ($stats['pasien'] ?? 0)) ?></span>
                <span class="kpi-unit">Orang</span>
            </div>
            <a href="<?= base_url($role === 'ADMIN' ? 'laporan' : 'pasien') ?>" class="kpi-link"><?= $role === 'ADMIN' ? 'Lihat Laporan →' : 'Kelola Pasien →' ?></a>
        </div>

        <div class="kpi-card kpi-green">
            <div class="kpi-top">
                <span>Slot Kuota BUKA</span>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            </div>
            <div class="kpi-number-row">
                <span class="kpi-number"><?= esc((string) ($stats['kuota_buka'] ?? 0)) ?></span>
                <span class="kpi-unit">Slot</span>
            </div>
            <a href="<?= base_url($role === 'ADMIN' ? 'admin/kuota-harian' : 'e-pasien') ?>" class="kpi-link">Lihat Kuota →</a>
        </div>

        <div class="kpi-card kpi-cyan">
            <div class="kpi-top">
                <span>Antrean Loket Hari Ini</span>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/></svg>
            </div>
            <div class="kpi-number-row">
                <span class="kpi-number"><?= esc((string) ($stats['antrean_hari'] ?? 0)) ?></span>
                <span class="kpi-unit">Tiket</span>
            </div>
            <a href="<?= base_url($role === 'ADMIN' ? 'admin/monitoring' : 'admisi') ?>" class="kpi-link"><?= $role === 'ADMIN' ? 'Monitoring Log →' : 'Buka Meja Admisi →' ?></a>
        </div>

        <?php if ($role === 'ADMIN'): ?>
            <div class="kpi-card kpi-indigo">
                <div class="kpi-top">
                    <span>Poli &amp; Dokter Aktif</span>
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M2 12h20"/></svg>
                </div>
                <div class="kpi-number-row">
                    <span class="kpi-number"><?= esc((string) ($stats['poliklinik'] ?? 0)) ?></span>
                    <span class="kpi-unit">Poli | <?= esc((string) ($stats['dokter'] ?? 0)) ?> Dokter</span>
                </div>
                <a href="<?= base_url('admin/jadwal-dokter') ?>" class="kpi-link">Jadwal &amp; Master →</a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tabel Pasien Terbaru dengan Header Biru (Matching Mockup) -->
    <div class="card card-panel">
        <div class="card-header-blue">
            <span>Tabel Pasien Terbaru</span>
            <a href="<?= base_url($role === 'ADMIN' ? 'laporan' : 'pasien') ?>" style="color:#ffffff;font-size:12.5px;text-decoration:underline;"><?= $role === 'ADMIN' ? 'Lihat Riwayat & Laporan →' : 'Lihat Semua Pasien →' ?></a>
        </div>
        <div class="card-panel-body" style="padding:0;">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>No. RM</th>
                            <th>Nama</th>
                            <th>Jenkel</th>
                            <th>Kategori</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentPatients)): ?>
                            <tr><td colspan="6" style="text-align:center;color:#64748b;">Belum ada data pasien.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentPatients as $idx => $p): ?>
                                <?php
                                $st = (string) ($p['status_pasien'] ?? 'AKTIF');
                                $stCls = $st === 'AKTIF' ? 'badge-success' : ($st === 'MERGED' ? 'badge-warning' : 'badge-danger');
                                ?>
                                <tr>
                                    <td><?= $idx + 1 ?></td>
                                    <td><strong><?= esc($p['no_rm']) ?></strong></td>
                                    <td><?= esc($p['nama_lengkap']) ?></td>
                                    <td><?= esc($p['jenis_kelamin'] === 'L' ? 'Pria' : ($p['jenis_kelamin'] === 'P' ? 'Wanita' : 'Umum/Bayi')) ?></td>
                                    <td>
                                        <?php if (! empty($p['is_darurat_bayi'])): ?>
                                            <span class="badge badge-warning">Darurat/Bayi</span>
                                        <?php else: ?>
                                            <span class="badge badge-info">Reguler</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?= $stCls ?>"><?= esc($st) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card card-panel">
        <div class="card-header-blue">
            <span>Selamat Datang di <?= esc(\Config\SimrsBrand::FULL_NAME) ?></span>
        </div>
        <div class="card-panel-body">
            <h3 style="margin-top:0;">Halo, <?= esc($currentUser['nama_lengkap'] ?? '') ?></h3>
            <p style="color:#475569;">
                Anda masuk sebagai <strong><?= esc($currentUser['nama_role'] ?? $currentUser['kode_role'] ?? '') ?></strong>
                (<code><?= esc($currentUser['kode_role'] ?? '') ?></code>).
                Gunakan menu di sebelah kiri untuk memulai layanan Anda.
            </p>
        </div>
    </div>

    <?php if ($role === 'PASIEN'): ?>
        <div class="card card-panel" style="margin-top:16px;">
            <div class="card-header-blue">
                <span>Status Verifikasi Loket &amp; Profil Akun</span>
                <a href="<?= base_url('akun/ganti-password') ?>" class="btn btn-sm" style="background:#fff;color:#1e88e5;">Ganti Kata Sandi</a>
            </div>
            <div class="card-panel-body" id="dashProfilBox" style="font-size:13px;color:#475569;">
                Memuat status verifikasi...
            </div>
        </div>

        <div class="card card-panel" style="margin-top:16px;">
            <div class="card-header-blue">
                <span>Surat Rencana Kontrol (SKDP) Aktif</span>
                <a href="<?= esc(base_url('e-pasien'), 'attr') ?>" class="btn btn-sm" style="background:#fff;color:#1e88e5;">Daftar Poli Online →</a>
            </div>
            <div class="card-panel-body" id="dashSkdpBox" style="font-size:13px;color:#475569;">
                Memuat jadwal kontrol Anda...
            </div>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', async () => {
            const esc = SimrsAdmin.escapeHtml;
            const profilUrl = <?= json_encode(base_url('api/e-pasien/profil')) ?>;
            const skdpUrl = <?= json_encode(base_url('api/e-pasien/skdp')) ?>;
            const skdpPrintBase = <?= json_encode(base_url('cetak/skdp')) ?>;
            const portalBookUrl = <?= json_encode(base_url('e-pasien')) ?>;
            try {
                const pr = await SimrsAjax.request(profilUrl);
                const p = pr.json?.data || null;
                if (p) {
                    const verif = p.status_verifikasi || 'TERVERIFIKASI_LOKET';
                    const isOk = verif === 'TERVERIFIKASI_LOKET';
                    document.getElementById('dashProfilBox').innerHTML = `
                        <div>No. RM: <strong>${esc(p.no_rm)}</strong> | Nama: <strong>${esc(p.nama_lengkap)}</strong></div>
                        <div style="margin-top:6px;">
                            <span class="badge ${isOk ? 'badge-success' : 'badge-warning'}">${isOk ? 'Terverifikasi di Loket' : 'Menunggu Verifikasi KTP di Loket'}</span>
                            ${!isOk ? '<span style="margin-left:8px;font-size:12px;">Anda sudah bisa booking jadwal poli online (H-0 / H-1). Harap bawa KTP asli saat kunjungan pertama untuk verifikasi & tanda tangan General Consent.</span>' : ''}
                        </div>
                    `;
                }
            } catch (_) {
                document.getElementById('dashProfilBox').textContent = 'Status profil tidak tersedia.';
            }
            try {
                const req = await SimrsAjax.request(skdpUrl);
                const rows = req.json?.data || [];
                document.getElementById('dashSkdpBox').innerHTML = rows.length
                    ? rows.map(s => `<div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                        <div>
                            <strong>${esc(s.no_skdp_lokal)}</strong>${s.no_surat_kontrol_bpjs ? ` <span class="badge badge-success">${esc(s.no_surat_kontrol_bpjs)}</span>` : ''}
                            <div>${esc(s.nama_poli)} — ${esc(s.nama_dokter)} | Kontrol: <strong>${esc(s.tgl_rencana_kontrol)}</strong></div>
                            <div style="font-size:12px;color:#64748b;">${esc(s.alasan_kontrol)}</div>
                        </div>
                        <a href="${esc(skdpPrintBase)}/${Number(s.skdp_id)}" target="_blank" class="btn btn-outline btn-sm">Cetak SKDP</a>
                    </div>`).join('')
                    : `Belum ada Surat Rencana Kontrol (SKDP diterbitkan dokter setelah pemeriksaan selesai). Anda tetap bisa mendaftar poli reguler melalui menu <a href="${esc(portalBookUrl)}">Daftar Poli Online</a>.`;
            } catch (_) {
                document.getElementById('dashSkdpBox').textContent = 'Gagal memuat SKDP.';
            }
        });
        </script>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
