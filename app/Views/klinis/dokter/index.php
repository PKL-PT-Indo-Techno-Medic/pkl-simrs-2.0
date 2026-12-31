<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<!-- Sticky Red Risk Banner (FR-DOC-01) -->
<div id="stickyRiskBanner" style="display:none;position:sticky;top:0;z-index:40;background:#dc2626;color:#fff;padding:10px 16px;border-radius:8px;margin-bottom:14px;font-weight:700;box-shadow:0 4px 12px rgba(220,38,38,.35);">
    <span style="display:inline-flex;align-items:center;gap:8px;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>RISIKO KLINIS PASIEN: <span id="stickyRiskText"></span></span>
</div>

<div class="form-grid" style="grid-template-columns: 0.95fr 1.65fr; align-items:start; gap:16px;">
    <!-- PANEL KIRI: ANTREAN PASIEN & PERINGATAN PENDING SIGN -->
    <div class="card card-panel">
        <div class="card-header-blue">
            <span>Antrean Dokter Poliklinik</span>
            <button type="button" class="btn btn-sm" style="background:#fff;color:#1e88e5;display:inline-flex;align-items:center;gap:5px;" onclick="loadQueue()"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg> Segarkan</button>
        </div>
        <div class="card-panel-body">
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
                <span class="badge badge-warning">Pending Sign (&lt;24j): <strong id="cntPendingSign">0</strong></span>
                <span class="badge badge-danger">Klarifikasi Apoteker: <strong id="cntKlarifikasi">0</strong></span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Pasien</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody id="docQueueBody"><tr><td colspan="3" style="text-align:center;color:#64748b;">Memuat antrean...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- PANEL KANAN: SINGLE-PAGE WORKSPACE DOKTER -->
    <div class="card card-panel">
        <div class="card-header-blue">
            <span>Single-Page Workspace Pemeriksaan Dokter</span>
            <span id="autoSaveBadge" class="badge badge-muted">Auto-Save 15d: Siap</span>
        </div>
        <div class="card-panel-body" id="wsEmpty"><p style="color:#64748b;margin:0;">Pilih pasien dari antrean di sebelah kiri untuk membuka workspace.</p></div>

        <div class="card-panel-body" id="wsBody" style="display:none;">
            <div id="docPatientInfo" style="padding:10px 12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:12px;"></div>

            <!-- Tabs Workspace -->
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;">
                <button type="button" class="btn btn-primary btn-sm doc-tab-btn" onclick="switchDocTab('soap', this)">SOAP &amp; Diagnosa</button>
                <button type="button" class="btn btn-outline btn-sm doc-tab-btn" onclick="switchDocTab('tindakan', this)">Tindakan &amp; BHP</button>
                <button type="button" class="btn btn-outline btn-sm doc-tab-btn" onclick="switchDocTab('penunjang', this)">E-Order Penunjang</button>
                <button type="button" class="btn btn-outline btn-sm doc-tab-btn" onclick="switchDocTab('cabang', this)">Konsul / SPRI / SKDP</button>
                <button type="button" class="btn btn-outline btn-sm doc-tab-btn" onclick="switchDocTab('resep', this)">E-Resep &amp; CDSS</button>
                <button type="button" class="btn btn-outline btn-sm doc-tab-btn" onclick="switchDocTab('klarifikasi', this)">Klarifikasi Apoteker</button>
                <button type="button" class="btn btn-outline btn-sm doc-tab-btn" onclick="switchDocTab('riwayat', this)">Longitudinal RME</button>
            </div>

            <!-- TAB 1: SOAP & DIAGNOSA ICD-10 -->
            <div id="tab_soap" class="doc-tab">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px;padding:8px 10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;">
                    <select id="soapTemplateSelect" class="select" style="max-width:260px;"><option value="">Pilih Template SOAP Cepat...</option></select>
                    <button type="button" class="btn btn-outline btn-sm" onclick="applySoapTemplate()">Terapkan Template</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="saveCurrentAsTemplate()">Simpan Sebagai Template</button>
                </div>
                <div class="form-grid">
                    <div class="form-field full"><label for="soapS">S - Subjektif (Keluhan)</label><textarea id="soapS" class="input soap-watch" rows="2"></textarea></div>
                    <div class="form-field full"><label for="soapO">O - Objektif (Pemeriksaan Fisik)</label><textarea id="soapO" class="input soap-watch" rows="2"></textarea></div>
                    <div class="form-field full"><label for="soapLokalis">Status Lokalis per Organ (Opsional)</label><textarea id="soapLokalis" class="input soap-watch" rows="2" placeholder="Misal: Thorax simetris, abdomen supel, nyeri tekan (-)"></textarea></div>
                    <div class="form-field full"><label for="soapA">A - Asesmen Klinis</label><textarea id="soapA" class="input soap-watch" rows="2"></textarea></div>
                    <div class="form-field full"><label for="soapP">P - Plan / Rencana Terapi</label><textarea id="soapP" class="input soap-watch" rows="2"></textarea></div>
                </div>
                <div style="margin-top:10px;padding:10px;border:1px solid #cbd5e1;border-radius:8px;">
                    <label>Autocomplete ICD-10 (INA-CBG &amp; iDRG IM) - 1 Primer Wajib + Sekunder</label>
                    <div style="display:flex;gap:8px;margin:6px 0;">
                        <input type="text" id="icdSearchInput" class="input" placeholder="Ketik kode atau diagnosa (mis. I10, ISPA)..." oninput="debouncedSearchIcd()">
                        <select id="icdSelect" class="select"><option value="">Hasil ICD-10</option></select>
                        <select id="icdJenis" class="select" style="max-width:130px;"><option value="PRIMER">PRIMER</option><option value="SEKUNDER">SEKUNDER</option></select>
                        <button type="button" class="btn btn-outline btn-sm" onclick="addDiag()">+ Tambah</button>
                    </div>
                    <div id="diagList"></div>
                </div>
            </div>

            <!-- TAB 2: TINDAKAN & BHP -->
            <div id="tab_tindakan" class="doc-tab" style="display:none;">
                <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:10px;">
                    <label>Tambah Tindakan Poli (master_tarif_layanan + ICD-9-CM)</label>
                    <div style="display:flex;gap:8px;margin:6px 0;">
                        <input type="text" id="tarifSearchInput" class="input" placeholder="Cari tindakan..." oninput="debouncedSearchTarif()">
                        <select id="tarifSelect" class="select"><option value="">Pilih Tindakan</option></select>
                        <input type="number" id="tarifQty" class="input" value="1" min="1" style="max-width:80px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="addTindakan()">+ Tambah</button>
                    </div>
                    <div id="tindakanList"></div>
                </div>
                <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;">
                    <label>Tambah Bahan Medis Habis Pakai (kunjungan_bhp)</label>
                    <div style="display:flex;gap:8px;margin:6px 0;">
                        <input type="text" id="bhpSearchInput" class="input" placeholder="Cari Spuit, Kasa..." oninput="debouncedSearchBhp()">
                        <select id="bhpSelect" class="select"><option value="">Pilih BHP</option></select>
                        <input type="number" id="bhpQty" class="input" value="1" min="1" style="max-width:80px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="addBhp()">+ Tambah</button>
                    </div>
                    <div id="bhpList"></div>
                </div>
            </div>

            <!-- TAB: E-ORDER PENUNJANG (LAB / RADIOLOGI / REHAB) -->
            <div id="tab_penunjang" class="doc-tab" style="display:none;">
                <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:10px;">
                    <strong>Buat E-Order Penunjang (Episode otomatis &rarr; MENUNGGU_PENUNJANG)</strong>
                    <div class="form-grid" style="margin-top:8px;">
                        <div class="form-field"><label>Unit Penunjang</label><select id="pnjUnit" class="select" onchange="loadPenunjangCatalog()"><option value="LAB">LAB</option><option value="RADIOLOGI">RADIOLOGI</option><option value="REHAB">REHAB</option></select></div>
                        <div class="form-field"><label>Prioritas</label><select id="pnjPrio" class="select"><option value="RUTIN">RUTIN</option><option value="CITO">CITO</option></select></div>
                        <div class="form-field full"><label>Indikasi Klinis *</label><input type="text" id="pnjIndikasi" class="input" placeholder="Misal: Evaluasi demam 3 hari / curiga pneumonia"></div>
                        <div class="form-field full"><label>Pilih Item Pemeriksaan</label><div id="pnjCatalogBox" style="display:grid;grid-template-columns:1fr 1fr;gap:6px;"></div></div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" style="margin-top:8px;" onclick="submitPenunjangOrder()">Kirim E-Order Penunjang</button>
                </div>
                <h4 style="margin:0 0 6px;">Daftar Order &amp; Hasil Penunjang Episode Ini</h4>
                <div id="pnjOrdersList" style="font-size:12.5px;"></div>
            </div>

            <!-- TAB: KONSUL INTERNAL / SPRI / SKDP -->
            <div id="tab_cabang" class="doc-tab" style="display:none;">
                <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:10px;">
                    <strong>Percabangan 2: Konsul Antar-Poli (Hari Sama, Tanpa Ulang Registrasi)</strong>
                    <div class="form-grid" style="margin-top:6px;">
                        <div class="form-field"><label>Poliklinik Tujuan</label><select id="konPoli" class="select"></select></div>
                        <div class="form-field"><label>Dokter Tujuan</label><select id="konDokter" class="select"></select></div>
                        <div class="form-field full"><label>Alasan Konsul *</label><input type="text" id="konAlasan" class="input" placeholder="Misal: Evaluasi gangguan penglihatan pada DM"></div>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" style="margin-top:6px;" onclick="submitKonsul()">Kirim Konsul Internal</button>
                    <div id="konsulListBox" style="margin-top:8px;font-size:12.5px;"></div>
                </div>
                <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:10px;">
                    <strong>Percabangan 3: SPRI Digital (Rawat Inap / Cito IGD &rarr; TPPRI)</strong>
                    <div class="form-grid" style="margin-top:6px;">
                        <div class="form-field"><label>ICD-10 Masuk *</label><input type="text" id="spriIcd" class="input" placeholder="Misal: J18.9"></div>
                        <div class="form-field"><label>Ruang Target</label><select id="spriRuang" class="select"><option value="BANGSAL_BIASA">BANGSAL_BIASA</option><option value="HCU">HCU</option><option value="ICU">ICU</option><option value="ISOLASI">ISOLASI</option><option value="VK_OBGYN">VK_OBGYN</option><option value="PERINATOLOGI">PERINATOLOGI</option><option value="CITO_IGD">CITO_IGD</option></select></div>
                        <div class="form-field"><label>Rencana Tgl Masuk</label><input type="date" id="spriTgl" class="input" value="<?= esc(date('Y-m-d')) ?>"></div>
                        <div class="form-field"><label>Indikasi Rawat *</label><input type="text" id="spriIndikasi" class="input" placeholder="Misal: Dehidrasi sedang, perlu observasi IV"></div>
                    </div>
                    <button type="button" class="btn btn-warning btn-sm" style="margin-top:6px;" onclick="submitSpri()">Terbitkan SPRI Digital</button>
                    <div id="spriStatusBox" style="margin-top:8px;font-size:12.5px;"></div>
                </div>
                <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;">
                    <strong>Percabangan 4: SKDP / Surat Rencana Kontrol (VClaim &amp; Portal E-Pasien)</strong>
                    <div class="form-grid" style="margin-top:6px;">
                        <div class="form-field"><label>Tgl Rencana Kontrol *</label><input type="date" id="skdpTgl" class="input" min="<?= esc(date('Y-m-d', strtotime('+1 day'))) ?>"></div>
                        <div class="form-field"><label>Alasan Kontrol *</label><input type="text" id="skdpAlasan" class="input" placeholder="Misal: Evaluasi hasil lab & terapi rutin"></div>
                        <div class="form-field full"><label>Rencana Tindak Lanjut</label><input type="text" id="skdpRtl" class="input" placeholder="Opsional..."></div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" style="margin-top:6px;" onclick="submitSkdp()">Terbitkan SKDP</button>
                    <div id="skdpListBox" style="margin-top:8px;font-size:12.5px;"></div>
                </div>
            </div>

            <!-- TAB 3: E-RESEP NON-RACIKAN, RACIKAN & KRONIS PRB -->
            <div id="tab_resep" class="doc-tab" style="display:none;">
                <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                        <label style="margin:0;font-weight:700;">Susun Item E-Resep (Non-Racikan / Racikan)</label>
                        <label style="font-size:12.5px;display:inline-flex;align-items:center;gap:6px;"><input type="checkbox" id="rxKronisPrb"> Obat Kronis / PRB BPJS (Auto split 7 + 23 hari)</label>
                    </div>
                    <div class="form-grid" style="margin-top:6px;">
                        <div class="form-field"><label>Jenis Item</label><select id="rxJenisItem" class="select" onchange="toggleRacikanBox()"><option value="NON_RACIKAN">NON_RACIKAN</option><option value="RACIKAN">RACIKAN</option></select></div>
                        <div class="form-field" id="racikMetaWrap" style="display:none;"><label>Nama &amp; Metode Racikan</label><div style="display:flex;gap:6px;"><input type="text" id="rxNamaRacikan" class="input" placeholder="Puyer Batuk Anak"><select id="rxMetodeRacik" class="select" style="max-width:110px;"><option value="PUYER">PUYER</option><option value="KAPSUL">KAPSUL</option><option value="SALEP">SALEP</option></select></div></div>
                        <div class="form-field full"><input type="text" id="obatSearchInput" class="input" placeholder="Cari nama obat / KFA..." oninput="debouncedSearchObat()"></div>
                        <div class="form-field full"><select id="obatSelect" class="select"><option value="">Pilih Obat</option></select></div>
                        <div class="form-field"><label>Dosis/Pakai (mg)</label><input type="number" id="rxDosis" class="input" value="500" min="0" step="0.1"></div>
                        <div class="form-field"><label>Frek/Hari</label><input type="number" id="rxFrek" class="input" value="3" min="1"></div>
                        <div class="form-field"><label>Signa Terstruktur</label><input type="text" id="rxSigna" class="input" value="3x1 sesudah makan"></div>
                        <div class="form-field"><label>Durasi (Hari) &amp; Qty/Bungkus</label><div style="display:flex;gap:6px;"><input type="number" id="rxDurasi" class="input" value="3" min="1"><input type="number" id="rxQty" class="input" value="10" min="1"></div></div>
                    </div>
                    <div id="racikanCompBox" style="display:none;margin-top:8px;padding:8px;background:#f8fafc;border:1px dashed #94a3b8;border-radius:6px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="addRacikIngredient()">+ Tambah Bahan Baku ke Racikan</button>
                        <div id="racikCompList" style="margin-top:6px;font-size:12px;"></div>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" style="margin-top:8px;" onclick="addRxItem()">+ Tambah Item ke Resep</button>
                    <div id="rxItemsList" style="margin-top:10px;"></div>
                    <div style="display:flex;gap:8px;margin-top:10px;">
                        <button type="button" class="btn btn-outline btn-sm" style="display:inline-flex;align-items:center;gap:6px;" onclick="checkCdssPreview()"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg> Cek CDSS 5 Lapis</button>
                        <button type="button" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:6px;" onclick="submitPrescription()"><svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"/><path d="m8.5 8.5 7 7"/></svg> Kirim Resep ke Farmasi</button>
                    </div>
                </div>
            </div>

            <!-- TAB 4: KLARIFIKASI APOTEKER -->
            <div id="tab_klarifikasi" class="doc-tab" style="display:none;">
                <div id="klarifikasiContainer">Memuat...</div>
            </div>

            <!-- TAB 5: LONGITUDINAL RME (TTV TREND, PENUNJANG, OBAT & RIWAYAT) -->
            <div id="tab_riwayat" class="doc-tab" style="display:none;">
                <div id="nurseTtvBox" style="margin-bottom:12px;"></div>
                <h4 style="margin:0 0 6px;">Riwayat 5 Kunjungan Terakhir</h4>
                <div id="visitHistoryBox" style="margin-bottom:12px;"></div>
                <h4 style="margin:0 0 6px;">Tren TTV Longitudinal</h4>
                <div id="longTtvBox" style="margin-bottom:12px;font-size:12px;"></div>
                <h4 style="margin:0 0 6px;">Hasil Penunjang Tervalidasi</h4>
                <div id="longPenunjangBox" style="margin-bottom:12px;font-size:12px;"></div>
                <h4 style="margin:0 0 6px;">Riwayat Obat Aktif / Rutin</h4>
                <div id="longObatBox" style="font-size:12px;"></div>
            </div>

            <!-- TOMBOL FINALISASI TERPISAH (FR-DOC-03) -->
            <div style="margin-top:12px;font-size:12.5px;">
                <label style="display:inline-flex;align-items:center;gap:6px;"><input type="checkbox" id="chkBacaNanti"> Hasil penunjang yang masih diproses dibaca pada kunjungan kontrol berikutnya</label>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:8px;padding-top:12px;border-top:1px solid #e2e8f0;">
                <button type="button" class="btn btn-outline" style="display:inline-flex;align-items:center;gap:6px;" onclick="saveDraftNow()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg> Simpan Draft</button>
                <button type="button" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:6px;" onclick="finishService()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> Selesai Layanan Poli (Task 5)</button>
                <button type="button" id="btnSignRme" class="btn btn-warning" style="display:inline-flex;align-items:center;gap:6px;" onclick="signAndLockRme()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg> Sign &amp; Lock RME (SHA-256 + TTE)</button>
            </div>

            <!-- ADDENDUM DOKTER -->
            <div id="docAddendumBox" style="display:none;margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;">
                <h4 style="margin:0 0 8px;">Addendum Dokter (Pasca Sign &amp; Lock RME)</h4>
                <div class="form-grid">
                    <div class="form-field"><input type="text" id="docAddAlasan" class="input" placeholder="Alasan perubahan..."></div>
                    <div class="form-field"><input type="text" id="docAddIsi" class="input" placeholder="Isi koreksi addendum..."></div>
                </div>
                <button type="button" class="btn btn-primary btn-sm" style="margin-top:6px;" onclick="submitDocAddendum()">Simpan Addendum Dokter</button>
                <div id="docAddList" style="margin-top:8px;font-size:12.5px;"></div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL HASIL CDSS 5 LAPIS & OVERRIDE HARD-STOP -->
