<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<style>
.perawat-split-grid {
    display: grid;
    grid-template-columns: minmax(430px, 1.05fr) minmax(0, 1.35fr);
    align-items: start;
    gap: 16px;
}
.perawat-split-grid > .card {
    min-width: 0;
}
.nurse-queue-body {
    padding: 14px 16px 16px;
}
.nurse-queue-table th,
.nurse-queue-table td {
    padding: 10px 8px;
    font-size: 13px;
}
.nurse-queue-table th:first-child,
.nurse-queue-table td:first-child {
    padding-left: 10px;
}
.nurse-queue-table th:last-child,
.nurse-queue-table td:last-child {
    padding-right: 10px;
    width: 148px;
}
.nurse-queue-table .nq-badges {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
    margin-top: 4px;
}
.nurse-queue-table .nq-badges .badge,
.nurse-queue-table .nq-status .badge {
    font-size: 10.5px;
    padding: 2px 7px;
    line-height: 1.25;
}
.nurse-queue-table .nq-status {
    white-space: nowrap;
}
.nurse-queue-table .nq-actions {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
}
@media (max-width: 1220px) {
    .perawat-split-grid {
        grid-template-columns: 1fr;
    }
}
</style>
<div class="perawat-split-grid">
    <!-- PANEL KIRI: ANTREAN NURSE STATION -->
    <div class="card card-panel">
        <div class="card-header-blue">
            <span>Antrean Nurse Station (Zero-Page-Reload)</span>
            <div style="display:flex;gap:8px;flex-shrink:0;">
                <a href="<?= base_url('display-poli') ?>" target="_blank" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;display:inline-flex;align-items:center;gap:5px;white-space:nowrap;">Display TV Poli <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg></a>
                <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;display:inline-flex;align-items:center;gap:5px;white-space:nowrap;" onclick="loadQueue()"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg> Segarkan</button>
            </div>
        </div>
        <div class="card-panel-body nurse-queue-body">
            <div class="toolbar" style="margin-bottom:10px;">
                <div class="filter-group">
                    <select id="filterStatus" class="select" onchange="loadQueue()">
                        <option value="">Semua Status Aktif</option>
                        <option value="MENUNGGU_PERAWAT">MENUNGGU_PERAWAT</option>
                        <option value="ASESMEN_PERAWAT">ASESMEN_PERAWAT</option>
                        <option value="SIAP_DOKTER">SIAP_DOKTER</option>
                        <option value="TIDAK_HADIR">TIDAK_HADIR</option>
                        <option value="ESKALASI_IGD">ESKALASI_IGD</option>
                    </select>
                </div>
            </div>
            <div class="table-wrap">
                <table class="nurse-queue-table">
                    <thead>
                        <tr>
                            <th>Antrean &amp; Pasien</th>
                            <th class="nq-status">Status</th>
                            <th>Aksi Cepat</th>
                        </tr>
                    </thead>
                    <tbody id="queueBody">
                        <tr><td colspan="3" style="text-align:center;color:#64748b;">Memuat antrean poli...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- PANEL KANAN: WORKSPACE ASESMEN TTV, ALERGI, IGD & ADDENDUM -->
    <div class="card card-panel">
        <div class="card-header-blue" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
            <span id="wsHeaderTitle">Asesmen Keperawatan &amp; TTV Berbasis Usia</span>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <button type="button"
                        id="btnCopyLastTtv"
                        class="btn btn-sm"
                        style="display:none;align-items:center;gap:5px;font-size:11.5px;padding:4px 10px;line-height:1.25;white-space:nowrap;background:#ffffff;color:#0f766e;border:1px solid #99f6e4;"
                        onclick="window.SimrsTtvSync && window.SimrsTtvSync.applyCopyForward('#ttvForm')"
                        disabled>
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                    </svg>
                    <span class="ttv-cf-label"></span>
                </button>
                <span id="wsEpisodeBadge" class="badge badge-muted">Pilih Pasien</span>
            </div>
        </div>
        <div id="copyForwardNotice" style="display:none;margin:10px 16px 0;padding:8px 12px;border-radius:8px;background:#fef3c7;border:1px solid #fcd34d;color:#92400e;font-size:12px;font-weight:500;"></div>
        <div class="card-panel-body" id="workspaceEmpty">
            <p style="color:#64748b;margin:0;">Klik tombol <strong>Panggil</strong> atau <strong>Buka</strong> pada antrean di sebelah kiri untuk memulai asesmen TTV.</p>
        </div>

        <div class="card-panel-body" id="workspaceBody" style="display:none;">
            <!-- Banner Identitas & Alert Kritis -->
            <div id="patientBanner" style="padding:12px;border-radius:8px;background:#f8fafc;border:1px solid #cbd5e1;margin-bottom:12px;"></div>

            <div id="criticalTtvBanner" class="alert alert-danger" style="display:none;font-weight:700;border:2px solid #dc2626;">
                <div style="display:flex;align-items:center;gap:8px;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><span>PERINGATAN TTV ZONA KRITIS! Pertimbangkan eskalasi gawat darurat segera.</span></div>
                <div style="margin-top:8px;">
                    <button type="button" class="btn btn-danger" style="background:#dc2626;color:#fff;font-weight:700;display:inline-flex;align-items:center;gap:6px;" onclick="openIgdModal()">
                        <svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 18v-6a5 5 0 1 1 10 0v6"/><path d="M5 21a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-1a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2Z"/><path d="M21 12h1"/><path d="M18.5 4.5 18 5"/><path d="M2 12h1"/><path d="M12 2v1"/><path d="m4.929 4.929.707.707"/><path d="M12 12v6"/></svg> Eskalasi IGD Segera
                    </button>
                </div>
            </div>

            <form id="ttvForm">
                <input type="hidden" name="sumber_copy_ttv_id" id="sumber_copy_ttv_id" value="">
                <div class="form-grid">
                    <div class="form-field"><label for="sistol">Sistol (mmHg) *</label><input type="number" id="sistol" name="sistol" class="input ttv-watch" required><small id="ind_SISTOL" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="diastol">Diastol (mmHg) *</label><input type="number" id="diastol" name="diastol" class="input ttv-watch" required><small id="ind_DIASTOL" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="posisi_td">Posisi Ukur TD</label><select id="posisi_td" name="posisi_td" class="select"><option value="DUDUK">Duduk</option><option value="BERBARING">Berbaring</option><option value="BERDIRI">Berdiri</option></select></div>
                    <div class="form-field"><label for="nadi">Nadi (bpm) *</label><input type="number" id="nadi" name="nadi" class="input ttv-watch" required><small id="ind_NADI" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="irama_nadi">Irama Nadi</label><select id="irama_nadi" name="irama_nadi" class="select"><option value="TERATUR">Teratur</option><option value="TIDAK_TERATUR">Tidak Teratur</option></select></div>
                    <div class="form-field"><label for="kekuatan_nadi">Kekuatan Nadi</label><select id="kekuatan_nadi" name="kekuatan_nadi" class="select"><option value="KUAT">Kuat</option><option value="SEDANG">Sedang</option><option value="LEMAH">Lemah</option><option value="TIDAK_TERABA">Tidak Teraba</option></select></div>
                    <div class="form-field"><label for="rr">RR (x/mnt) *</label><input type="number" id="rr" name="rr" class="input ttv-watch" required><small id="ind_RR" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="suhu">Suhu (°C) *</label><input type="number" id="suhu" name="suhu" class="input ttv-watch" step="0.1" required><small id="ind_SUHU" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="lokasi_suhu">Lokasi Ukur Suhu</label><select id="lokasi_suhu" name="lokasi_suhu" class="select"><option value="AKSILA">Aksila</option><option value="ORAL">Oral</option><option value="TIMPANI">Timpani</option><option value="REKTAL">Rektal</option></select></div>
                    <div class="form-field"><label for="spo2">SpO2 (%) *</label><input type="number" id="spo2" name="spo2" class="input ttv-watch" required><small id="ind_SPO2" class="ttv-ind"></small></div>
                    <div class="form-field"><label for="status_oksigen">Status Oksigen</label><select id="status_oksigen" name="status_oksigen" class="select" onchange="toggleO2Flow()"><option value="UDARA_RUANGAN">Udara Ruangan</option><option value="NASAL_KANUL">Nasal Kanul</option><option value="SIMPLE_MASK">Simple Mask</option><option value="NRM">NRM</option><option value="VENTILATOR">Ventilator</option></select></div>
                    <div class="form-field"><label for="o2_flow_lpm">Aliran O2 (L/mnt)</label><input type="number" id="o2_flow_lpm" name="o2_flow_lpm" class="input" step="0.5" min="0" max="60" placeholder="Bila memakai O2" disabled></div>
                    <div class="form-field"><label for="bb_kg">Berat Badan (kg)</label><input type="number" id="bb_kg" name="bb_kg" class="input ttv-watch" step="0.1"></div>
                    <div class="form-field"><label for="tb_cm">Tinggi Badan (cm)</label><input type="number" id="tb_cm" name="tb_cm" class="input ttv-watch" step="0.1"></div>
                </div>

                <div style="margin:8px 0 12px;padding:8px 12px;border-radius:6px;background:#eff6ff;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span>Kalkulasi IMT Otomatis: <strong id="imtValue">-</strong></span>
                    <span>GCS Total: <strong id="gcsTotalValue">15 (E4 V5 M6)</strong></span>
                    <span>Status TTV Usia: <strong id="ttvOverallBadge" class="badge badge-info">-</strong></span>
                </div>

                <div class="form-grid">
                    <div class="form-field full"><label for="keluhan_utama">Keluhan Utama</label><input type="text" id="keluhan_utama" name="keluhan_utama" class="input"></div>
                    <div class="form-field"><label for="skala_nyeri">Skor Nyeri (0-10)</label><input type="number" id="skala_nyeri" name="skala_nyeri" class="input" min="0" max="10" value="0"></div>
                    <div class="form-field"><label for="metode_nyeri">Metode Skala Nyeri</label><select id="metode_nyeri" name="metode_nyeri" class="select"><option value="NRS">NRS (Numerik)</option><option value="WONG_BAKER">Wong-Baker (Wajah)</option></select></div>
                    <div class="form-field"><label for="lokasi_nyeri">Lokasi Nyeri (Opsional)</label><input type="text" id="lokasi_nyeri" name="lokasi_nyeri" class="input" placeholder="Misal: Epigastrium, Kepala"></div>
                    <div class="form-field"><label for="kesadaran_avpu">Kesadaran (AVPU)</label><select id="kesadaran_avpu" name="kesadaran_avpu" class="select"><option value="ALERT">Alert (Sadar Penuh)</option><option value="VERBAL">Verbal</option><option value="PAIN">Pain</option><option value="UNRESPONSIVE">Unresponsive</option></select></div>
                    <div class="form-field"><label for="gcs_e">GCS E (1-4)</label><select id="gcs_e" name="gcs_e" class="select gcs-watch" onchange="syncGcsTotal()"><option value="4" selected>4 - Spontan</option><option value="3">3 - Suara</option><option value="2">2 - Nyeri</option><option value="1">1 - Tidak Ada</option></select></div>
                    <div class="form-field"><label for="gcs_v">GCS V (1-5)</label><select id="gcs_v" name="gcs_v" class="select gcs-watch" onchange="syncGcsTotal()"><option value="5" selected>5 - Orientasi Baik</option><option value="4">4 - Bingung</option><option value="3">3 - Kata Tidak Tepat</option><option value="2">2 - Suara Tak Jelas</option><option value="1">1 - Tidak Ada</option></select></div>
                    <div class="form-field"><label for="gcs_m">GCS M (1-6)</label><select id="gcs_m" name="gcs_m" class="select gcs-watch" onchange="syncGcsTotal()"><option value="6" selected>6 - Ikut Perintah</option><option value="5">5 - Lokalisasi Nyeri</option><option value="4">4 - Fleksi Normal</option><option value="3">3 - Fleksi Abnormal</option><option value="2">2 - Ekstensi</option><option value="1">1 - Tidak Ada</option></select></div>
                    <div class="form-field"><label for="skor_risiko_jatuh">Skor Morse Fall (0-125)</label><input type="number" id="skor_risiko_jatuh" name="skor_risiko_jatuh" class="input" min="0" max="125" value="0" oninput="syncMorseKategori()"></div>
                    <div class="form-field"><label for="risiko_jatuh">Kategori Risiko Jatuh</label><select id="risiko_jatuh" name="risiko_jatuh" class="select"><option value="RENDAH">RENDAH (0-24)</option><option value="SEDANG">SEDANG (25-44)</option><option value="TINGGI">TINGGI (&ge;45)</option></select></div>
                    <div class="form-field"><label for="status_psikologis">Status Psikologis</label><select id="status_psikologis" name="status_psikologis" class="select"><option value="TENANG">TENANG</option><option value="CEMAS">CEMAS</option><option value="TAKUT">TAKUT</option><option value="MARAH">MARAH</option><option value="SEDIH">SEDIH</option><option value="LAINNYA">LAINNYA</option></select></div>
                    <div class="form-field"><label for="status_fungsional">Status Fungsional</label><select id="status_fungsional" name="status_fungsional" class="select"><option value="MANDIRI">MANDIRI</option><option value="PERLU_BANTUAN">PERLU_BANTUAN</option><option value="KETERGANTUNGAN_TOTAL">KETERGANTUNGAN_TOTAL</option></select></div>
                    <div class="form-field"><label for="lingkar_kepala_cm">Lingkar Kepala (cm - Anak)</label><input type="number" id="lingkar_kepala_cm" name="lingkar_kepala_cm" class="input" step="0.1" min="0"></div>
                    <div class="form-field"><label for="lingkar_lengan_cm">LILA (cm - Gizi/Bumil)</label><input type="number" id="lingkar_lengan_cm" name="lingkar_lengan_cm" class="input" step="0.1" min="0"></div>
                    <div class="form-field"><label for="kewaspadaan_ppi">Kewaspadaan Isolasi PPI</label><select id="kewaspadaan_ppi" name="kewaspadaan_ppi" class="select"><option value="STANDAR">STANDAR</option><option value="DROPLET">DROPLET</option><option value="AIRBORNE">AIRBORNE</option><option value="KONTAK">KONTAK</option></select></div>
                    <div class="form-field"><label for="catatan_keperawatan">Catatan Kondisi / Keperawatan</label><input type="text" id="catatan_keperawatan" name="catatan_keperawatan" class="input" placeholder="Opsional (mis. baru berjalan cepat)"></div>
                </div>

                <!-- Konfirmasi Alergi Eksplisit -->
                <div style="margin-top:10px;padding:12px;border:1px solid #cbd5e1;border-radius:8px;">
                    <div class="form-field">
                        <label for="status_konfirmasi_alergi">Konfirmasi Eksplisit Alergi *</label>
                        <select id="status_konfirmasi_alergi" class="select" required onchange="toggleAllergyBox()">
                            <option value="">Wajib Pilih</option>
                            <option value="TIDAK_ADA_ALERGI">Tidak Ada Alergi</option>
                            <option value="ADA_ALERGI">Ada Alergi</option>
                            <option value="TIDAK_DIKETAHUI_PASIEN">Tidak Diketahui Pasien</option>
                        </select>
                    </div>
                    <div id="allergyInputBox" style="display:none;margin-top:8px;">
                        <label for="zatSearchInput">Autocomplete Zat Aktif / Grup Alergi Silang</label>
                        <div style="display:flex;gap:8px;margin-bottom:6px;">
                            <input type="text" id="zatSearchInput" class="input" placeholder="Ketik Amoxicillin, NSAID, Penisilin..." oninput="searchZatAktif()">
                            <select id="zatSearchResult" class="select"><option value="">Pilih Zat / Grup</option></select>
                            <button type="button" class="btn btn-outline btn-sm" onclick="addAllergyItem()">+ Tambah</button>
                        </div>
                        <div id="allergySelectedList" style="font-size:13px;"></div>
                    </div>
                </div>

                <!-- Status Hamil / Menyusui (Otomatis Wajib Perempuan 12-55 thn) -->
                <div id="reproBox" class="form-grid" style="margin-top:10px;padding:12px;border:1px solid #f59e0b;background:#fffbeb;border-radius:8px;display:none;">
                    <div class="form-field">
                        <label for="status_hamil">Status Hamil (Wajib Wanita 12–55 th) *</label>
                        <select id="status_hamil" class="select">
                            <option value="">Pilih</option>
                            <option value="TIDAK">Tidak</option>
                            <option value="YA">Ya</option>
                            <option value="TIDAK_DIKETAHUI">Tidak Diketahui</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="status_menyusui">Status Menyusui (Wajib Wanita 12–55 th) *</label>
                        <select id="status_menyusui" class="select">
                            <option value="">Pilih</option>
                            <option value="TIDAK">Tidak</option>
                            <option value="YA">Ya</option>
                            <option value="TIDAK_DIKETAHUI">Tidak Diketahui</option>
                        </select>
                    </div>
                </div>

                <div id="actionButtonsRow" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                    <button type="submit" id="btnLockSave" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:6px;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> Siap Periksa Dokter (Kunci Asesmen)</button>
                    <button type="button" id="btnEscalateIgd" class="btn btn-danger" style="background:#b91c1c;color:#fff;display:inline-flex;align-items:center;gap:6px;" onclick="openIgdModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 18v-6a5 5 0 1 1 10 0v6"/><path d="M5 21a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-1a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2Z"/><path d="M21 12h1"/><path d="M18.5 4.5 18 5"/><path d="M2 12h1"/><path d="M12 2v1"/><path d="m4.929 4.929.707.707"/><path d="M12 12v6"/></svg> Eskalasi IGD Segera</button>
                    <button type="button" class="btn btn-outline" style="display:inline-flex;align-items:center;gap:6px;" onclick="openFlagAdmisiModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg> Flag Koreksi Admisi</button>
                </div>
            </form>

            <!-- Panel Addendum Perawat (Aktif setelah is_locked = TRUE) -->
            <div id="addendumSection" style="display:none;margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
                <h4 style="margin:0 0 8px;">Addendum Asesmen Perawat (Append-Only Pasca Kunci)</h4>
                <form id="addendumForm" class="form-grid">
                    <div class="form-field"><label for="addAlasan">Alasan Perubahan *</label><input type="text" id="addAlasan" class="input" required></div>
                    <div class="form-field"><label for="addIsi">Isi Koreksi Addendum *</label><input type="text" id="addIsi" class="input" required></div>
                    <div class="form-field full"><button type="submit" class="btn btn-primary btn-sm">Simpan Addendum</button></div>
                </form>
                <div id="addendumList" style="margin-top:8px;font-size:13px;"></div>
            </div>

            <!-- Panel Riwayat Transisi -->
            <div style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
                <h4 style="margin:0 0 8px;">Riwayat Status Klinis (Audit Trail)</h4>
                <div id="historyList" style="font-size:12.5px;color:#475569;"></div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Eskalasi IGD -->
