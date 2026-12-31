<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div id="admisiConfig" hidden
     data-base-url="<?= esc(base_url('api/loket'), 'attr') ?>"
     data-antrean-url="<?= esc(base_url('api/loket/antrean'), 'attr') ?>"
     data-panggil-url="<?= esc(base_url('api/loket/panggil'), 'attr') ?>"
     data-eskalasi-url="<?= esc(base_url('api/loket/eskalasi-registrasi'), 'attr') ?>"
     data-skrining-url="<?= esc(base_url('api/loket/skrining-visual'), 'attr') ?>"
     data-indikasi-url="<?= esc(base_url('api/loket/indikasi'), 'attr') ?>"
     data-pasien-search-url="<?= esc(base_url('api/pasien/search'), 'attr') ?>"></div>
<div class="form-grid" style="margin-bottom:18px;align-items:start;">
    <!-- Panel Kiri: Kontrol Pemanggilan Loket + Skrining Visual & Risiko Cepat -->
    <div style="display:flex;flex-direction:column;gap:18px;min-width:0;">
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;">
            <h3 style="margin:0;">Meja Panggil Petugas Admisi</h3>
            <a href="<?= base_url('display-tv') ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Buka Display TV <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg></a>
        </div>

        <div class="form-field">
            <label for="activeLoketId">Loket Tugas Anda *</label>
            <select id="activeLoketId" class="select">
                <?php foreach ($lokets as $l): ?>
                    <option value="<?= esc((string) $l['id']) ?>">
                        <?= esc($l['kode_loket']) ?> - <?= esc($l['nama_loket']) ?> (Zona <?= esc((string) $l['zona_layanan']) ?> | <?= esc($l['tipe_loket']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="padding:16px;border-radius:10px;background:#f8fafc;border:1px solid #cbd5e1;text-align:center;margin:12px 0;">
            <div style="font-size:12px;color:#64748b;text-transform:uppercase;font-weight:700;">Nomor Sedang Dilayani</div>
            <div id="currentTicketCode" style="font-size:38px;font-weight:800;color:#0f766e;margin:4px 0;">--</div>
            <div id="currentTicketMeta" style="font-size:13px;color:#475569;">Belum ada tiket dipanggil</div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <button type="button" class="btn btn-primary" style="min-height:48px;" id="btnCallNext"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg> Panggil Berikutnya (Task 2)</button>
            <button type="button" class="btn btn-warning" style="min-height:48px;" id="btnCallPriority"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg> Panggil Prioritas (Lansia/Difabel)</button>
            <button type="button" class="btn btn-info" style="min-height:48px;background:#0284c7;color:#fff;" id="btnRecall" disabled><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg> Panggil Ulang</button>
            <button type="button" class="btn btn-outline" style="min-height:48px;border-color:#d97706;color:#b45309;" id="btnSkip" disabled><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="5 4 15 12 5 20 5 4"/><line x1="19" y1="5" x2="19" y2="19"/></svg> Lewati (LEWAT)</button>
            <button type="button" class="btn btn-outline" style="min-height:48px;border-color:#0f766e;color:#0f766e;grid-column:1 / -1;" id="btnFinish" disabled><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg> Selesai Layani</button>
        </div>
    </div>

    <?= $this->include('loket/partials/skrining_visual_card') ?>
    </div>

    <!-- Panel Kanan: Form Registrasi Loket & Eskalasi Multi-Penjamin -->
    <div class="card">
        <h3 style="margin-top:0;margin-bottom:4px;">Form Registrasi Loket &amp; Eskalasi Multi-Penjamin</h3>
        <p style="margin-top:0;color:#475569;font-size:12px;">
            Melayani pendaftaran langsung pasien Umum, BPJS Kesehatan, Asuransi/TPA, Perusahaan, Kecelakaan, Sosial, dan COB dalam 1 langkah terintegrasi.
        </p>

        <!-- Banner Hasil Registrasi (Otomatis muncul setelah submit berhasil/gagal) -->
        <div id="admisiResultBanner" style="display:none;margin:10px 0 12px;padding:12px 14px;border-radius:10px;border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;font-size:13px;line-height:1.5;"></div>

        <form id="eskalasiForm" autocomplete="off">
            <div class="form-grid">
                <div class="form-field">
                    <label for="eskAntreanDisplay">ID Tiket Loket Tertaut <span style="font-weight:400;color:#64748b;">(Opsional / Otomatis)</span></label>
                    <input type="text" id="eskAntreanDisplay" class="input" readonly placeholder="Otomatis terisi saat panggil tiket">
                    <input type="hidden" id="eskAntreanId" name="antrean_loket_id">
                </div>
                <div class="form-field">
                    <label for="eskTglPeriksa">Tanggal Periksa *</label>
                    <input type="date" id="eskTglPeriksa" name="tgl_periksa" class="input" value="<?= esc($today) ?>" min="<?= esc($today) ?>" required>
                </div>

                <div class="form-field full">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                        <label for="eskPasienSearch" style="margin:0;">Cari Pasien (No. RM / NIK / BPJS / Nama) *</label>
                        <a href="<?= base_url('pasien') ?>" style="font-size:12px;font-weight:600;color:var(--primary,#1e88e5);">+ Pasien Baru / Mr. X &rarr;</a>
                    </div>
                    <input type="text" id="eskPasienSearch" class="input" placeholder="Ketik minimal 2 karakter (No. RM, NIK 16 digit, No. BPJS, atau Nama)...">
                    <select id="eskPasienId" name="pasien_id" class="select" required style="margin-top:6px;">
                        <option value="">Pilih Hasil Pencarian Pasien</option>
                    </select>
                </div>

                <div class="form-field full">
                    <label for="eskJadwalId">Jadwal Dokter &amp; Poliklinik *</label>
                    <select id="eskJadwalId" name="jadwal_dokter_id" class="select" required>
                        <option value="">Pilih Jadwal Praktik</option>
                        <?php
                        $hariMap = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
                        foreach ($jadwals as $j):
                        ?>
                            <option value="<?= esc((string) $j['id']) ?>">
                                [Zona <?= esc((string) $j['zona_layanan']) ?>] <?= esc($j['nama_poli']) ?> - <?= esc($j['nama_dokter']) ?> (<?= esc($hariMap[(int) $j['hari_minggu']] ?? '') ?> <?= esc($j['sesi']) ?> <?= esc(substr((string) $j['jam_mulai'], 0, 5)) ?>–<?= esc(substr((string) $j['jam_selesai'], 0, 5)) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-field">
                    <label for="eskPenjaminId">Penjamin (Cara Bayar) *</label>
                    <select id="eskPenjaminId" name="penjamin_id" class="select" required>
                        <?php foreach ($penjamins as $pen): ?>
                            <option value="<?= esc((string) $pen['id']) ?>"
                                    data-kode="<?= esc(strtoupper((string) ($pen['kode_penjamin'] ?? 'UMUM')), 'attr') ?>"
                                    data-vclaim="<?= filter_var($pen['wajib_bridging_vclaim'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0' ?>">
                                <?= esc($pen['nama_penjamin']) ?> (<?= esc($pen['kode_penjamin']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="eskJenisKunjungan">Jenis Kunjungan *</label>
                    <select id="eskJenisKunjungan" name="jenis_kunjungan" class="select" required>
                        <option value="1">1 - Rujukan FKTP / Kunjungan Baru</option>
                        <option value="2">2 - Rujukan Internal Poli</option>
                        <option value="3">3 - Kontrol Rutin / Pasca Ranap</option>
                        <option value="4">4 - Rujukan Antar RS</option>
                    </select>
                </div>
            </div>

            <!-- Panel Indikator Dinamis sesuai Penjamin (identik kartu lembut kiri) -->
            <div id="payerDynamicBox" style="margin:6px 0 12px;padding:12px 14px;border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc;">

                <!-- A. PANEL BPJS KESEHATAN & COB -->
                <div class="payer-section" data-payers="BPJS,COB">
                    <div style="font-size:12px;font-weight:700;color:#1e293b;margin-bottom:8px;">
                        Indikator Bridging BPJS Kesehatan (VClaim V2)
                    </div>
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="eskBiometrik">Validasi Biometrik / Eskalasi *</label>
                            <select id="eskBiometrik" name="status_biometrik" class="select">
                                <option value="VALID">Verifikasi KTP Manual Loket / Valid</option>
                                <option value="DIKECUALIKAN">Dikecualikan / Eskalasi Gagal FRISTA</option>
                                <option value="PENDING">Biometrik Gagal / Pending FRISTA</option>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="eskNoRujukan">No. Rujukan FKTP / Surat Kontrol</label>
                            <input type="text" id="eskNoRujukan" name="no_rujukan" class="input" maxlength="40" placeholder="Kosongkan untuk rujukan aktif otomatis">
                        </div>
                        <div class="form-field full" style="margin-bottom:0;">
                            <label for="eskIcd10">Diagnosa Awal (Kode ICD-10 Rujukan)</label>
                            <input type="text" id="eskIcd10" name="penjamin_meta[diagnosa_icd10]" class="input" maxlength="80" placeholder="Misal: I10 - Hipertensi / H25.9 - Katarak">
                        </div>
                    </div>
                </div>

                <!-- A2. TAMBAHAN KHUSUS COB (BPJS + ASURANSI SWASTA) -->
                <div class="payer-section" data-payers="COB" style="display:none;margin-top:10px;padding-top:10px;border-top:1px dashed #cbd5e1;">
                    <div style="font-size:12px;font-weight:700;color:#1e293b;margin-bottom:8px;">
                        Penjamin Sekunder (Coordination of Benefit / COB)
                    </div>
                    <div class="form-grid">
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskCobAsuransi">Nama Asuransi Sekunder *</label>
                            <input type="text" id="eskCobAsuransi" name="penjamin_meta[cob_asuransi]" class="input" maxlength="100" placeholder="Misal: Prudential / Allianz / AdMedika" required>
                        </div>
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskCobPolis">No. Polis / Kartu COB *</label>
                            <input type="text" id="eskCobPolis" name="penjamin_meta[cob_no_polis]" class="input" maxlength="60" placeholder="Nomor kartu asuransi sekunder" required>
                        </div>
                    </div>
                </div>

                <!-- B. PANEL UMUM / MANDIRI -->
                <div class="payer-section" data-payers="UMUM" style="display:none;">
                    <div style="font-size:12px;font-weight:700;color:#1e293b;margin-bottom:8px;">
                        Indikator Pasien Umum / Mandiri
                    </div>
                    <div class="form-grid" style="align-items:center;">
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskKelasUmum">Kategori Layanan</label>
                            <select id="eskKelasUmum" name="penjamin_meta[kelas_layanan]" class="select">
                                <option value="REGULER">Poliklinik Reguler</option>
                                <option value="EKSEKUTIF">Poliklinik Eksekutif / Non-Fornas</option>
                            </select>
                        </div>
                        <div class="form-field" style="margin-bottom:0;padding-top:16px;">
                            <label class="checkbox-row" style="cursor:pointer;font-size:12.5px;font-weight:500;color:#1e293b;padding-top:0;">
                                <input type="checkbox" id="eskGeneralConsent" name="penjamin_meta[general_consent]" value="1" checked>
                                <span>Pasien menyetujui General Consent &amp; Tarif Mandiri *</span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- C. PANEL ASURANSI SWASTA / TPA & CORPORATE -->
                <div class="payer-section" data-payers="ASURANSI,KORPORAT" style="display:none;">
                    <div id="asuransiSectionTitle" style="font-size:12px;font-weight:700;color:#1e293b;margin-bottom:8px;">
                        Indikator Asuransi Swasta / TPA
                    </div>
                    <div class="form-grid">
                        <div class="form-field">
                            <label id="lblNamaEntitas" for="eskNamaEntitas">Nama Asuransi / TPA *</label>
                            <input type="text" id="eskNamaEntitas" name="penjamin_meta[nama_entitas]" class="input" maxlength="100" placeholder="Misal: AdMedika / Prudential / PT Mitra" required>
                        </div>
                        <div class="form-field">
                            <label id="lblNoPolis" for="eskNoPolis">No. Polis / Kartu Peserta *</label>
                            <input type="text" id="eskNoPolis" name="penjamin_meta[no_polis]" class="input" maxlength="60" placeholder="Nomor kartu peserta / NIP" required>
                        </div>
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskNoGl">No. Guarantee Letter (GL) / Approval TPA</label>
                            <input type="text" id="eskNoGl" name="penjamin_meta[no_gl]" class="input" maxlength="60" placeholder="Opsional saat daftar, wajib sebelum kasir">
                        </div>
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskPlafon">Hak Kelas &amp; Plafon</label>
                            <input type="text" id="eskPlafon" name="penjamin_meta[plafon]" class="input" maxlength="60" placeholder="Misal: Kelas 1 / Plafon Rp 2.000.000">
                        </div>
                    </div>
                </div>

                <!-- D. PANEL KECELAKAAN & KERJA (JASA RAHARJA / BPJS TK) -->
                <div class="payer-section" data-payers="KECELAKAAN" style="display:none;">
                    <div style="font-size:12px;font-weight:700;color:#1e293b;margin-bottom:8px;">
                        Indikator Penjaminan Kecelakaan (Jasa Raharja / BPJS Ketenagakerjaan)
                    </div>
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="eskJenisKasus">Jenis Kasus *</label>
                            <select id="eskJenisKasus" name="penjamin_meta[jenis_kasus]" class="select">
                                <option value="LAKA_LANTAS">Kecelakaan Lalu Lintas (Jasa Raharja)</option>
                                <option value="KECELAKAAN_KERJA">Kecelakaan Kerja (BPJS TK / JKK)</option>
                                <option value="ASABRI_TASPEN">ASABRI / Taspen</option>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="eskNoLp">No. Laporan Polisi (LP) / Surat JKK *</label>
                            <input type="text" id="eskNoLp" name="penjamin_meta[no_lp]" class="input" maxlength="60" placeholder="Misal: LP/B/124/XII/2026/Lantas" required>
                        </div>
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskTglKejadian">Tanggal Kejadian *</label>
                            <input type="date" id="eskTglKejadian" name="penjamin_meta[tgl_kejadian]" class="input" value="<?= esc($today) ?>" required>
                        </div>
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskLokasiTkp">Lokasi Kejadian (TKP) *</label>
                            <input type="text" id="eskLokasiTkp" name="penjamin_meta[lokasi_tkp]" class="input" maxlength="120" placeholder="Misal: Jl. Parangtritis Km 7, Bantul" required>
                        </div>
                    </div>
                </div>

                <!-- E. PANEL JAMINAN PEMERINTAH / SOSIAL (JAMKESDA / DINSOS MR. X) -->
                <div class="payer-section" data-payers="SOSIAL" style="display:none;">
                    <div style="font-size:12px;font-weight:700;color:#1e293b;margin-bottom:8px;">
                        Indikator Jaminan Pemerintah / Sosial (Jamkesda / Dinsos Mr. X)
                    </div>
                    <div class="form-grid">
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskSumberSosial">Lembaga Penjamin *</label>
                            <select id="eskSumberSosial" name="penjamin_meta[sumber_sosial]" class="select">
                                <option value="JAMKESDA">Jamkesda / APBD</option>
                                <option value="DINAS_SOSIAL">Dinas Sosial (Pasien Mr. X / Terlantar)</option>
                                <option value="JAMPERSAL">Jampersal</option>
                                <option value="BAZNAS">Baznas / Lembaga Sosial</option>
                            </select>
                        </div>
                        <div class="form-field" style="margin-bottom:0;">
                            <label for="eskNoSuratSosial">No. Surat Pengantar / SKTM / Berita Acara *</label>
                            <input type="text" id="eskNoSuratSosial" name="penjamin_meta[no_surat_sosial]" class="input" maxlength="80" placeholder="Nomor surat resmi Dinsos / Pemda" required>
                        </div>
                    </div>
                </div>

            </div>

            <div class="form-field">
                <label for="eskCatatan">Catatan Petugas Loket</label>
                <input type="text" id="eskCatatan" name="catatan_eskalasi" class="input" maxlength="255" placeholder="Misal: Gagal scan APM / Pasien prioritas lansia / Bawa pengantar perusahaan">
            </div>

            <button type="submit" id="btnSubmitAdmisi" class="btn btn-primary" style="width:100%;margin-top:6px;">
                Daftarkan Pasien &amp; Terbitkan SEP BPJS
            </button>
        </form>
    </div>
</div>

<!-- Tabel Daftar Antrean Loket Hari Ini -->
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Tabel Antrean Loket Hari Ini</span>
        <button type="button" id="btnRefreshLoket" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg> Segarkan</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari kode tiket atau catatan...">
            <select id="filterZona" class="select">
                <option value="">Semua Zona</option>
                <option value="ZONA_1">Zona 1</option>
                <option value="ZONA_2">Zona 2</option>
            </select>
            <select id="filterJenis" class="select">
                <option value="">Semua Jenis</option>
                <option value="BARU">BARU</option>
                <option value="ESKALASI">ESKALASI</option>
                <option value="UMUM">UMUM</option>
                <option value="PRIORITAS">PRIORITAS</option>
            </select>
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="MENUNGGU">MENUNGGU</option>
                <option value="DIPANGGIL">DIPANGGIL</option>
                <option value="LEWAT">LEWAT</option>
                <option value="SELESAI">SELESAI</option>
            </select>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="kode_tiket">Kode Tiket ⇅</th>
                    <th class="sortable" data-sort="zona_layanan">Zona &amp; Jenis ⇅</th>
                    <th>Loket &amp; Petugas</th>
                    <th>Panggil</th>
                    <th>Hook Task 1 / Task 2</th>
                    <th class="sortable" data-sort="status_antrean">Status ⇅</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody id="tableBody"></tbody>
        </table>
    </div>

    <div class="pagination-bar">
        <span id="metaInfo">Memuat...</span>
        <div class="pagination-controls">
            <button type="button" class="btn btn-outline btn-sm" id="btnPrev">← Sebelumnya</button>
            <button type="button" class="btn btn-outline btn-sm" id="btnNext">Berikutnya →</button>
        </div>
    </div>
    </div>
</div>

<!-- Sub-Panel Antrean Verifikasi Pasien Pra-Registrasi Mandiri -->
<div class="card card-panel" style="margin-top:18px;">
    <div class="card-header-blue">
        <span>Antrean Verifikasi Pasien Pra-Registrasi (KTP &amp; General Consent)</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" onclick="loadPreRegQueue()">Segarkan</button>
    </div>
    <div class="card-panel-body">
        <div class="table-wrap">
            <table>
                <thead><tr><th>No. RM</th><th>Pasien</th><th>NIK / No. HP</th><th>Akun Portal</th><th>Booking Hari Ini</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody id="preRegBody"><tr><td colspan="7" style="text-align:center;color:#64748b;">Memuat daftar pra-registrasi...</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Sandi Sementara Pasien 1x Tampil (Cadangan Loket ADMISI) -->
<div class="modal-backdrop" id="admisiTempPwdModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header"><h3>Sandi Sementara Akun Pasien (Tampil 1 Kali)</h3><button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('admisiTempPwdModal').classList.remove('open')">&times;</button></div>
        <div class="modal-body">
            <p style="margin-top:0;font-size:13px;color:#475569;">Salin sandi sementara ini dan serahkan langsung ke pasien. Sistem akan memaksa pasien membuat sandi baru saat login berikutnya.</p>
            <div style="display:flex;gap:8px;">
                <input type="text" id="admisiTempPwdValue" class="input" readonly style="font-family:monospace;font-weight:700;font-size:16px;">
                <button type="button" class="btn btn-primary btn-sm" onclick="copyAdmisiTempPwd()">Salin</button>
            </div>
        </div>
    </div>
</div>

<!-- Sub-Panel Antrean TPPRI (SPRI Masuk dari Poli) -->
<div class="card card-panel" style="margin-top:18px;">
    <div class="card-header-blue">
        <span>Antrean TPPRI — SPRI Rawat Inap Masuk</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" onclick="loadTppriQueue()">Segarkan TPPRI</button>
    </div>
    <div class="card-panel-body">
        <div class="table-wrap">
            <table>
                <thead><tr><th>No. SPRI</th><th>Pasien</th><th>Poli Asal / DPJP</th><th>Ruang Target</th><th>Status TPPRI</th><th>Aksi</th></tr></thead>
                <tbody id="tppriBody"><tr><td colspan="6" style="text-align:center;color:#64748b;">Memuat antrean TPPRI...</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const esc = SimrsAdmin.escapeHtml;
const admisiCfg = document.getElementById('admisiConfig').dataset;
const ticketStore = new Map();
let activeTicket = null;

function setActiveTicket(t) {
    activeTicket = t || null;
    const btnRecall = document.getElementById('btnRecall');
    const btnSkip = document.getElementById('btnSkip');
    const btnFinish = document.getElementById('btnFinish');

    if (!activeTicket) {
        document.getElementById('currentTicketCode').textContent = '--';
        document.getElementById('currentTicketMeta').textContent = 'Belum ada tiket dipanggil';
        document.getElementById('eskAntreanId').value = '';
        document.getElementById('eskAntreanDisplay').value = '';
        btnRecall.disabled = true;
        btnSkip.disabled = true;
        btnFinish.disabled = true;
        return;
    }

    document.getElementById('currentTicketCode').textContent = activeTicket.kode_tiket;
    const t2Display = activeTicket.t2_jam || (activeTicket.waktu_panggil ? String(activeTicket.waktu_panggil).slice(11, 19) : '-');
    document.getElementById('currentTicketMeta').textContent =
        `Zona ${activeTicket.zona_layanan} | ${activeTicket.jenis_antrean} | Panggil ke-${activeTicket.jumlah_panggil} | Task 2: ${t2Display}`;
    document.getElementById('eskAntreanId').value = activeTicket.id;
    document.getElementById('eskAntreanDisplay').value = `#${activeTicket.id} (${activeTicket.kode_tiket})`;
    btnRecall.disabled = false;
    btnSkip.disabled = false;
    btnFinish.disabled = false;
}

const table = SimrsAdmin.createServerTable({
    endpoint: admisiCfg.antreanUrl,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { zona_layanan: '#filterZona', jenis_antrean: '#filterJenis', status: '#filterStatus' },
    defaultSort: 'waktu_ambil_ms',
    defaultDir: 'asc',
    colCount: 7,
    skipInitialLoad: true,
    renderRow: (row) => {
        const id = Number(row.id);
        ticketStore.set(id, row);
        const cls = row.status_antrean === 'DIPANGGIL' ? 'badge-success'
            : (row.status_antrean === 'MENUNGGU' ? 'badge-info'
            : (row.status_antrean === 'LEWAT' ? 'badge-warning' : 'badge-muted'));
        const canDirectCall = row.status_antrean === 'MENUNGGU' || row.status_antrean === 'LEWAT';
        return `
            <tr>
                <td><strong>${esc(row.kode_tiket)}</strong></td>
                <td>
                    <span class="badge badge-info">Zona ${esc(row.zona_layanan)}</span>
                    <span class="badge badge-muted">${esc(row.jenis_antrean)}</span>
                </td>
                <td>${esc(row.nama_loket || '-')} ${row.petugas_nama ? `<div style="font-size:12px;color:#64748b;">${esc(row.petugas_nama)}</div>` : ''}</td>
                <td>${esc(row.jumlah_panggil)}x</td>
                <td style="font-size:12px;">
                    <div>T1: <code>${esc(row.t1_jam || (row.waktu_ambil ? String(row.waktu_ambil).slice(11, 19) : '-'))}</code></div>
                    <div>T2: <code>${esc(row.t2_jam || (row.waktu_panggil ? String(row.waktu_panggil).slice(11, 19) : '-'))}</code></div>
                </td>
                <td><span class="badge ${cls}">${esc(row.status_antrean)}</span></td>
                <td>
                    ${canDirectCall ? `<button class="btn btn-primary btn-sm" onclick="callSpecific(${id})">Panggil</button>` : ''}
                    ${row.status_antrean === 'DIPANGGIL' ? `<button class="btn btn-outline btn-sm" onclick="selectActiveById(${id})">Fokus</button>` : ''}
                </td>
            </tr>
        `;
    }
});

// Smart Polling real-time tiap 4 detik tanpa reload & tanpa flicker (abaikan csrf_token saat diffing)
const admisiPoller = SimrsAjax.createSmartPoller({
    intervalMs: 4000,
    fetcher: async () => {
        const res = await SimrsAjax.request(table.getRequestUrl(), { cancelKey: 'loket_list' });
        if (res.aborted || !res.ok) return null;
        return { data: res.json?.data || [], meta: res.json?.meta || {} };
    },
    onChange: (payload) => {
        table.applyData(payload);
    },
});
admisiPoller.start();
document.getElementById('btnRefreshLoket').addEventListener('click', () => admisiPoller.refreshNow());

window.selectActiveById = (id) => {
    const row = ticketStore.get(Number(id));
    if (row) setActiveTicket(row);
};

window.callSpecific = async (ticketId) => {
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.panggilUrl, {
            method: 'POST',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value, ticket_id: ticketId }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
};

document.getElementById('btnCallNext').addEventListener('click', async () => {
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.panggilUrl, {
            method: 'POST',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnCallPriority').addEventListener('click', async () => {
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.panggilUrl, {
            method: 'POST',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value, hanya_prioritas: true }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnRecall').addEventListener('click', async () => {
    if (!activeTicket) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${admisiCfg.baseUrl}/${activeTicket.id}/panggil-ulang`, {
            method: 'PATCH',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnSkip').addEventListener('click', async () => {
    if (!activeTicket) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${admisiCfg.baseUrl}/${activeTicket.id}/lewat`, { method: 'PATCH', body: {} });
        SimrsAdmin.toast(res.message);
        setActiveTicket(null);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnFinish').addEventListener('click', async () => {
    if (!activeTicket) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${admisiCfg.baseUrl}/${activeTicket.id}/selesai`, { method: 'PATCH', body: {} });
        SimrsAdmin.toast(res.message);
        setActiveTicket(null);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

// Panel dinamis multi-penjamin (7 cara bayar SIMRS)
const CTA_LABELS = {
    BPJS:       'Daftarkan Pasien & Terbitkan SEP BPJS',
    COB:        'Daftarkan Pasien COB & Terbitkan SEP BPJS',
    UMUM:       'Daftarkan Pasien Umum (Langsung Check-In)',
    ASURANSI:   'Daftarkan Pasien Asuransi / TPA (Check-In)',
    KORPORAT:   'Daftarkan Pasien Jaminan Perusahaan (Check-In)',
    KECELAKAAN: 'Daftarkan Pasien Kecelakaan / Jasa Raharja',
    SOSIAL:     'Daftarkan Pasien Jaminan Sosial / Dinsos',
};

const penjaminSelectEl = document.getElementById('eskPenjaminId');
const submitAdmisiBtn  = document.getElementById('btnSubmitAdmisi');
const bannerAdmisiEl   = document.getElementById('admisiResultBanner');

function getSelectedPayerCode() {
    const opt = penjaminSelectEl.options[penjaminSelectEl.selectedIndex];
    return (opt?.getAttribute('data-kode') || 'UMUM').toUpperCase();
}

function syncPayerUI() {
    const kode = getSelectedPayerCode();

    document.querySelectorAll('#payerDynamicBox .payer-section').forEach((sec) => {
        const list   = (sec.getAttribute('data-payers') || '').split(',');
        const active = list.includes(kode);
        sec.style.display = active ? 'block' : 'none';
        sec.querySelectorAll('input, select, textarea').forEach((inp) => {
            inp.disabled = !active;
        });
    });

    if (kode === 'KORPORAT') {
        document.getElementById('asuransiSectionTitle').textContent = 'Indikator Jaminan Perusahaan (Corporate B2B)';
        document.getElementById('lblNamaEntitas').textContent       = 'Nama Perusahaan / Instansi *';
        document.getElementById('lblNoPolis').textContent           = 'NIP / Nomor Kartu Karyawan *';
    } else if (kode === 'ASURANSI') {
        document.getElementById('asuransiSectionTitle').textContent = 'Indikator Asuransi Swasta / TPA';
        document.getElementById('lblNamaEntitas').textContent       = 'Nama Asuransi / TPA *';
        document.getElementById('lblNoPolis').textContent           = 'No. Polis / Kartu Peserta *';
    }

    submitAdmisiBtn.textContent = CTA_LABELS[kode] || 'Simpan Registrasi Loket (Check-In)';
}

penjaminSelectEl.addEventListener('change', syncPayerUI);
syncPayerUI();

// Pencarian pasien cepat untuk form registrasi multi-penjamin (debounce + cancelKey)
document.getElementById('eskPasienSearch').addEventListener('input', SimrsAjax.debounce(async (e) => {
    const q = e.target.value.trim();
    if (q.length < 2) return;
    const res = await SimrsAjax.request(
        `${admisiCfg.pasienSearchUrl}?q=${encodeURIComponent(q)}&limit=10`,
        { method: 'GET', cancelKey: 'admisi_pasien_search' }
    );
    if (res.aborted || !res.ok) return;
    const rows = res.json?.data || [];
    const sel = document.getElementById('eskPasienId');
    if (!rows.length) {
        sel.innerHTML = '<option value="">Pasien tidak ditemukan (klik + Pasien Baru di atas)</option>';
        return;
    }
    sel.innerHTML = rows.map((p) => {
        const identitas = p.nik ? `NIK: ${SimrsAjax.esc(p.nik)}` : 'Darurat/Tanpa NIK';
        const bpjsInfo  = p.no_bpjs ? ` | BPJS: ${SimrsAjax.esc(p.no_bpjs)}` : '';
        return `<option value="${Number(p.id)}">${SimrsAjax.esc(p.no_rm)} - ${SimrsAjax.esc(p.nama_lengkap)} (${identitas}${bpjsInfo})</option>`;
    }).join('');
}, 250));

document.getElementById('eskalasiForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formEl   = e.currentTarget;
    const origText = submitAdmisiBtn.textContent;
    const kode     = getSelectedPayerCode();

    submitAdmisiBtn.disabled    = true;
    submitAdmisiBtn.textContent = 'Memproses registrasi...';

    const raw  = new FormData(formEl);
    const body = { penjamin_meta: {} };
    for (const [k, v] of raw.entries()) {
        const m = k.match(/^penjamin_meta\[(.+)\]$/);
        if (m) {
            body.penjamin_meta[m[1]] = v;
        } else if (v !== '') {
            body[k] = v;
        }
    }

    if (kode === 'UMUM') {
        body.penjamin_meta.general_consent = Boolean(document.getElementById('eskGeneralConsent')?.checked);
    }

    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.eskalasiUrl, {
            method: 'POST',
            body,
        });
        const d       = res.data || {};
        const sepInfo = d.no_sep ? ` | <strong>No. SEP:</strong> ${esc(d.no_sep)}` : '';
        bannerAdmisiEl.style.display     = 'block';
        bannerAdmisiEl.style.background  = '#f0fdf4';
        bannerAdmisiEl.style.borderColor = '#bbf7d0';
        bannerAdmisiEl.style.color       = '#166534';
        bannerAdmisiEl.innerHTML         =
            `<strong style="display:inline-flex;align-items:center;gap:5px;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg> ${esc(res.message)}</strong><br>` +
            `<strong>Penjamin:</strong> ${esc(d.nama_penjamin || kode)} | ` +
            `<strong>Kode Booking:</strong> ${esc(d.kode_booking || '-')} | ` +
            `<strong>No. Rawat:</strong> ${esc(d.no_rawat || '-')} | ` +
            `<strong>No. Antrean:</strong> ${esc(d.nomor_antrean_poli || '-')} | ` +
            `<strong>Status:</strong> ${esc(d.status_antrean || '-')}${sepInfo}`;
        SimrsAdmin.toast(res.message);
        if (d.id) {
            setSkriningTarget(Number(d.id), d.kode_booking || '', d.nomor_antrean_poli || '');
            await submitSkriningVisual(false, true);
            if ((document.getElementById('indKeluhanAwal')?.value || '').trim().length >= 3) {
                await submitAdmisiIndikasi(true);
            }
        }
        if (d.status_antrean === 'CHECKED_IN' || d.status_antrean === 'PENDING_BRIDGING') {
            setActiveTicket(null);
        }
        admisiPoller.refreshNow();
    } catch (err) {
        bannerAdmisiEl.style.display     = 'block';
        bannerAdmisiEl.style.background  = '#fef2f2';
        bannerAdmisiEl.style.borderColor = '#fecaca';
        bannerAdmisiEl.style.color       = '#991b1b';
        bannerAdmisiEl.innerHTML         = `<strong>Gagal:</strong> ${esc(err.message || 'Periksa kembali data input penjamin.')}`;
        SimrsAdmin.toast(err.message, 'error');
    } finally {
        submitAdmisiBtn.disabled    = false;
        submitAdmisiBtn.textContent = origText;
    }
});

// Skrining Cepat (APK/PPI, non-klinis)
const svGawat   = document.getElementById('svGawat');
const svInfeksi = document.getElementById('svInfeksi');
const svLemah   = document.getElementById('svLemah');
const svLuka    = document.getElementById('svLuka');
const svNormal  = document.getElementById('svNormal');
const svCatatan = document.getElementById('svCatatan');
const svRegIdEl = document.getElementById('svRegistrasiId');
const svTarget  = document.getElementById('svTargetMeta');
const svFb      = document.getElementById('svFeedback');
const svRiskInputs = [svGawat, svInfeksi, svLemah, svLuka];

function setSkriningTarget(regId, kodeBooking, noAntrean) {
    if (!svRegIdEl) return;
    svRegIdEl.value = regId ? String(regId) : '';
    if (svTarget) {
        svTarget.textContent = regId
            ? `Target Registrasi #${regId} (${kodeBooking || '-'} | Poli: ${noAntrean || '-'})`
            : '';
    }
}

// Normal saling meniadakan dengan opsi risiko lainnya
svNormal?.addEventListener('change', () => {
    if (svNormal.checked) {
        svRiskInputs.forEach((el) => { if (el) el.checked = false; });
    }
});

svRiskInputs.forEach((el) => el?.addEventListener('change', () => {
    if (el.checked && svNormal) {
        svNormal.checked = false;
    }
}));

async function submitSkriningVisual(confirmOverride = false, autoFromSubmit = false) {
    const regId = Number(svRegIdEl?.value || 0);
    if (!regId) {
        svFb.style.display = 'block';
        svFb.style.color = '#b91c1c';
        svFb.textContent = 'Selesaikan registrasi pasien terlebih dahulu agar ID registrasi tertaut.';
        return;
    }

    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.skriningUrl, {
            method: 'POST',
            body: {
                registrasi_id: regId,
                tanda_gawat_darurat: Boolean(svGawat.checked),
                gejala_infeksi_ppi: Boolean(svInfeksi.checked),
                tampak_lemah_risiko_jatuh: Boolean(svLemah.checked),
                riwayat_luka_trauma: Boolean(svLuka.checked),
                catatan_singkat: (svCatatan?.value || '').trim(),
                konfirmasi_tetap_simpan: Boolean(confirmOverride),
            },
        });
        const d = res.data || {};
        if (d.igd_alert && !d.saved) {
            svFb.style.display = 'block';
            svFb.style.color = '#b91c1c';
            svFb.textContent = d.hasil?.instruksi_petugas || 'PERINGATAN MERAH: Arahkan pasien langsung ke IGD.';
            if (window.confirm((d.hasil?.instruksi_petugas || 'Pasien memiliki tanda gawat darurat.') + '\n\nTetap simpan flag MERAH untuk diteruskan ke triase/perawat?')) {
                return submitSkriningVisual(true, autoFromSubmit);
            }
            return;
        }
        svFb.style.display = 'block';
        svFb.style.color = d.hasil?.tingkat_urgensi === 'MERAH' ? '#b91c1c'
            : (d.hasil?.tingkat_urgensi === 'KUNING' ? '#b45309' : '#047857');
        svFb.textContent = `Tersimpan (${d.hasil?.tingkat_urgensi || 'HIJAU'}): ${d.hasil?.instruksi_petugas || ''}`;
        if (!autoFromSubmit) {
            SimrsAdmin.toast(res.message || 'Skrining visual tersimpan.');
        }
    } catch (err) {
        svFb.style.display = 'block';
        svFb.style.color = '#b91c1c';
        svFb.textContent = err.message || 'Gagal menyimpan skrining visual.';
        SimrsAdmin.toast(err.message || 'Gagal menyimpan skrining visual.', 'error');
    }
}

document.getElementById('btnSimpanSkrining')?.addEventListener('click', () => submitSkriningVisual(false, false));

const indKeluhanEl = document.getElementById('indKeluhanAwal');
const indKatEl     = document.getElementById('indKategori');
const indKondisiEl = document.getElementById('indKondisiDatang');
const indCatEl     = document.getElementById('indCatatanAdmisi');
const indFbEl      = document.getElementById('indFeedback');

async function submitAdmisiIndikasi(autoFromSubmit = false) {
    const regId = Number(svRegIdEl?.value || 0);
    if (!regId) {
        if (indFbEl) {
            indFbEl.style.display = 'inline';
            indFbEl.style.color = '#b91c1c';
            indFbEl.textContent = 'Selesaikan registrasi pasien terlebih dahulu agar ID registrasi tertaut.';
        }
        return;
    }
    const keluhan = (indKeluhanEl?.value || '').trim();
    if (keluhan.length < 3) {
        if (!autoFromSubmit && indFbEl) {
            indFbEl.style.display = 'inline';
            indFbEl.style.color = '#b91c1c';
            indFbEl.textContent = 'Indikasi / keluhan awal minimal 3 karakter.';
        }
        return;
    }
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.indikasiUrl, {
            method: 'POST',
            body: {
                registrasi_id: regId,
                keluhan_awal: keluhan,
                indikasi_khusus: indKatEl?.value || 'REGULER',
                kondisi_datang: indKondisiEl?.value || 'JALAN_SENDIRI',
                catatan_admisi: (indCatEl?.value || '').trim(),
            },
        });
        if (indFbEl) {
            indFbEl.style.display = 'inline';
            indFbEl.style.color = '#047857';
            indFbEl.textContent = 'Tersimpan & tersinkron ke Nurse Station.';
        }
        if (!autoFromSubmit) {
            SimrsAdmin.toast(res.message || 'Indikasi awal tersimpan.');
        }
    } catch (err) {
        if (indFbEl) {
            indFbEl.style.display = 'inline';
            indFbEl.style.color = '#b91c1c';
            indFbEl.textContent = err.message || 'Gagal menyimpan indikasi awal.';
        }
        if (!autoFromSubmit) {
            SimrsAdmin.toast(err.message || 'Gagal menyimpan indikasi awal.', 'error');
        }
    }
}