<div class="modal-backdrop" id="cdssModal">
    <div class="modal" style="max-width:620px;">
        <div class="modal-header"><h3>Evaluasi CDSS Server-Side 5 Lapis</h3><button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="document.getElementById('cdssModal').classList.remove('open')"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button></div>
        <div class="modal-body">
            <div id="cdssResultBody"></div>
            <div id="cdssOverrideBox" style="display:none;margin-top:12px;">
                <label for="cdssOverrideReason">Alasan Medis Override HARD-STOP (Wajib jika tetap kirim) *</label>
                <textarea id="cdssOverrideReason" class="input" rows="2"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="document.getElementById('cdssModal').classList.remove('open')">Tutup</button>
            <button type="button" class="btn btn-primary" onclick="confirmSendPrescription()">Konfirmasi Kirim Resep</button>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/simrs-ttv-sync.js?v=1') ?>"></script>
<script>
const BASE_API = '<?= base_url('dokter/api') ?>';
const esc = SimrsAdmin.escapeHtml;
let curEpId = null, curParentResepId = null, autoSaveTimer = null;
let diagArr = [], tindArr = [], bhpArr = [], rxArr = [], racikDraftComp = [], docTemplatesCache = [];

function switchDocTab(name, btn) {
    document.querySelectorAll('.doc-tab').forEach(el => { el.style.display = 'none'; });
    document.getElementById(`tab_${name}`).style.display = 'block';
    document.querySelectorAll('.doc-tab-btn').forEach(b => { b.className = 'btn btn-outline btn-sm doc-tab-btn'; });
    if (btn) btn.className = 'btn btn-primary btn-sm doc-tab-btn';
}