<div class="modal-backdrop" id="igdModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header"><h3 style="color:#b91c1c;">Eskalasi Gawat Darurat (IGD)</h3><button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal('igdModal')"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button></div>
        <form id="igdForm">
            <div class="modal-body">
                <div class="form-field full">
                    <label for="igdAlasan">Alasan &amp; Kondisi Kritis Serah Terima IGD *</label>
                    <textarea id="igdAlasan" class="input" rows="3" required placeholder="Misal: SpO2 85%, sesak berat, serah terima langsung ke Triase IGD"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('igdModal')">Batal</button>
                <button type="submit" class="btn btn-danger" style="background:#dc2626;color:#fff;">Konfirmasi Eskalasi IGD</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Flag Koreksi Admisi -->
<div class="modal-backdrop" id="flagAdmisiModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header"><h3>Flag Koreksi Admisi</h3><button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal('flagAdmisiModal')"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button></div>
        <form id="flagAdmisiForm">
            <div class="modal-body">
                <div class="form-field full">
                    <label for="flagCatatan">Catatan Koreksi untuk Petugas Admisi *</label>
                    <textarea id="flagCatatan" class="input" rows="3" required placeholder="Misal: Tanggal lahir atau penjamin pasien perlu diperiksa ulang"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('flagAdmisiModal')">Batal</button>
                <button type="submit" class="btn btn-primary">Kirim Flag</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>window.SIMRS_BASE_URL = '<?= rtrim(base_url(), '/') ?>';</script>