document.getElementById('btnSimpanIndikasi')?.addEventListener('click', () => submitAdmisiIndikasi(false));

const TPPRI_API = '<?= base_url('api/admisi/tppri') ?>';
window.loadTppriQueue = async () => {
    try {
        const res = await SimrsAdmin.apiRequest(TPPRI_API);
        const rows = res.data || [];
        document.getElementById('tppriBody').innerHTML = rows.length === 0
            ? '<tr><td colspan="6" style="text-align:center;color:#64748b;">Belum ada SPRI masuk.</td></tr>'
            : rows.map(s => `
                <tr>
                    <td><strong>${esc(s.no_spri_lokal)}</strong><div><a href="<?= base_url('cetak/spri') ?>/${Number(s.spri_id)}" target="_blank" style="font-size:11.5px;">Cetak A5</a></div></td>
                    <td>${esc(s.nama_lengkap)}<div style="font-size:11.5px;color:#64748b;">${esc(s.no_rm)} | ${esc(s.nama_penjamin)}</div></td>
                    <td>${esc(s.nama_poli)}<div style="font-size:11.5px;color:#64748b;">${esc(s.nama_dokter)}</div></td>
                    <td><span class="badge badge-info">${esc(s.ruang_target)}</span></td>
                    <td><span class="badge ${s.status_tppri === 'MASUK_RANAP' ? 'badge-success' : 'badge-warning'}">${esc(s.status_tppri)}</span></td>
                    <td>
                        <select class="select" style="font-size:11.5px;padding:4px;" onchange="updateTppri(${Number(s.spri_id)}, this.value)">
                            ${['MENUNGGU_TPPRI','KAMAR_DIALOKASIKAN','MASUK_RANAP','BATAL'].map(st => `<option value="${st}" ${s.status_tppri === st ? 'selected' : ''}>${st}</option>`).join('')}
                        </select>
                    </td>
                </tr>
            `).join('');
    } catch (e) { console.error(e); }
};
window.updateTppri = async (spriId, status) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${TPPRI_API}/${spriId}`, { method: 'PATCH', body: { status_tppri: status } });
        SimrsAdmin.toast(res.message);
        loadTppriQueue();
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};
loadTppriQueue();

window.copyAdmisiTempPwd = () => {
    navigator.clipboard?.writeText(document.getElementById('admisiTempPwdValue').value);
    SimrsAdmin.toast('Sandi sementara disalin ke clipboard.');
};

window.loadPreRegQueue = async () => {
    try {
        const res = await SimrsAdmin.apiRequest('<?= base_url('api/loket/pasien/pra-registrasi') ?>');
        const rows = res.data || [];
        document.getElementById('preRegBody').innerHTML = rows.length === 0
            ? '<tr><td colspan="7" style="text-align:center;color:#64748b;">Tidak ada pasien pra-registrasi menunggu verifikasi KTP.</td></tr>'
            : rows.map(p => {
                const regId = Number(p.registrasi_id || 0);
                const bookingHtml = p.kode_booking
                    ? `<div><strong>${esc(p.kode_booking)}</strong></div><small style="color:#0f766e;">${esc(p.nama_poli || '-')} | ${esc(p.nomor_antrean_poli || '-')}</small>`
                    : '<span style="color:#94a3b8;font-size:12px;">Belum ada booking hari ini</span>';
                return `
                <tr>
                    <td><strong>${esc(p.no_rm)}</strong></td>
                    <td>${esc(p.nama_lengkap)}<div style="font-size:11.5px;color:#64748b;">${esc(p.tgl_lahir || '-')} | ${esc(p.jenis_kelamin)}</div></td>
                    <td><div>${esc(p.nik || '-')}</div><small style="color:#64748b;">${esc(p.no_hp || '-')}</small></td>
                    <td>${esc(p.username || '-')}</td>
                    <td>${bookingHtml}</td>
                    <td><span class="badge badge-warning">${esc(p.status_verifikasi)}</span></td>
                    <td style="display:flex;gap:6px;flex-wrap:wrap;">
                        <button type="button" class="btn btn-primary btn-sm" onclick="verifyPreReg(${Number(p.id)}, ${regId})">Verifikasi KTP &amp; Check-in</button>
                        ${p.username ? `<button type="button" class="btn btn-warning btn-sm" onclick="resetPatientPortalPwd(${Number(p.id)})">Reset Sandi Pasien</button>` : ''}
                    </td>
                </tr>
            `;
            }).join('');
    } catch (e) { console.error(e); }
};
window.verifyPreReg = async (pasienId, registrasiId = 0) => {
    const promptMsg = registrasiId > 0
        ? 'Konfirmasi KTP asli cocok, General Consent ditandatangani, dan langsung Check-in booking hari ini?'
        : 'Konfirmasi KTP asli sudah cocok & General Consent sudah ditandatangani pasien?';
    if (!confirm(promptMsg)) return;
    try {
        const body = { catatan_verifikasi: 'KTP & General Consent terverifikasi di loket admisi' };
        if (registrasiId > 0) body.registrasi_id = registrasiId;
        const res = await SimrsAdmin.apiRequest(`<?= base_url('api/loket/pasien') ?>/${pasienId}/verifikasi`, {
            method: 'POST',
            body
        });
        SimrsAdmin.toast(res.message);
        loadPreRegQueue();
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};
window.resetPatientPortalPwd = async (pasienId) => {
    if (!confirm('Generate sandi sementara baru untuk akun portal pasien ini?')) return;
    try {
        const res = await SimrsAdmin.apiRequest(`<?= base_url('api/loket/pasien') ?>/${pasienId}/reset-password`, {
            method: 'POST',
            body: {}
        });
        document.getElementById('admisiTempPwdValue').value = res.data?.temporary_password || '';
        document.getElementById('admisiTempPwdModal').classList.add('open');
        SimrsAdmin.toast(res.message);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};
loadPreRegQueue();
</script>
<?= $this->endSection() ?>