async function loadQueue() {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/queue`);
    const d = res.data || {};
    document.getElementById('cntPendingSign').textContent = d.pending_sign_count || 0;
    document.getElementById('cntKlarifikasi').textContent = d.klarifikasi_count || 0;
    const items = d.items || [];
    document.getElementById('docQueueBody').innerHTML = items.length === 0
        ? '<tr><td colspan="3" style="text-align:center;color:#64748b;">Belum ada pasien SIAP_DOKTER hari ini.</td></tr>'
        : items.map(r => `
            <tr data-episode-id="${Number(r.episode_id)}">
                <td><strong>${esc(r.nomor_antrean_poli)}</strong> | ${esc(r.nama_lengkap)}<div style="font-size:11.5px;color:#64748b;">${esc(r.no_rm)} | ${esc(r.nama_penjamin)}</div>
                    ${r.rekomendasi_igd ? '<span class="badge badge-danger" style="margin-top:2px;">MERAH - IGD</span> ' : ''}
                    ${r.perlu_isolasi_ppi ? '<span class="badge badge-warning" style="margin-top:2px;">Isolasi PPI</span>' : ''}
                </td>
                <td>
                    <span class="badge badge-info js-ep-status">${esc(r.status_episode)}</span>
                    ${r.pending_sign ? '<div class="badge badge-warning" style="margin-top:2px;">Pending Sign</div>' : ''}
                    ${r.has_klarifikasi ? '<div class="badge badge-danger" style="margin-top:2px;">Klarifikasi</div>' : ''}
                </td>
                <td><button class="btn btn-primary btn-sm" onclick="openEpisode(${Number(r.episode_id)})">Periksa</button></td>
            </tr>
        `).join('');
}

window.openEpisode = async (id) => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${id}`);
    const d = res.data;
    const ep = d.episode;
    curEpId = Number(ep.episode_id);
    curParentResepId = null;

    document.getElementById('wsEmpty').style.display = 'none';
    document.getElementById('wsBody').style.display = 'block';

    const risks = d.risk_alerts || [];
    document.getElementById('stickyRiskBanner').style.display = risks.length ? 'block' : 'none';
    document.getElementById('stickyRiskText').textContent = risks.join(' | ');

    const sv = d.skrining_visual || null;
    const svInfo = sv
        ? `<div style="margin-top:4px;font-size:12px;color:${sv.tingkat_urgensi === 'MERAH' ? '#b91c1c' : (sv.tingkat_urgensi === 'KUNING' ? '#b45309' : '#047857')};">
            <strong>Skrining Visual Awal (${esc(sv.tingkat_urgensi)} - ${esc(sv.sumber_kanal)}):</strong>
            ${sv.perlu_isolasi_ppi ? 'Isolasi PPI (Wajib Masker). ' : ''}
            ${sv.rekomendasi_igd ? 'Rekomendasi IGD. ' : ''}
            ${sv.catatan_singkat ? esc(sv.catatan_singkat) : 'Read-only, non-diagnostik.'}
           </div>`
        : '';
    document.getElementById('docPatientInfo').innerHTML = `<strong>${esc(ep.nomor_antrean_poli)} - ${esc(ep.nama_lengkap)}</strong> (${esc(ep.no_rm)}) | ${esc(ep.nama_poli)} | Status: <strong>${esc(ep.status_episode)}</strong>${svInfo}`;
    const qRowStatus = document.querySelector(`#docQueueBody tr[data-episode-id="${curEpId}"] .js-ep-status`);
    if (qRowStatus) qRowStatus.textContent = ep.status_episode;

    const pd = d.pemeriksaan || {};
    document.getElementById('soapS').value = pd.subjektif || '';
    document.getElementById('soapO').value = pd.objektif || '';
    document.getElementById('soapLokalis').value = pd.status_lokalis || '';
    document.getElementById('soapA').value = pd.asesmen || '';
    document.getElementById('soapP').value = pd.plan || '';

    docTemplatesCache = d.templates || [];
    document.getElementById('soapTemplateSelect').innerHTML = '<option value="">Pilih Template SOAP Cepat...</option>' + docTemplatesCache.map(t => `<option value="${Number(t.template_id)}">${esc(t.nama_template)}</option>`).join('');
    renderPenunjangAndBranching(d);
    renderLongitudinalRme(d);
    loadPenunjangCatalog();
    loadPolisDoktersMeta();

    diagArr = (d.diagnosa || []).map(x => ({ icd10_id: Number(x.icd10_id), kode_icd10: x.kode_icd10, nama_id: x.nama_id, is_im: SimrsAjax.toBool(x.is_im), jenis: x.jenis }));
    tindArr = (d.tindakan || []).map(x => ({ tarif_id: Number(x.tarif_id), nama_layanan: x.nama_layanan, qty: Number(x.qty), tarif_snapshot: x.tarif_snapshot }));
    bhpArr  = (d.bhp || []).map(x => ({ obat_bhp_id: Number(x.obat_bhp_id), nama_dagang: x.nama_dagang, qty: Number(x.qty), harga_snapshot: x.harga_snapshot }));
    rxArr   = [];
    renderLists();

    const locked = SimrsAjax.toBool(pd.is_locked);
    document.getElementById('btnSignRme').disabled = locked;
    document.querySelectorAll('#tab_soap input, #tab_soap textarea, #tab_soap select, #tab_soap button, #tab_tindakan input, #tab_tindakan select, #tab_tindakan button').forEach(el => {
        el.disabled = locked;
    });
    document.getElementById('docAddendumBox').style.display = locked ? 'block' : 'none';
    document.getElementById('docAddList').innerHTML = (d.addendums || []).map(a => `<div>• <strong>${esc(a.alasan_perubahan)}</strong>: ${esc(a.isi_addendum)}</div>`).join('');

    const as = d.asesmen || {};
    const nurseAdds = d.nurse_addendums || [];
    const alergiList = d.alergi || [];
    document.getElementById('nurseTtvBox').innerHTML = as.asesmen_id
        ? `<div class="alert alert-success">
            <div>TTV Perawat: TD ${esc(as.sistol)}/${esc(as.diastol)} | Nadi ${esc(as.nadi)} | Suhu ${esc(as.suhu)}°C | RR ${esc(as.rr)} | SpO2 ${esc(as.spo2)}% | IMT ${esc(as.imt || '-')} (${esc(as.status_ttv_keseluruhan)})</div>
            <div style="margin-top:4px;font-size:12.5px;"><strong>Keluhan Utama:</strong> ${esc(as.keluhan_utama || '-')} | <strong>Konfirmasi Alergi:</strong> ${esc(as.status_konfirmasi_alergi || '-')} ${alergiList.length ? '(' + alergiList.map(a => esc(a.deskripsi_alergen)).join(', ') + ')' : ''}</div>
            ${nurseAdds.length ? `<div style="margin-top:6px;padding-top:6px;border-top:1px solid rgba(21,128,61,.25);font-size:12px;"><strong>Addendum Perawat:</strong>${nurseAdds.map(na => `<div>• ${esc(na.alasan_perubahan)}: ${esc(na.isi_addendum)} <span style="color:#475569;">(${esc(na.created_at || '')})</span></div>`).join('')}</div>` : ''}
           </div>`
        : '<div class="alert alert-warning">Belum ada asesmen perawat.</div>';
    document.getElementById('visitHistoryBox').innerHTML = (d.riwayat || []).map(rv => `<div style="padding:6px 0;border-bottom:1px solid #e2e8f0;"><strong>${esc(rv.created_at)}</strong> | ${esc(rv.nama_poli)} (${esc(rv.nama_dokter)})<div>A: ${esc(rv.asesmen || '-')}</div></div>`).join('') || 'Belum ada riwayat.';

    document.getElementById('klarifikasiContainer').innerHTML = (d.reseps || []).map(ro => `
        <div style="padding:10px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:8px;">
            <div><strong>${esc(ro.no_resep)}</strong> (v${esc(ro.versi_ke)}) | <span class="badge badge-info">${esc(ro.status_order)}</span></div>
            ${(ro.klarifikasi || []).map(k => `<div style="margin-top:4px;color:#b91c1c;">[${esc(k.kategori)}] ${esc(k.pesan)} (${esc(k.status_tindak_lanjut)})</div>`).join('')}
            ${ro.status_order === 'KLARIFIKASI' ? `<div style="margin-top:8px;display:flex;gap:8px;"><button class="btn btn-primary btn-sm" onclick="startRevision(${Number(ro.resep_id)})">Buat Revisi v${Number(ro.versi_ke) + 1}</button><button class="btn btn-danger btn-sm" onclick="cancelResep(${Number(ro.resep_id)})">Batalkan Resep</button></div>` : ''}
        </div>
    `).join('') || 'Belum ada resep pada episode ini.';

    if (autoSaveTimer) clearInterval(autoSaveTimer);
    autoSaveTimer = setInterval(() => { if (curEpId && !locked) saveDraftNow(true); }, 15000);
};