<script src="<?= base_url('assets/js/simrs-ttv-sync.js?v=1') ?>"></script>
<script>
const BASE_API = '<?= base_url('perawat/api') ?>';
const esc = SimrsAdmin.escapeHtml;
let currentEpisodeId = null;
let currentEpisodeData = null;
let pendingAllergies = [];
let ttvTimer = null;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openIgdModal() { document.getElementById('igdModal').classList.add('open'); }
function openFlagAdmisiModal() { document.getElementById('flagAdmisiModal').classList.add('open'); }

async function loadQueue() {
    const status = document.getElementById('filterStatus').value;
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/queue${status ? `?status=${encodeURIComponent(status)}` : ''}`);
    const items = res.data?.items || [];
    const tbody = document.getElementById('queueBody');
    if (items.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:#64748b;">Belum ada pasien CHECKED_IN pada poliklinik Anda hari ini.</td></tr>';
        return;
    }
    tbody.innerHTML = items.map((r) => `
        <tr>
            <td>
                <strong>${esc(r.nomor_antrean_poli)}</strong> | ${esc(r.nama_lengkap)}
                <div style="font-size:11.5px;color:#64748b;margin-top:2px;">${esc(r.no_rm)} | ${esc(r.usia_tahun)} th | ${esc(r.nama_poli)}</div>
                ${(r.rekomendasi_igd || r.perlu_isolasi_ppi || Number(r.skrining_prioritas || 0) > 0 || r.is_lansia || r.is_hamil_prioritas || r.flag_koreksi_admisi) ? `<div class="nq-badges">
                    ${r.rekomendasi_igd ? '<span class="badge badge-danger">MERAH - IGD</span>' : ''}
                    ${r.perlu_isolasi_ppi ? '<span class="badge badge-warning">Isolasi PPI</span>' : ''}
                    ${(!r.rekomendasi_igd && !r.perlu_isolasi_ppi && Number(r.skrining_prioritas || 0) > 0) ? '<span class="badge badge-warning">Prioritas Awal</span>' : ''}
                    ${r.is_lansia ? '<span class="badge badge-warning">Lansia</span>' : ''}
                    ${r.is_hamil_prioritas ? '<span class="badge badge-danger">Hamil</span>' : ''}
                    ${r.flag_koreksi_admisi ? '<span class="badge badge-info">Flag Admisi</span>' : ''}
                </div>` : ''}
            </td>
            <td class="nq-status"><span class="badge badge-info">${esc(r.status_episode)}</span><div style="font-size:11px;color:#64748b;margin-top:2px;">Panggil: ${Number(r.jumlah_panggil || 0)}x</div></td>
            <td>
                <div class="nq-actions">
                    <button class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:4px;" onclick="callPatient(${Number(r.episode_id)})"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/></svg> Panggil</button>
                    <button class="btn btn-outline btn-sm" onclick="openEpisode(${Number(r.episode_id)})">Buka</button>
                    ${r.can_rollback ? `<button class="btn btn-outline btn-sm" style="display:inline-flex;align-items:center;gap:4px;" onclick="rollbackCall(${Number(r.episode_id)})"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg> Rollback</button>` : ''}
                    ${['MENUNGGU_PERAWAT','ASESMEN_PERAWAT'].includes(r.status_episode) ? `<button class="btn btn-outline btn-sm" onclick="markAbsent(${Number(r.episode_id)})">Tidak Hadir (${Number(r.jumlah_panggil || 0)}/3)</button>` : ''}
                </div>
            </td>
        </tr>
    `).join('');
}

window.callPatient = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}/call`, { method: 'POST', body: {} });
        SimrsAdmin.toast(res.message);
        await loadQueue();
        await openEpisode(id);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.rollbackCall = async (id) => {
    const reason = prompt('Masukkan alasan rollback panggilan (< 2 menit):', 'Salah tekan panggil');
    if (!reason) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}/rollback`, { method: 'POST', body: { reason } });
        SimrsAdmin.toast(res.message);
        loadQueue();
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.markAbsent = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}/absent`, { method: 'POST', body: {} });
        SimrsAdmin.toast(res.message);
        loadQueue();
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.openEpisode = async (id) => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}`);
    const d = res.data;
    const ep = d.episode;
    const as = d.asesmen;
    currentEpisodeId = Number(ep.episode_id);
    currentEpisodeData = ep;
    pendingAllergies = [];

    document.getElementById('workspaceEmpty').style.display = 'none';
    document.getElementById('workspaceBody').style.display = 'block';
    document.getElementById('wsEpisodeBadge').textContent = ep.status_episode;
    const sv = d.skrining_visual || null;
    const svFlags = [];
    if (sv) {
        if (sv.tanda_gawat_darurat) svFlags.push('Tanda Gawat Darurat');
        if (sv.gejala_infeksi_ppi) svFlags.push('Risiko Infeksi PPI (Wajib Masker)');
        if (sv.tampak_lemah_risiko_jatuh) svFlags.push('Tampak Lemah / Risiko Jatuh');
        if (sv.riwayat_luka_trauma) svFlags.push('Luka / Trauma Ringan');
    }
    const svBanner = sv
        ? `<div style="margin-top:6px;padding:6px 10px;border-radius:6px;font-size:12px;border:1px solid ${sv.tingkat_urgensi === 'MERAH' ? '#fecaca' : (sv.tingkat_urgensi === 'KUNING' ? '#fde68a' : '#a7f3d0')};background:${sv.tingkat_urgensi === 'MERAH' ? '#fef2f2' : (sv.tingkat_urgensi === 'KUNING' ? '#fffbeb' : '#ecfdf5')};color:${sv.tingkat_urgensi === 'MERAH' ? '#991b1b' : (sv.tingkat_urgensi === 'KUNING' ? '#92400e' : '#065f46')};">
            <strong>Skrining Visual Awal (${esc(sv.tingkat_urgensi)} - ${esc(sv.sumber_kanal)}):</strong>
            ${svFlags.length ? esc(svFlags.join(', ')) : 'Stabil / Reguler'}
            ${sv.catatan_singkat ? ` | Catatan: ${esc(sv.catatan_singkat)}` : ''}
            <span style="opacity:0.85;"> (Read-Only, bukan TTV/SOAP)</span>
           </div>`
        : '';
    const ind = d.admisi_indikasi || null;
    const indBanner = ind
        ? `<div id="admisiIndikasiBadge" style="margin-top:6px;padding:6px 10px;border-radius:6px;font-size:12px;border:1px solid #bfdbfe;background:#eff6ff;color:#1e40af;font-weight:600;">
            Indikasi Admisi (${esc(ind.indikasi_khusus)} / ${esc(ind.kondisi_datang)}): ${esc(ind.keluhan_awal)}${ind.catatan_admisi ? ' — ' + esc(ind.catatan_admisi) : ''}
           </div>`
        : `<small id="admisiIndikasiBadge" style="display:none;color:#1e40af;font-weight:600;"></small>`;
    document.getElementById('patientBanner').innerHTML = `
        <strong>${esc(ep.nomor_antrean_poli)} - ${esc(ep.nama_lengkap)}</strong> (${esc(ep.no_rm)})
        <div style="font-size:12.5px;color:#475569;margin-top:4px;">
            Usia: <strong>${esc(ep.usia_tahun)} th (${esc(ep.usia_hari)} hari)</strong> | Kelamin: <strong>${esc(ep.jenis_kelamin)}</strong> | Penjamin: ${esc(ep.nama_penjamin)}
        </div>
        ${indBanner}
        ${svBanner}
    `;

    document.getElementById('reproBox').style.display = ep.is_usia_subur ? 'grid' : 'none';
    document.getElementById('status_hamil').required = !!ep.is_usia_subur;
    document.getElementById('status_menyusui').required = !!ep.is_usia_subur;

    const form = document.getElementById('ttvForm');
    form.reset();
    document.querySelectorAll('.ttv-ind').forEach(el => { el.textContent = ''; });
    document.getElementById('criticalTtvBanner').style.display = 'none';

    if (as) {
        const numericFields = new Set(['sistol','diastol','nadi','suhu','rr','spo2','bb_kg','tb_cm','skala_nyeri']);
        ['sistol','diastol','nadi','suhu','rr','spo2','bb_kg','tb_cm','keluhan_utama','skala_nyeri','risiko_jatuh','status_konfirmasi_alergi','status_hamil','status_menyusui'].forEach(f => {
            const el = document.getElementById(f);
            if (el && as[f] !== null && as[f] !== undefined) {
                el.value = numericFields.has(f) ? String(as[f]).replace(',', '.') : as[f];
            }
        });
        document.getElementById('imtValue').textContent = as.imt || '-';
        document.getElementById('ttvOverallBadge').textContent = as.status_ttv_keseluruhan || '-';
    }

    const asl = d.asesmen_lanjut || null;
    if (asl) {
        ['lokasi_nyeri','skor_risiko_jatuh','status_psikologis','status_fungsional','lingkar_kepala_cm','lingkar_lengan_cm','kewaspadaan_ppi','catatan_keperawatan'].forEach(f => {
            const el = document.getElementById(f);
            if (el && asl[f] !== null && asl[f] !== undefined) {
                el.value = String(asl[f]).replace(',', '.');
            }
        });
    } else if (sv && sv.perlu_isolasi_ppi) {
        const ppiEl = document.getElementById('kewaspadaan_ppi');
        if (ppiEl) ppiEl.value = 'DROPLET';
    }

    const isLocked = !!(as && as.is_locked);
    form.querySelectorAll('input, select, button[type="submit"]').forEach(el => { el.disabled = isLocked; });
    const srcCopyEl = document.getElementById('sumber_copy_ttv_id');
    if (srcCopyEl) srcCopyEl.value = '';
    if (!isLocked) { toggleO2Flow(); }
    syncGcsTotal();
    if (window.SimrsTtvSync) {
        window.SimrsTtvSync.refreshCopyForwardButton(Number(ep.pasien_id || 0), currentEpisodeId, isLocked);
    }
    document.getElementById('addendumSection').style.display = isLocked ? 'block' : 'none';

    document.getElementById('allergySelectedList').innerHTML = (d.alergi || []).map(a =>
        `<span class="badge badge-danger" style="margin-right:4px;">${esc(a.deskripsi_alergen)} (${esc(a.kelompok_alergi_silang || 'Umum')})</span>`
    ).join('');

    document.getElementById('addendumList').innerHTML = (d.addendums || []).map(ad =>
        `<div style="padding:6px 8px;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:4px;"><strong>${esc(ad.alasan_perubahan)}</strong>: ${esc(ad.isi_addendum)} <small style="color:#64748b;">(${esc(ad.created_at)})</small></div>`
    ).join('') || '<span style="color:#64748b;">Belum ada addendum.</span>';

    document.getElementById('historyList').innerHTML = (d.history || []).map(h =>
        `<div>• [${esc(h.created_at)}] ${esc(h.from_state || '-')} → <strong>${esc(h.to_state)}</strong> - ${esc(h.reason || '')}</div>`
    ).join('') || 'Belum ada riwayat transisi.';

    toggleAllergyBox();
};

function toggleAllergyBox() {
    const val = document.getElementById('status_konfirmasi_alergi').value;
    document.getElementById('allergyInputBox').style.display = val === 'ADA_ALERGI' ? 'block' : 'none';
}

function syncMorseKategori() {
    const skor = Number(document.getElementById('skor_risiko_jatuh').value || 0);
    const sel = document.getElementById('risiko_jatuh');
    if (!sel) return;
    sel.value = skor >= 45 ? 'TINGGI' : (skor >= 25 ? 'SEDANG' : 'RENDAH');
}

function toggleO2Flow() {
    const st = document.getElementById('status_oksigen')?.value || 'UDARA_RUANGAN';
    const flow = document.getElementById('o2_flow_lpm');
    if (!flow) return;
    const need = st !== 'UDARA_RUANGAN';
    flow.disabled = !need || (document.getElementById('status_oksigen')?.disabled ?? false);
    flow.required = need;
    if (!need) flow.value = '';
}

function syncGcsTotal() {
    const e = Number(document.getElementById('gcs_e')?.value || 4);
    const v = Number(document.getElementById('gcs_v')?.value || 5);
    const m = Number(document.getElementById('gcs_m')?.value || 6);
    const el = document.getElementById('gcsTotalValue');
    if (el) el.textContent = `${e + v + m} (E${e} V${v} M${m})`;
}

window.searchZatAktif = async () => {
    const q = document.getElementById('zatSearchInput').value.trim();
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/zat-aktif/search?q=${encodeURIComponent(q)}`);
    const sel = document.getElementById('zatSearchResult');
    sel.innerHTML = '<option value="">Pilih Zat / Grup</option>' + (res.data || []).map(z =>
        `<option value="${Number(z.zat_aktif_id)}" data-nama="${esc(z.nama_zat)}" data-grup="${esc(z.kelompok_alergi_silang || '')}">${esc(z.nama_zat)} ${z.kelompok_alergi_silang ? `[${esc(z.kelompok_alergi_silang)}]` : ''}</option>`
    ).join('');
};

