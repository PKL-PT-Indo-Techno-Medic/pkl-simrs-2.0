<style>
.sv-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 14px;
    flex-wrap: wrap;
}
.sv-card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: var(--simrs-ink, #0E2425);
    letter-spacing: -0.015em;
}
.sv-target-meta {
    font-size: 12px;
    color: var(--simrs-teal, #227C76);
    margin-top: 4px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
.sv-checklist {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    margin: 4px 0 16px;
}
@media (max-width: 640px) {
    .sv-checklist {
        grid-template-columns: minmax(0, 1fr);
    }
}
.sv-check-row {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    cursor: pointer;
    user-select: none;
    padding: 12px 14px;
    border-radius: 14px;
    border: 1px solid var(--simrs-border, #E2EFEF);
    background: var(--simrs-surface-soft, #F2F8F7);
    transition: border-color 140ms ease, background-color 140ms ease;
}
.sv-check-row.sv-span-2 {
    grid-column: 1 / -1;
}
.sv-check-row[data-card-tone="danger"] {
    background: var(--simrs-danger-bg, #FEF2F2);
    border-color: var(--simrs-danger-bd, #FCA5A5);
}
.sv-check-row[data-card-tone="warning"] {
    background: var(--simrs-warning-bg, #FFFBEB);
    border-color: var(--simrs-warning-bd, #FCD34D);
}
.sv-check-row[data-card-tone="success"] {
    background: var(--simrs-success-bg, #E6F7F1);
    border-color: var(--simrs-success-bd, #A7E3CE);
}
.sv-check-input {
    appearance: none;
    -webkit-appearance: none;
    position: relative;
    flex-shrink: 0;
    width: 20px;
    height: 20px;
    margin: 2px 0 0;
    border: 1.75px solid var(--simrs-body, #3D5455);
    border-radius: 6px;
    background: #FFFFFF;
    cursor: pointer;
    transition: border-color 140ms ease, background-color 140ms ease;
}
.sv-check-input:focus-visible {
    outline: 2px solid var(--simrs-blue, #1E88E5);
    outline-offset: 2px;
    box-shadow: none;
}
.sv-check-input:checked {
    background: var(--simrs-pine, #0B3536);
    border-color: var(--simrs-pine, #0B3536);
}
.sv-check-input[data-tone="danger"]:checked {
    background: var(--simrs-danger-solid, #DC2626);
    border-color: var(--simrs-danger-solid, #DC2626);
}
.sv-check-input[data-tone="warning"]:checked {
    background: #B45309;
    border-color: #B45309;
}
.sv-check-input[data-tone="success"]:checked {
    background: #0F5C47;
    border-color: #0F5C47;
}
.sv-check-input:checked::after {
    content: "";
    position: absolute;
    left: 6px;
    top: 2px;
    width: 5px;
    height: 10px;
    border: solid #FFFFFF;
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
    font-size: 13.5px;
    font-weight: 600;
    line-height: 1.3;
    color: var(--simrs-ink, #0E2425);
}
.sv-check-row[data-card-tone="danger"] .sv-check-label {
    color: var(--simrs-danger-tx, #991B1B);
}
.sv-check-row[data-card-tone="warning"] .sv-check-label {
    color: var(--simrs-warning-tx, #92400E);
}
.sv-check-row[data-card-tone="success"] .sv-check-label {
    color: var(--simrs-success-tx, #0F5C47);
}
.sv-check-hint {
    font-size: 11.5px;
    line-height: 1.38;
    color: var(--simrs-muted-aa, #4F6868);
}
.sv-footer {
    border-top: 1px solid var(--simrs-border, #E2EFEF);
    padding-top: 14px;
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
</style>

<div class="card" id="boxSkriningVisual" style="border-radius:18px;">
    <div class="sv-card-header">
        <div>
            <h3 class="sv-card-title">Skrining Visual &amp; PPI</h3>
            <div id="svTargetMeta" class="sv-target-meta"></div>
        </div>
    </div>

    <input type="hidden" id="svRegistrasiId" value="">

    <div class="sv-checklist">
        <label class="sv-check-row" data-card-tone="danger" for="svGawat">
            <input type="checkbox" class="sv-check-input" data-tone="danger" id="svGawat">
            <span class="sv-check-text">
                <span class="sv-check-label">Gawat Darurat</span>
                <span class="sv-check-hint">Nyeri dada, sesak berat, perdarahan aktif, penurunan kesadaran</span>
            </span>
        </label>

        <label class="sv-check-row" data-card-tone="warning" for="svInfeksi">
            <input type="checkbox" class="sv-check-input" data-tone="warning" id="svInfeksi">
            <span class="sv-check-text">
                <span class="sv-check-label">Risiko Infeksi (PPI)</span>
                <span class="sv-check-hint">Demam tinggi, batuk aktif, atau ruam menular (wajib masker)</span>
            </span>
        </label>

        <label class="sv-check-row" for="svLemah">
            <input type="checkbox" class="sv-check-input" data-tone="warning" id="svLemah">
            <span class="sv-check-text">
                <span class="sv-check-label">Lemah / Risiko Jatuh</span>
                <span class="sv-check-hint">Lansia lemah, sulit berjalan, butuh kursi roda / prioritas</span>
            </span>
        </label>

        <label class="sv-check-row" for="svLuka">
            <input type="checkbox" class="sv-check-input" data-tone="warning" id="svLuka">
            <span class="sv-check-text">
                <span class="sv-check-label">Luka / Trauma Ringan</span>
                <span class="sv-check-hint">Lecet, keseleo, atau pasca jatuh ringan (non-gawat)</span>
            </span>
        </label>

        <label class="sv-check-row sv-span-2" data-card-tone="success" for="svNormal">
            <input type="checkbox" class="sv-check-input" data-tone="success" id="svNormal">
            <span class="sv-check-text">
                <span class="sv-check-label">Normal / Stabil</span>
                <span class="sv-check-hint">Tidak ada tanda gawat darurat, infeksi menular, maupun risiko jatuh</span>
            </span>
        </label>
    </div>

    <div class="sv-footer">
        <input type="text" id="svCatatan" class="input" maxlength="255"
               placeholder="Catatan visual singkat (opsional, mis. sudah diberi masker)"
               style="flex:1;min-width:180px;">
        <button type="button" id="btnSimpanSkrining" class="btn btn-primary" style="min-height:40px;padding:0 18px;">
            Simpan Skrining
        </button>
    </div>
    <div id="svFeedback" style="margin-top:8px;font-size:12.5px;display:none;line-height:1.45;"></div>
</div>