function renderLists() {
    document.getElementById('diagList').innerHTML = diagArr.map((d, i) => `<span class="badge ${d.jenis === 'PRIMER' ? 'badge-info' : 'badge-muted'}" style="margin:3px;">${esc(d.jenis)}: ${esc(d.kode_icd10)} ${d.is_im ? '[IM]' : ''} - ${esc(d.nama_id)} <a href="#" onclick="diagArr.splice(${i},1);renderLists();return false;">×</a></span>`).join('');
    document.getElementById('tindakanList').innerHTML = tindArr.map((t, i) => `<div>• ${esc(t.nama_layanan)} x${t.qty} <a href="#" onclick="tindArr.splice(${i},1);renderLists();return false;">Hapus</a></div>`).join('');
    document.getElementById('bhpList').innerHTML = bhpArr.map((b, i) => `<div>• ${esc(b.nama_dagang)} x${b.qty} <a href="#" onclick="bhpArr.splice(${i},1);renderLists();return false;">Hapus</a></div>`).join('');
    document.getElementById('rxItemsList').innerHTML = rxArr.map((x, i) => `<div>• <strong>${esc(x.jenis_item === 'RACIKAN' ? `[RACIKAN ${x.metode_racik}] ${x.nama_racikan}` : x.nama_dagang)}</strong> - ${esc(x.signa_terstruktur)} (${x.durasi_hari} hr, Qty ${x.qty_diminta}) ${x.jenis_item === 'RACIKAN' ? `<small>(${(x.komposisi || []).map(k => esc(k.nama_dagang)).join(' + ')})</small>` : (x.is_fornas ? '<span class="badge badge-success">Fornas</span>' : '<span class="badge badge-warning">Non-Fornas</span>')} <a href="#" onclick="rxArr.splice(${i},1);renderLists();return false;">Hapus</a></div>`).join('');
}