window.addAllergyItem = () => {
    const sel = document.getElementById('zatSearchResult');
    const opt = sel.options[sel.selectedIndex];
    const custom = document.getElementById('zatSearchInput').value.trim();
    const desc = (opt && opt.value) ? opt.getAttribute('data-nama') : custom;
    if (!desc) return;
    pendingAllergies.push({
        kategori: 'OBAT',
        zat_aktif_id: opt && opt.value ? Number(opt.value) : null,
        kelompok_alergi_silang: opt && opt.value ? (opt.getAttribute('data-grup') || null) : null,
        deskripsi_alergen: desc,
        tingkat_reaksi: 'SEDANG',
    });
    document.getElementById('allergySelectedList').innerHTML += `<span class="badge badge-danger" style="margin-right:4px;">${esc(desc)}</span>`;
};

document.querySelectorAll('.ttv-watch').forEach(el => {
    el.addEventListener('input', () => {
        if (!currentEpisodeId) return;
        clearTimeout(ttvTimer);
        ttvTimer = setTimeout(async () => {
            const payload = {
                sistol: document.getElementById('sistol').value,
                diastol: document.getElementById('diastol').value,
                nadi: document.getElementById('nadi').value,
                suhu: document.getElementById('suhu').value,
                rr: document.getElementById('rr').value,
                spo2: document.getElementById('spo2').value,
                bb_kg: document.getElementById('bb_kg').value,
                tb_cm: document.getElementById('tb_cm').value,
            };
            const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/evaluate-ttv`, { method: 'POST', body: payload });
            const d = res.data;
            document.getElementById('imtValue').textContent = d.imt ?? '-';
            const ov = document.getElementById('ttvOverallBadge');
            ov.textContent = d.status_ttv_keseluruhan;
            ov.className = `badge ${d.status_ttv_keseluruhan === 'KRITIS' ? 'badge-danger' : (d.status_ttv_keseluruhan === 'ABNORMAL' ? 'badge-warning' : 'badge-success')}`;
            document.getElementById('criticalTtvBanner').style.display = d.status_ttv_keseluruhan === 'KRITIS' ? 'block' : 'none';
            Object.entries(d.details || {}).forEach(([k, v]) => {
                const span = document.getElementById(`ind_${k}`);
                if (span) {
                    span.textContent = `${v.level} (Normal: ${v.normal_min ?? '-'}–${v.normal_max ?? '-'} ${v.satuan})`;
                    span.style.color = v.level === 'KRITIS' ? '#dc2626' : (v.level === 'ABNORMAL' ? '#d97706' : '#059669');
                }
            });
        }, 250);
    });
});

document.getElementById('ttvForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!currentEpisodeId) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/save-lock`, {
            method: 'POST',
            body: {
                sistol: document.getElementById('sistol').value,
                diastol: document.getElementById('diastol').value,
                posisi_td: document.getElementById('posisi_td').value,
                nadi: document.getElementById('nadi').value,
                irama_nadi: document.getElementById('irama_nadi').value,
                kekuatan_nadi: document.getElementById('kekuatan_nadi').value,
                suhu: document.getElementById('suhu').value,
                lokasi_suhu: document.getElementById('lokasi_suhu').value,
                rr: document.getElementById('rr').value,
                spo2: document.getElementById('spo2').value,
                status_oksigen: document.getElementById('status_oksigen').value,
                o2_flow_lpm: document.getElementById('o2_flow_lpm').value,
                bb_kg: document.getElementById('bb_kg').value,
                tb_cm: document.getElementById('tb_cm').value,
                keluhan_utama: document.getElementById('keluhan_utama').value,
                skala_nyeri: document.getElementById('skala_nyeri').value,
                metode_nyeri: document.getElementById('metode_nyeri').value,
                lokasi_nyeri: document.getElementById('lokasi_nyeri').value,
                kesadaran_avpu: document.getElementById('kesadaran_avpu').value,
                gcs_e: document.getElementById('gcs_e').value,
                gcs_v: document.getElementById('gcs_v').value,
                gcs_m: document.getElementById('gcs_m').value,
                skor_risiko_jatuh: document.getElementById('skor_risiko_jatuh').value,
                risiko_jatuh: document.getElementById('risiko_jatuh').value,
                status_psikologis: document.getElementById('status_psikologis').value,
                status_fungsional: document.getElementById('status_fungsional').value,
                lingkar_kepala_cm: document.getElementById('lingkar_kepala_cm').value,
                lingkar_lengan_cm: document.getElementById('lingkar_lengan_cm').value,
                kewaspadaan_ppi: document.getElementById('kewaspadaan_ppi').value,
                catatan_keperawatan: document.getElementById('catatan_keperawatan').value,
                sumber_copy_ttv_id: document.getElementById('sumber_copy_ttv_id')?.value || '',
                status_konfirmasi_alergi: document.getElementById('status_konfirmasi_alergi').value,
                status_hamil: document.getElementById('status_hamil').value,
                status_menyusui: document.getElementById('status_menyusui').value,
                alergi_items: pendingAllergies,
            }
        });
        SimrsAdmin.toast(res.message);
        await loadQueue();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

document.getElementById('igdForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/escalate-igd`, {
            method: 'POST',
            body: { alasan: document.getElementById('igdAlasan').value }
        });
        SimrsAdmin.toast(res.message);
        closeModal('igdModal');
        await loadQueue();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

document.getElementById('flagAdmisiForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/flag-admisi`, {
            method: 'POST',
            body: { catatan: document.getElementById('flagCatatan').value }
        });
        SimrsAdmin.toast(res.message);
        closeModal('flagAdmisiModal');
        await loadQueue();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

document.getElementById('addendumForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${currentEpisodeId}/addendum`, {
            method: 'POST',
            body: {
                alasan_perubahan: document.getElementById('addAlasan').value,
                isi_addendum: document.getElementById('addIsi').value,
            }
        });
        SimrsAdmin.toast(res.message);
        document.getElementById('addendumForm').reset();
        await openEpisode(currentEpisodeId);
    } catch (err) { SimrsAdmin.toast(err.message, 'error'); }
});

loadQueue();
</script>
<?= $this->endSection() ?>
