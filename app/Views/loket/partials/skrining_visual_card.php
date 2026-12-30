<div id="boxSkriningVisual" style="border:1px solid #cbd5e1;border-radius:10px;padding:14px;background:#f8fafc;margin-top:14px;">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px;flex-wrap:wrap;">
        <div>
            <strong style="font-size:14px;color:#0f172a;">Skrining Visual &amp; Risiko Cepat (Non-Klinis)</strong>
            <div style="font-size:12px;color:#475569;">Observasi &lt; 10 detik untuk prioritas antrean perawat &amp; isolasi PPI (bukan TTV/SOAP)</div>
            <div id="svTargetMeta" style="font-size:11.5px;color:#0f766e;margin-top:2px;font-weight:600;"></div>
        </div>
        <span id="svBadge" style="padding:4px 10px;border-radius:999px;font-size:11.5px;font-weight:700;background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">HIJAU - Reguler</span>
    </div>

    <input type="hidden" id="svRegistrasiId" value="">

    <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:10px;">
        <label style="display:flex;gap:8px;align-items:flex-start;padding:9px 10px;border:1px solid #fecaca;background:#fef2f2;border-radius:8px;cursor:pointer;">
            <input type="checkbox" id="svGawat" style="margin-top:3px;">
            <span style="font-size:12.5px;color:#991b1b;"><strong>Tanda Gawat Darurat</strong><br>Nyeri dada hebat, sesak berat, perdarahan aktif, penurunan kesadaran</span>
        </label>
        <label style="display:flex;gap:8px;align-items:flex-start;padding:9px 10px;border:1px solid #fde68a;background:#fffbeb;border-radius:8px;cursor:pointer;">
            <input type="checkbox" id="svInfeksi" style="margin-top:3px;">
            <span style="font-size:12.5px;color:#92400e;"><strong>Risiko Infeksi (PPI)</strong><br>Demam tinggi, batuk aktif, atau ruam kulit menular (wajib masker)</span>
        </label>
        <label style="display:flex;gap:8px;align-items:flex-start;padding:9px 10px;border:1px solid #cbd5e1;background:#ffffff;border-radius:8px;cursor:pointer;">
            <input type="checkbox" id="svLemah" style="margin-top:3px;">
            <span style="font-size:12.5px;color:#334155;"><strong>Tampak Lemah / Risiko Jatuh</strong><br>Lansia lemah, sulit berjalan, butuh kursi roda / prioritas</span>
        </label>
        <label style="display:flex;gap:8px;align-items:flex-start;padding:9px 10px;border:1px solid #cbd5e1;background:#ffffff;border-radius:8px;cursor:pointer;">
            <input type="checkbox" id="svLuka" style="margin-top:3px;">
            <span style="font-size:12.5px;color:#334155;"><strong>Luka / Trauma Ringan</strong><br>Luka lecet, keseleo, atau pasca jatuh ringan (non-gawat)</span>
        </label>
    </div>

    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <input type="text" id="svCatatan" class="input" maxlength="255"
               placeholder="Catatan visual singkat (opsional, mis. sudah diberi masker / pakai kursi roda)"
               style="flex:1;min-width:200px;">
        <button type="button" id="btnSimpanSkrining" class="btn btn-primary btn-sm" style="min-height:38px;padding:0 14px;">
            Simpan Skrining
        </button>
    </div>
    <div id="svFeedback" style="margin-top:8px;font-size:12.5px;display:none;line-height:1.45;"></div>
</div>