const debouncedSearchIcd = SimrsAjax.debounce(async () => {
    try {
        const q = document.getElementById('icdSearchInput').value.trim();
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/icd10/search?q=${encodeURIComponent(q)}`, { cancelKey: 'icd10' });
        document.getElementById('icdSelect').innerHTML = (res.data || []).map(x => {
            const isIm = SimrsAjax.toBool(x.is_im);
            return `<option value="${x.icd10_id}" data-kode="${esc(x.kode_icd10)}" data-nama="${esc(x.nama_id)}" data-im="${isIm ? 1 : 0}">${esc(x.kode_icd10)} ${isIm ? '[IM]' : ''} - ${esc(x.nama_id)}</option>`;
        }).join('');
    } catch (e) { if (!SimrsAjax.isAbortError(e)) console.error(e); }
}, 150);

const debouncedSearchTarif = SimrsAjax.debounce(async () => {
    try {
        const q = document.getElementById('tarifSearchInput').value.trim();
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/tarif/search?kategori=TINDAKAN&q=${encodeURIComponent(q)}`, { cancelKey: 'tarif' });
        document.getElementById('tarifSelect').innerHTML = (res.data || []).map(x => `<option value="${x.tarif_id}" data-nama="${esc(x.nama_layanan)}">${esc(x.nama_layanan)} (Rp ${Number(x.tarif_total).toLocaleString('id-ID')})</option>`).join('');
    } catch (e) { if (!SimrsAjax.isAbortError(e)) console.error(e); }
}, 150);

const debouncedSearchBhp = SimrsAjax.debounce(async () => {
    try {
        const q = document.getElementById('bhpSearchInput').value.trim();
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/obat/search?kategori=BHP&q=${encodeURIComponent(q)}`, { cancelKey: 'bhp' });
        document.getElementById('bhpSelect').innerHTML = (res.data || []).map(x => `<option value="${x.obat_id}" data-nama="${esc(x.nama_dagang)}">${esc(x.nama_dagang)} (Rp ${Number(x.harga_jual).toLocaleString('id-ID')})</option>`).join('');
    } catch (e) { if (!SimrsAjax.isAbortError(e)) console.error(e); }
}, 150);

const debouncedSearchObat = SimrsAjax.debounce(async () => {
    try {
        const q = document.getElementById('obatSearchInput').value.trim();
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/obat/search?kategori=OBAT&q=${encodeURIComponent(q)}`, { cancelKey: 'obat' });
        document.getElementById('obatSelect').innerHTML = (res.data || []).map(x => {
            const isFornas = SimrsAjax.toBool(x.is_fornas);
            return `<option value="${x.obat_id}" data-nama="${esc(x.nama_dagang)}" data-fornas="${isFornas ? 1 : 0}">${esc(x.nama_dagang)} (${esc(x.kekuatan || '')})</option>`;
        }).join('');
    } catch (e) { if (!SimrsAjax.isAbortError(e)) console.error(e); }
}, 150);

