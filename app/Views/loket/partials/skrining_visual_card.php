<style>
.sv-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 16px;
    flex-wrap: wrap;
}
.sv-card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--text-main, #1e293b);
    letter-spacing: -0.01em;
}
.sv-target-meta {
    font-size: 11.5px;
    color: #0f766e;
    margin-top: 4px;
    font-weight: 600;
}
.sv-checklist {
    display: flex;
    flex-direction: column;
    gap: 14px;
    margin: 4px 0 18px;
}
.sv-check-row {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    cursor: pointer;
    user-select: none;
    padding: 2px 0;
}
.sv-check-input {
    appearance: none;
    -webkit-appearance: none;
    position: relative;
    flex-shrink: 0;
    width: 21px;
    height: 21px;
    margin: 1px 0 0;
    border: 1.6px solid #334155;
    border-radius: 2px;
    background: #ffffff;
    cursor: pointer;
    transition: border-color 0.14s ease, background-color 0.14s ease, box-shadow 0.14s ease;
}
.sv-check-row:hover .sv-check-input {
    border-color: #0f172a;
    background: #f8fafc;
}
.sv-check-input:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(30, 136, 229, 0.22);
}
.sv-check-input:checked {
    background: #1e293b;
    border-color: #1e293b;
}
.sv-check-input[data-tone="danger"]:checked {
    background: #dc2626;
    border-color: #dc2626;
}
.sv-check-input[data-tone="warning"]:checked {
    background: #d97706;
    border-color: #d97706;
}
.sv-check-input[data-tone="success"]:checked {
    background: #16a34a;
    border-color: #16a34a;
}
.sv-check-input:checked::after {
    content: "";
    position: absolute;
    left: 6px;
    top: 2px;
    width: 5px;
    height: 10px;
    border: solid #ffffff;
    border-width: 0 2px 2px 0;
    transform: rotate(45deg);
}
.sv-check-text {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}
.sv-check-label {
    font-size: 14.5px;
    font-weight: 500;
    line-height: 1.35;
    color: #1e293b;
    letter-spacing: -0.005em;
}
.sv-check-row:has(.sv-check-input:checked) .sv-check-label {
    font-weight: 600;
    color: #0f172a;
}
.sv-check-hint {
    font-size: 12px;
    line-height: 1.4;
    color: #64748b;
}
.sv-footer {
    border-top: 1px solid var(--border, #e2e8f0);
    padding-top: 14px;
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
</style>

<div class="card" id="boxSkriningVisual">
    <div class="sv-card-header">
        <div>
            <h3 class="sv-card-title">Skrining Cepat</h3>
            <div id="svTargetMeta" class="sv-target-meta"></div>
        </div>
    </div>

    <input type="hidden" id="svRegistrasiId" value="">

    <div class="sv-checklist">
        <label class="sv-check-row" for="svGawat">
            <input type="checkbox" class="sv-check-input" data-tone="danger" id="svGawat">
            <span class="sv-check-text">
                <span class="sv-check-label">Tanda gawat darurat</span>
                <span class="sv-check-hint">Nyeri dada hebat, sesak berat, perdarahan aktif, penurunan kesadaran</span>
            </span>
        </label>

        <label class="sv-check-row" for="svInfeksi">
            <input type="checkbox" class="sv-check-input" data-tone="warning" id="svInfeksi">
            <span class="sv-check-text">
                <span class="sv-check-label">Risiko infeksi atau gejala menular (PPI)</span>
                <span class="sv-check-hint">Demam tinggi, batuk aktif, atau ruam kulit menular (wajib masker)</span>
            </span>
        </label>

        <label class="sv-check-row" for="svLemah">
            <input type="checkbox" class="sv-check-input" data-tone="warning" id="svLemah">
            <span class="sv-check-text">
                <span class="sv-check-label">Tampak lemah atau risiko jatuh</span>
                <span class="sv-check-hint">Lansia lemah, sulit berjalan, butuh kursi roda atau prioritas</span>
            </span>
        </label>

        <label class="sv-check-row" for="svLuka">
            <input type="checkbox" class="sv-check-input" data-tone="warning" id="svLuka">
            <span class="sv-check-text">
                <span class="sv-check-label">Luka atau trauma ringan</span>
                <span class="sv-check-hint">Luka lecet, keseleo, atau pasca jatuh ringan (non-gawat)</span>
            </span>
        </label>

        <label class="sv-check-row" for="svNormal">
            <input type="checkbox" class="sv-check-input" data-tone="success" id="svNormal">
            <span class="sv-check-text">
                <span class="sv-check-label">Normal</span>
                <span class="sv-check-hint">Kondisi stabil, tidak ada tanda gawat, infeksi, atau risiko jatuh</span>
            </span>
        </label>
    </div>

    <div class="sv-footer">
        <input type="text" id="svCatatan" class="input" maxlength="255"
               placeholder="Catatan visual singkat (opsional, mis. sudah diberi masker)"
               style="flex:1;min-width:180px;">
        <button type="button" id="btnSimpanSkrining" class="btn btn-primary btn-sm" style="min-height:38px;padding:0 16px;">
            Simpan Skrining
        </button>
    </div>
    <div id="svFeedback" style="margin-top:8px;font-size:12.5px;display:none;line-height:1.45;"></div>

    <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border, #e2e8f0);">
        <h4 style="margin:0 0 8px;font-size:14px;font-weight:700;color:#0f172a;">Indikasi Awal Kunjungan (Sinkron ke Perawat &amp; Riwayat TTV)</h4>
        <div class="form-grid" style="gap:10px;">
            <div class="form-field full" style="margin-bottom:0;">
                <label for="indKeluhanAwal">Indikasi / Keluhan Awal</label>
                <input type="text" id="indKeluhanAwal" class="input" maxlength="255" placeholder="Misal: Demam 3 hari, nyeri perut kanan bawah, kontrol hipertensi">
            </div>
            <div class="form-field" style="margin-bottom:0;">
                <label for="indKategori">Kategori Indikasi</label>
                <select id="indKategori" class="select">
                    <option value="REGULER">Reguler</option>
                    <option value="GAWAT_DARURAT">Gawat Darurat</option>
                    <option value="IBU_HAMIL">Ibu Hamil</option>
                    <option value="PENYAKIT_MENULAR">Penyakit Menular</option>
                    <option value="LANSIA_KURSI_RODA">Lansia / Kursi Roda</option>
                    <option value="NYERI_HEBAT">Nyeri Hebat</option>
                </select>
            </div>
            <div class="form-field" style="margin-bottom:0;">
                <label for="indKondisiDatang">Kondisi Datang</label>
                <select id="indKondisiDatang" class="select">
                    <option value="JALAN_SENDIRI">Jalan Sendiri</option>
                    <option value="KURSI_RODA">Kursi Roda</option>
                    <option value="BRANKAR">Brankar</option>
                    <option value="DIGENDONG">Digendong</option>
                </select>
            </div>
            <div class="form-field full" style="margin-bottom:0;">
                <label for="indCatatanAdmisi">Catatan Tambahan Admisi (Opsional)</label>
                <input type="text" id="indCatatanAdmisi" class="input" maxlength="255" placeholder="Misal: Diantar keluarga, perlu bantuan naik kursi roda">
            </div>
        </div>
        <div style="margin-top:10px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" id="btnSimpanIndikasi" class="btn btn-primary btn-sm" style="min-height:36px;padding:0 14px;">
                Simpan Indikasi
            </button>
            <span id="indFeedback" style="font-size:12px;display:none;"></span>
        </div>
    </div>
</div>
