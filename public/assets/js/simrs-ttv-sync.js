/**
 * SIMRS Real-Time TTV Copy-Forward & Clipboard Utility (Zero Page Reload)
 * - Mengendalikan tombol kompak kanan atas di halaman skrining cepat (/perawat):
 *   otomatis muncul/aktif HANYA bila pasien memiliki No. RM & riwayat TTV valid.
 * - Mengisi form TTV otomatis untuk dimodifikasi + hitung ulang IMT & GCS total.
 * - Menyediakan salin format teks klinis ke clipboard untuk menu aside /riwayat-ttv.
 */
(function (window, document) {
  'use strict';

  const FIELD_MAP = [
    ['td_sistolik', ['td_sistolik', 'sistolik', 'sistol']],
    ['td_diastolik', ['td_diastolik', 'diastolik', 'diastol']],
    ['posisi_td', ['posisi_td']],
    ['nadi_bpm', ['nadi_bpm', 'nadi']],
    ['irama_nadi', ['irama_nadi']],
    ['kekuatan_nadi', ['kekuatan_nadi']],
    ['rr_per_menit', ['rr_per_menit', 'respirasi', 'rr']],
    ['suhu_c', ['suhu_c', 'suhu']],
    ['lokasi_suhu', ['lokasi_suhu']],
    ['spo2_persen', ['spo2_persen', 'spo2']],
    ['status_oksigen', ['status_oksigen']],
    ['o2_flow_lpm', ['o2_flow_lpm']],
    ['bb_kg', ['bb_kg', 'berat_badan']],
    ['tb_cm', ['tb_cm', 'tinggi_badan']],
    ['skor_nyeri', ['skor_nyeri', 'skala_nyeri']],
    ['metode_nyeri', ['metode_nyeri']],
    ['lokasi_nyeri', ['lokasi_nyeri']],
    ['kesadaran_avpu', ['kesadaran_avpu']],
    ['gcs_e', ['gcs_e']],
    ['gcs_v', ['gcs_v']],
    ['gcs_m', ['gcs_m']],
    ['lingkar_kepala_cm', ['lingkar_kepala_cm']],
    ['lingkar_lengan_cm', ['lingkar_lengan_cm']],
    ['catatan_kondisi', ['catatan_kondisi', 'catatan_keperawatan']],
  ];

  function findField(form, names) {
    for (const n of names) {
      const el = form.querySelector(`[name="${n}"], #${n}`);
      if (el) return el;
    }
    return null;
  }

  async function copyPlainText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      try {
        await navigator.clipboard.writeText(text);
        return true;
      } catch (_) {
        // Fallback textarea di bawah bila browser membatasi Clipboard API
      }
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    let ok = false;
    try {
      ok = document.execCommand('copy');
    } finally {
      ta.remove();
    }
    return ok;
  }

  const SimrsTtvSync = {
    _latestCache: null,

    /**
     * Panggil setiap kali perawat memilih pasien baru di /perawat atau pasca-simpan TTV.
     */
    async refreshCopyForwardButton(pasienId, excludeEpisodeId, isLocked) {
      const btn = document.getElementById('btnCopyLastTtv');
      const notice = document.getElementById('copyForwardNotice');
      if (!btn) return;

      this._latestCache = null;
      btn.style.display = 'none';
      btn.disabled = true;
      if (notice) notice.style.display = 'none';

      if (isLocked || !pasienId || Number(pasienId) <= 0) return;

      const qs = excludeEpisodeId ? `?exclude_episode_id=${encodeURIComponent(excludeEpisodeId)}` : '';
      const base = String(window.SIMRS_BASE_URL || '').replace(/\/+$/, '');
      const url = `${base}/api/ttv/terakhir/${encodeURIComponent(pasienId)}${qs}`;

      try {
        const resp = await window.SimrsAjax.request(url, { method: 'GET', cancelKey: 'ttv_latest' });
        if (!resp || resp.aborted || !resp.ok) return;
        const payload = resp.json?.data;
        if (!payload || !payload.has_valid_history || !payload.latest) {
          return;
        }

        this._latestCache = payload.latest;
        const labelEl = btn.querySelector('.ttv-cf-label');
        if (labelEl) {
          labelEl.textContent = payload.latest.button_label;
        }
        btn.title = `Klik untuk mengisi otomatis TTV terakhir (${payload.latest.tanggal_singkat}) lalu sesuaikan dengan hasil pengukuran hari ini`;
        btn.disabled = false;
        btn.style.display = 'inline-flex';
      } catch (_) {
        btn.style.display = 'none';
        btn.disabled = true;
      }
    },

    /**
     * Isi seluruh form TTV otomatis dari riwayat valid terakhir (siap diubah sebelum simpan).
     */
    applyCopyForward(formSelector) {
      const latest = this._latestCache;
      const form = typeof formSelector === 'string' ? document.querySelector(formSelector) : formSelector;
      if (!latest || !form) return false;

      FIELD_MAP.forEach(([key, candidates]) => {
        const el = findField(form, candidates);
        if (!el) return;
        const val = latest[key];
        el.value = val === null || val === undefined ? '' : String(val);
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
      });

      // Simpan jejak sumber_copy_ttv_id (hidden input) untuk audit medis
      let hiddenSrc = form.querySelector('input[name="sumber_copy_ttv_id"]');
      if (!hiddenSrc) {
        hiddenSrc = document.createElement('input');
        hiddenSrc.type = 'hidden';
        hiddenSrc.name = 'sumber_copy_ttv_id';
        hiddenSrc.id = 'sumber_copy_ttv_id';
        form.appendChild(hiddenSrc);
      }
      hiddenSrc.value = String(latest.ttv_id);

      const notice = document.getElementById('copyForwardNotice');
      if (notice) {
        notice.textContent = `Format TTV disalin dari pemeriksaan ${latest.tanggal_singkat} (${latest.unit_layanan}). Periksa & sesuaikan dengan kondisi pasien hari ini sebelum menyimpan.`;
        notice.style.display = 'block';
      }
      return true;
    },

    /**
     * Salin format teks TTV ke clipboard (menu aside /riwayat-ttv & Longitudinal RME).
     */
    async copyRecordText(text, triggerBtn) {
      const ok = await copyPlainText(String(text || ''));
      if (triggerBtn) {
        const prev = triggerBtn.innerHTML;
        triggerBtn.dataset.copied = ok ? '1' : '0';
        triggerBtn.textContent = ok ? 'Tersalin!' : 'Gagal salin';
        setTimeout(() => {
          triggerBtn.innerHTML = prev;
        }, 1600);
      }
      return ok;
    },
  };

  window.SimrsTtvSync = SimrsTtvSync;
})(window, document);