window.addDiag = () => {
    const s = document.getElementById('icdSelect'), o = s.options[s.selectedIndex];
    if (!o || !o.value) return;
    diagArr.push({ icd10_id: Number(o.value), kode_icd10: o.dataset.kode, nama_id: o.dataset.nama, is_im: o.dataset.im === '1', jenis: document.getElementById('icdJenis').value });
    renderLists();
};
window.addTindakan = () => {
    const s = document.getElementById('tarifSelect'), o = s.options[s.selectedIndex];
    if (!o || !o.value) return;
    tindArr.push({ tarif_id: Number(o.value), nama_layanan: o.dataset.nama, qty: Number(document.getElementById('tarifQty').value || 1) });
    renderLists();
};
window.addBhp = () => {
    const s = document.getElementById('bhpSelect'), o = s.options[s.selectedIndex];
    if (!o || !o.value) return;
    bhpArr.push({ obat_bhp_id: Number(o.value), nama_dagang: o.dataset.nama, qty: Number(document.getElementById('bhpQty').value || 1) });
    renderLists();
};
window.toggleRacikanBox = () => {
    const isRacik = document.getElementById('rxJenisItem').value === 'RACIKAN';
    document.getElementById('racikMetaWrap').style.display = isRacik ? 'block' : 'none';
    document.getElementById('racikanCompBox').style.display = isRacik ? 'block' : 'none';
};
window.addRacikIngredient = () => {
    const s = document.getElementById('obatSelect'), o = s.options[s.selectedIndex];
    if (!o || !o.value) return SimrsAdmin.toast('Pilih bahan obat terlebih dahulu.', 'error');
    const dosis = Number(document.getElementById('rxDosis').value || 0);
    const jml = Math.max(1, Number(document.getElementById('rxQty').value || 1));
    racikDraftComp.push({ obat_id: Number(o.value), nama_dagang: o.dataset.nama, dosis_per_bungkus_mg: dosis, total_qty_obat: jml });
    document.getElementById('racikCompList').innerHTML = racikDraftComp.map((k, i) => `<span class="badge badge-info" style="margin:2px;">${esc(k.nama_dagang)} (${k.dosis_per_bungkus_mg}mg) <a href="#" style="color:#fff;" onclick="racikDraftComp.splice(${i},1);this.parentNode.remove();return false;">×</a></span>`).join('');
};
window.addRxItem = () => {
    const jenis = document.getElementById('rxJenisItem').value;
    if (jenis === 'RACIKAN') {
        if (!racikDraftComp.length) return SimrsAdmin.toast('Tambahkan minimal 1 bahan baku racikan.', 'error');
        const qty = Math.max(1, Number(document.getElementById('rxQty').value || 1));
        rxArr.push({
            jenis_item: 'RACIKAN',
            nama_racikan: document.getElementById('rxNamaRacikan').value || 'Racikan',
            metode_racik: document.getElementById('rxMetodeRacik').value || 'PUYER',
            jumlah_bungkus: qty,
            obat_id: racikDraftComp[0].obat_id,
            nama_dagang: racikDraftComp[0].nama_dagang,
            is_fornas: true,
            dosis_per_pakai_mg: racikDraftComp[0].dosis_per_bungkus_mg,
            frekuensi_per_hari: Number(document.getElementById('rxFrek').value || 1),
            signa_terstruktur: document.getElementById('rxSigna').value,
            durasi_hari: Number(document.getElementById('rxDurasi').value || 1),
            qty_diminta: qty,
            komposisi: [...racikDraftComp],
        });
        racikDraftComp = [];
        document.getElementById('racikCompList').innerHTML = '';
        renderLists();
        return;
    }
    const s = document.getElementById('obatSelect'), o = s.options[s.selectedIndex];
    if (!o || !o.value) return;
    rxArr.push({
        jenis_item: 'NON_RACIKAN',
        obat_id: Number(o.value), nama_dagang: o.dataset.nama, is_fornas: o.dataset.fornas === '1',
        dosis_per_pakai_mg: Number(document.getElementById('rxDosis').value || 0),
        frekuensi_per_hari: Number(document.getElementById('rxFrek').value || 1),
        signa_terstruktur: document.getElementById('rxSigna').value,
        durasi_hari: Number(document.getElementById('rxDurasi').value || 1),
        qty_diminta: Number(document.getElementById('rxQty').value || 1),
    });
    renderLists();
};

window.saveDraftNow = async (silent = false) => {
    if (!curEpId) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/draft`, {
            method: 'POST',
            body: {
                subjektif: document.getElementById('soapS').value,
                objektif: document.getElementById('soapO').value,
                status_lokalis: document.getElementById('soapLokalis').value,
                asesmen: document.getElementById('soapA').value,
                plan: document.getElementById('soapP').value,
                diagnosa: diagArr, tindakan: tindArr, bhp: bhpArr,
            }
        });
        document.getElementById('autoSaveBadge').textContent = `Tersimpan ${new Date().toTimeString().slice(0,8)}`;
        if (!silent) SimrsAdmin.toast(res.message);
    } catch (e) { if (!silent) SimrsAdmin.toast(e.message, 'error'); }
};

window.finishService = async () => {
    await saveDraftNow(true);
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/finish`, {
            method: 'POST',
            body: { konfirmasi_hasil_baca_nanti: !!document.getElementById('chkBacaNanti')?.checked }
        });
        SimrsAdmin.toast(res.message);
        loadQueue();
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.signAndLockRme = async () => {
    await saveDraftNow(true);
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/sign`, { method: 'POST', body: {} });
        SimrsAdmin.toast(res.message);
        loadQueue();
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.submitDocAddendum = async () => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/addendum`, {
        method: 'POST',
        body: { alasan_perubahan: document.getElementById('docAddAlasan').value, isi_addendum: document.getElementById('docAddIsi').value }
    });
    SimrsAdmin.toast(res.message);
    openEpisode(curEpId);
};

window.checkCdssPreview = async () => {
    if (!curEpId || rxArr.length === 0) return SimrsAdmin.toast('Tambahkan item obat dahulu.', 'error');
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/cdss`, { method: 'POST', body: { items: rxArr } });
    renderCdssModal(res.data);
};
window.submitPrescription = window.checkCdssPreview;

function renderCdssModal(cdss) {
    let html = '';
    (cdss.alerts || []).forEach(a => {
        const isHard = a.tingkat === 'HARD_STOP';
        const style = isHard ? 'margin-bottom:8px;' : 'background:#fffbeb;border:1px solid #fde68a;color:#92400e;margin-bottom:8px;';
        html += `<div class="alert ${isHard ? 'alert-danger' : 'alert-warning'}" style="${style}"><strong>[${esc(a.tingkat)}] ${esc(a.jenis)}:</strong> ${esc(a.pesan)}</div>`;
    });
    (cdss.unchecked || []).forEach(u => {
        const cleanMsg = String(u.pesan || '').replace(/^TIDAK DIPERIKSA\s*-\s*Data Master KFT Belum Tersedia\s*:?\s*/i, '').trim();
        html += `<div class="alert alert-warning" style="background:#fef08a;color:#854d0e;border:1px solid #eab308;margin-bottom:8px;display:flex;align-items:flex-start;gap:8px;"><svg class="ui-icon" style="margin-top:2px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><span><strong>TIDAK DIPERIKSA - Data Master KFT Belum Tersedia:</strong> ${esc(cleanMsg || u.pesan)}</span></div>`;
    });
    if (cdss.is_clean_safe) {
        html = '<div class="alert alert-success" style="display:flex;align-items:center;gap:8px;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg><span>Seluruh 5 lapis CDSS terpenuhi tanpa peringatan dan data master KFT lengkap.</span></div>';
    }
    document.getElementById('cdssResultBody').innerHTML = html;
    document.getElementById('cdssOverrideBox').style.display = cdss.has_hard_stop ? 'block' : 'none';
    document.getElementById('cdssModal').classList.add('open');
}

window.confirmSendPrescription = async () => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/resep`, {
            method: 'POST',
            body: {
                items: rxArr,
                is_kronis_prb: !!document.getElementById('rxKronisPrb')?.checked,
                parent_resep_id: curParentResepId,
                alasan_override: document.getElementById('cdssOverrideReason').value
            }
        });
        SimrsAdmin.toast(res.message);
        document.getElementById('cdssModal').classList.remove('open');
        rxArr = []; curParentResepId = null;
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.applySoapTemplate = () => {
    const id = Number(document.getElementById('soapTemplateSelect').value || 0);
    const t = docTemplatesCache.find(x => Number(x.template_id) === id);
    if (!t) return;
    document.getElementById('soapS').value = t.subjective_tpl || '';
    document.getElementById('soapO').value = t.objective_tpl || '';
    document.getElementById('soapLokalis').value = t.status_lokalis_tpl || '';
    document.getElementById('soapA').value = t.assessment_tpl || '';
    document.getElementById('soapP').value = t.plan_tpl || '';
    SimrsAdmin.toast(`Template "${t.nama_template}" diterapkan.`);
};

window.saveCurrentAsTemplate = async () => {
    const nama = prompt('Nama Template SOAP Cepat:');
    if (!nama) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/templates`, {
            method: 'POST',
            body: {
                nama_template: nama,
                subjective_tpl: document.getElementById('soapS').value,
                objective_tpl: document.getElementById('soapO').value,
                status_lokalis_tpl: document.getElementById('soapLokalis').value,
                assessment_tpl: document.getElementById('soapA').value,
                plan_tpl: document.getElementById('soapP').value,
            }
        });
        SimrsAdmin.toast(res.message);
        if (curEpId) openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

let metaLoaded = false;
async function loadPolisDoktersMeta() {
    if (metaLoaded) return;
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/meta/polis-dokters`);
    const d = res.data || {};
    document.getElementById('konPoli').innerHTML = (d.polis || []).map(p => `<option value="${Number(p.id)}">${esc(p.nama_poli)}</option>`).join('');
    document.getElementById('konDokter').innerHTML = (d.dokters || []).map(p => `<option value="${Number(p.id)}">${esc(p.nama_dokter)}</option>`).join('');
    metaLoaded = true;
}

window.loadPenunjangCatalog = async () => {
    const unit = document.getElementById('pnjUnit').value;
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/penunjang/catalog?unit=${encodeURIComponent(unit)}`);
    document.getElementById('pnjCatalogBox').innerHTML = (res.data || []).map(c =>
        `<label style="display:flex;gap:6px;align-items:center;font-size:12.5px;"><input type="checkbox" class="pnj-chk" value="${Number(c.pemeriksaan_id)}"> ${esc(c.kode_pemeriksaan)} - ${esc(c.nama_pemeriksaan)}</label>`
    ).join('') || '<span style="color:#64748b;">Tidak ada item.</span>';
};

window.submitPenunjangOrder = async () => {
    const ids = Array.from(document.querySelectorAll('.pnj-chk:checked')).map(el => Number(el.value));
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/penunjang`, {
            method: 'POST',
            body: {
                unit_penunjang: document.getElementById('pnjUnit').value,
                prioritas: document.getElementById('pnjPrio').value,
                indikasi_klinis: document.getElementById('pnjIndikasi').value,
                pemeriksaan_ids: ids,
            }
        });
        SimrsAdmin.toast(res.message);
        loadQueue();
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.submitKonsul = async () => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/konsul`, {
            method: 'POST',
            body: {
                poli_tujuan_id: Number(document.getElementById('konPoli').value),
                dokter_tujuan_id: Number(document.getElementById('konDokter').value),
                alasan_konsul: document.getElementById('konAlasan').value,
            }
        });
        SimrsAdmin.toast(res.message);
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.answerKonsul = async (konsulId) => {
    const jwb = prompt('Tuliskan jawaban konsul internal:');
    if (!jwb) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/konsul/${konsulId}/answer`, {
            method: 'POST',
            body: { jawaban_konsul: jwb }
        });
        SimrsAdmin.toast(res.message);
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.submitSpri = async () => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/spri`, {
            method: 'POST',
            body: {
                kode_icd10_masuk: document.getElementById('spriIcd').value,
                ruang_target: document.getElementById('spriRuang').value,
                rencana_tgl_masuk: document.getElementById('spriTgl').value,
                indikasi_rawat: document.getElementById('spriIndikasi').value,
            }
        });
        SimrsAdmin.toast(res.message);
        loadQueue();
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

window.submitSkdp = async () => {
    try {
        const res = await SimrsAdmin.apiRequest(`${BASE_API}/episodes/${curEpId}/skdp`, {
            method: 'POST',
            body: {
                tgl_rencana_kontrol: document.getElementById('skdpTgl').value,
                alasan_kontrol: document.getElementById('skdpAlasan').value,
                rencana_tindak_lanjut: document.getElementById('skdpRtl').value,
            }
        });
        SimrsAdmin.toast(res.message);
        openEpisode(curEpId);
    } catch (e) { SimrsAdmin.toast(e.message, 'error'); }
};

function renderPenunjangAndBranching(d) {
    document.getElementById('pnjOrdersList').innerHTML = (d.penunjang_orders || []).map(po => `
        <div style="padding:8px;border:1px solid #cbd5e1;border-radius:6px;margin-bottom:6px;">
            <strong>${esc(po.no_order)}</strong> (${esc(po.unit_penunjang)} - ${esc(po.prioritas)}) | <span class="badge ${po.status_order === 'TERVALIDASI' ? 'badge-success' : 'badge-warning'}">${esc(po.status_order)}</span>
            ${(po.items || []).map(it => `<div>• ${esc(it.nama_pemeriksaan)}: <strong>${esc(it.hasil_nilai || 'Menunggu')}</strong> ${esc(it.flag_abnormal || '')} ${it.kesan_expertise ? `(${esc(it.kesan_expertise)})` : ''}</div>`).join('')}
        </div>
    `).join('') || '<span style="color:#64748b;">Belum ada order penunjang pada episode ini.</span>';

    const kSent = (d.konsul?.sent || []).map(k => `<div>• [Keluar ke ${esc(k.poli_tujuan_nama)}] ${esc(k.alasan_konsul)} — <strong>${esc(k.status_konsul)}</strong> ${k.jawaban_konsul ? `| Jawaban: ${esc(k.jawaban_konsul)}` : ''}</div>`).join('');
    const kIn = (d.konsul?.incoming || []).map(k => `<div>• [Masuk dari ${esc(k.poli_asal_nama)}] ${esc(k.alasan_konsul)} — <strong>${esc(k.status_konsul)}</strong> ${k.status_konsul === 'MENUNGGU' ? `<button type="button" class="btn btn-primary btn-sm" onclick="answerKonsul(${Number(k.konsul_id)})">Jawab Konsul</button>` : `| Jawaban: ${esc(k.jawaban_konsul || '')}`}</div>`).join('');
    document.getElementById('konsulListBox').innerHTML = (kSent + kIn) || '<span style="color:#64748b;">Belum ada konsul internal.</span>';

    const spri = d.spri || null;
    document.getElementById('spriStatusBox').innerHTML = spri
        ? `<div class="alert alert-warning" style="margin:0;">SPRI <strong>${esc(spri.no_spri_lokal)}</strong> | Ruang: ${esc(spri.ruang_target)} | TPPRI: <strong>${esc(spri.status_tppri)}</strong> | <a href="<?= base_url('cetak/spri') ?>/${Number(spri.spri_id)}" target="_blank">Cetak A5</a></div>`
        : '<span style="color:#64748b;">Belum ada SPRI diterbitkan.</span>';

    document.getElementById('skdpListBox').innerHTML = (d.skdp || []).map(s =>
        `<div>• <strong>${esc(s.no_skdp_lokal)}</strong> | Kontrol: ${esc(s.tgl_rencana_kontrol)} (${esc(s.nama_poli)}) | <a href="<?= base_url('cetak/skdp') ?>/${Number(s.skdp_id)}" target="_blank">Cetak A5</a></div>`
    ).join('') || '<span style="color:#64748b;">Belum ada SKDP diterbitkan.</span>';
}

const docTtvCopyMap = new Map();
function renderLongitudinalRme(d) {
    docTtvCopyMap.clear();
    document.getElementById('longTtvBox').innerHTML = (d.longitudinal_ttv || []).map((t, idx) => {
        const key = Number(t.ttv_id || (idx + 1));
        if (t.copy_text) docTtvCopyMap.set(key, String(t.copy_text));
        const extra = t.posisi_td
            ? ` (${esc(t.posisi_td)}), RR ${esc(t.rr_per_menit ?? '-')}, GCS ${esc(t.gcs_total ?? '-')}, AVPU ${esc(t.kesadaran_avpu ?? '-')}`
            : '';
        const copyBtn = t.copy_text
            ? ` <button type="button" class="btn btn-outline btn-sm" style="font-size:10.5px;padding:2px 7px;margin-left:6px;" onclick="window.SimrsTtvSync && window.SimrsTtvSync.copyRecordText(docTtvCopyMap.get(${key}) || '', this)">Salin</button>`
            : '';
        return `<div style="padding:4px 0;border-bottom:1px dashed #e2e8f0;display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;"><span>${esc(t.created_at)} (${esc(t.nama_poli)}): TD ${esc(t.sistol)}/${esc(t.diastol)}${extra}, Nadi ${esc(t.nadi)}, Suhu ${esc(t.suhu)}°C, SpO2 ${esc(t.spo2)}%, IMT ${esc(t.imt || '-')}</span>${copyBtn}</div>`;
    }).join('') || 'Belum ada tren TTV.';
    document.getElementById('longPenunjangBox').innerHTML = (d.longitudinal_penunjang || []).map(p =>
        `<div style="padding:3px 0;border-bottom:1px dashed #e2e8f0;">[${esc(p.unit_penunjang)}] <strong>${esc(p.nama_pemeriksaan)}</strong>: ${esc(p.hasil_nilai)} (${esc(p.flag_abnormal)})</div>`
    ).join('') || 'Belum ada hasil penunjang tervalidasi.';
    document.getElementById('longObatBox').innerHTML = (d.longitudinal_obat || []).map(o =>
        `<div style="padding:3px 0;border-bottom:1px dashed #e2e8f0;">${esc(o.no_resep)}: <strong>${esc(o.jenis_item === 'RACIKAN' ? (o.nama_racikan || 'Racikan') : o.nama_dagang)}</strong> — ${esc(o.signa_terstruktur)} ${SimrsAjax.toBool(o.is_kronis_prb) ? '<span class="badge badge-info">Kronis PRB</span>' : ''}</div>`
    ).join('') || 'Belum ada riwayat obat.';
}

window.startRevision = (resepId) => {
    curParentResepId = resepId;
    switchDocTab('resep');
    SimrsAdmin.toast('Mode Revisi Resep aktif: susun item pengganti lalu kirim resep (v+1).');
};
window.cancelResep = async (resepId) => {
    const res = await SimrsAdmin.apiRequest(`${BASE_API}/resep/${resepId}/cancel`, { method: 'POST', body: {} });
    SimrsAdmin.toast(res.message);
    openEpisode(curEpId);
};

loadQueue();
</script>
<?= $this->endSection() ?>
