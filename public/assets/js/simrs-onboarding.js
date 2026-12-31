/**
 * SIMRS Universal Coach Marks & Feature Tour — Borderless Blur-Cutout
 * - Aktif di seluruh 9 role & semua halaman, KECUALI /login, /auth/*, /display-tv, /display-poli, /cetak/*.
 * - Menggunakan clip-path: path(evenodd, ...) + backdrop-filter: blur(8px) agar area di luar
 *   sorotan benar-benar kabur/gelap dan kotak sorotan bebas border 100%.
 * - Tombol "Akhiri" eksplisit selalu tampil di setiap langkah (User Control & Freedom).
 * - Click-shield aktif pada seluruh layar & lubang agar aksi klinis/stok/BPJS aman.
 */
(function (window, document) {
  'use strict';

  const STORAGE_PREFIX = 'simrs_tour_done_v1';
  const EXCLUDED_PREFIXES = ['/login', '/auth', '/display-tv', '/display-poli', '/cetak'];
  const SUPPORTS_EVENODD_PATH =
    typeof CSS !== 'undefined' &&
    typeof CSS.supports === 'function' &&
    CSS.supports('clip-path', 'path(evenodd, "M 0 0 H 10 V 10 H 0 Z")');

  function normalizePath(raw) {
    let p = (raw || '/').replace(/^\/index\.php(?=\/|$)/, '').replace(/\/+$/, '');
    return p === '' ? '/' : p;
  }

  function isExcludedPath(path) {
    if (path === '/') return true;
    return EXCLUDED_PREFIXES.some((prefix) => path === prefix || path.startsWith(prefix + '/'));
  }

  function detectRole() {
    const attr = document.body?.dataset?.simrsRole;
    if (attr) return attr.trim().toUpperCase();
    const cls = (document.body?.className || '').match(/\brole-([a-z0-9_]+)\b/i);
    if (cls) return cls[1].toUpperCase();
    return 'USER';
  }

  function resolvePageGroup(path) {
    const segs = path.split('/').filter(Boolean);
    if (segs.length === 0) return 'home';
    if (segs[0] === 'admin' && segs[1]) return 'admin_' + segs[1];
    if (segs[0] === 'master-klinis' && segs[1]) return 'master_' + segs[1];
    return segs[0];
  }

  /**
   * Registry langkah per halaman (disesuaikan dengan selector aktual tiap view).
   * Elemen juga bisa dioverride langsung di HTML via atribut:
   * data-tour-title, data-tour-desc, data-tour-note, data-tour-level="warn|danger", data-tour-step="1"
   */
  const PAGE_TOURS = [
    {
      match: (p) => p.startsWith('/perawat') || p.startsWith('/poli/perawat'),
      steps: [
        {
          selector: '.nurse-queue-table, table',
          title: 'Mari ulik Antrean Perawat',
          desc: 'Pilih pasien siap ukur TTV awal.',
          note: 'Klik Panggil langsung memicu Task ID 4 BPJS.',
          level: 'warn',
        },
        {
          selector: '#workspaceBody, #workspaceEmpty',
          title: 'Form TTV & Skrining Alergi',
          desc: 'Catat TTV, alergi, dan status hamil.',
          note: 'Setelah dikunci, koreksi hanya lewat Addendum (PMK 24/2022).',
          level: 'danger',
        },
        {
          selector: '#btnEscalateIgd',
          title: 'Tombol Darurat Eskalasi IGD',
          desc: 'Alihkan pasien kritis langsung ke IGD.',
          note: 'Jangan asal klik: langsung mengakhiri episode rawat jalan.',
          level: 'danger',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/dokter') || p.startsWith('/poli/dokter'),
      steps: [
        {
          selector: '#docQueueBody, table',
          title: 'Mari ulik Antrean Dokter',
          desc: 'Buka pasien selesai skrining perawat.',
          note: 'Klik Periksa otomatis mem-posting Jasa Konsul ke billing.',
          level: 'warn',
        },
        {
          selector: '#wsBody, #wsEmpty',
          title: 'Workspace SOAP & Diagnosa',
          desc: 'Isi SOAP, ICD-10 primer, dan tindakan.',
          note: 'Sign & Lock mengunci RME permanen, tidak bisa diedit ulang.',
          level: 'danger',
        },
        {
          selector: '#btnSignRme',
          title: 'Kunci Rekam Medis (TTE)',
          desc: 'Sahkan dan kunci seluruh catatan.',
          note: 'Tidak bisa dibatalkan; koreksi hanya melalui Addendum.',
          level: 'danger',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/farmasi'),
      steps: [
        {
          selector: 'table',
          title: 'Mari ulik Antrean Resep',
          desc: 'Tinjau resep masuk dan versi revisi.',
          note: 'Mulai Telaah otomatis mengirim antrean Task ID 6 BPJS.',
          level: 'warn',
        },
        {
          selector: '.card-panel, .card',
          title: 'Alokasi FEFO & Penyerahan',
          desc: 'Kunci batch terdekat lalu serahkan obat.',
          note: 'Hati-hati: langsung memotong stok batch dan tagihan kasir.',
          level: 'danger',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/admisi'),
      steps: [
        {
          selector: '#activeLoketId, .card',
          title: 'Mari ulik Meja Panggil',
          desc: 'Panggil tiket lobi sesuai zona.',
          note: 'Memicu Display TV dan catatan Task ID 2 BPJS.',
          level: 'warn',
        },
        {
          selector: '#boxSkriningVisual',
          title: 'Skrining Cepat',
          desc: 'Tandai kondisi gawat, infeksi, atau normal.',
          note: 'Menentukan prioritas antrean perawat dan isolasi PPI.',
          level: 'warn',
        },
        {
          selector: '#eskalasiForm',
          title: 'Form Registrasi Multi-Penjamin',
          desc: 'Daftarkan pasien dan terbitkan SEP.',
          note: 'Mengunci kuota poli dan mengirim Task ID 3 BPJS.',
          level: 'warn',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/pasien'),
      steps: [
        {
          selector: 'input[type="search"], input[id*="search"], input[name*="search"], .card',
          title: 'Mari ulik Data Pasien',
          desc: 'Cari pasien cepat lewat RM/NIK.',
        },
        {
          selector: '[id*="merge"], [class*="merge"], table',
          title: 'Daftar & Gabung No. RM',
          desc: 'Buat RM baru atau gabung ganda.',
          note: 'Awas: Merge No. RM bersifat permanen tanpa hapus riwayat.',
          level: 'danger',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/apm'),
      steps: [
        {
          selector: '.kiosk-panel',
          title: 'Mari ulik Kios Mandiri',
          desc: 'Pindai QR atau ketik nomor BPJS.',
          note: 'Cek kesesuaian nama dan poli sebelum menekan check-in.',
          level: 'warn',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/antrean-tiket'),
      steps: [
        {
          selector: '#tiketConfig, .card',
          title: 'Ambil Tiket Antrean Loket',
          desc: 'Pilih zona dan jenis layanan pasien.',
          note: 'Mencetak tiket dan langsung mencatat Task ID 1 BPJS.',
          level: 'warn',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/e-pasien'),
      steps: [
        {
          selector: '.patient-hero, .epasien-hero, .hero-banner, form, .card, main',
          title: 'Mari ulik Portal E-Pasien',
          desc: 'Pilih poli, dokter, lalu pantau tiket.',
          note: 'Membatalkan reservasi langsung melepas kuota (Task 99).',
          level: 'warn',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/admin/klinis-sla'),
      steps: [
        {
          selector: '#slaCards, .sla-kpi-grid',
          title: 'Mari ulik 4 Segmen SLA',
          desc: 'Pantau rata-rata waktu tunggu layanan.',
        },
        {
          selector: '#klarBody, #signBody, .sla-split-grid, .form-grid',
          title: 'Pantauan Bottleneck Klinis',
          desc: 'Cek resep tertahan dan RME terlambat.',
          note: 'RME melewati 24 jam melanggar target PMK 24/2022.',
          level: 'warn',
        },
        {
          selector: '#outboxSummaryBox, .sla-outbox-grid',
          title: 'Status Antrean Bridging',
          desc: 'Pantau antrean BPJS dan SatuSehat.',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/admin/bridging-outbox'),
      steps: [
        {
          selector: 'table, .card, main',
          title: 'Mari ulik Monitor Outbox',
          desc: 'Cek antrean gagal dan kirim ulang.',
          note: 'Jangan asal Re-Trigger: memicu pengiriman berantai ke BPJS.',
          level: 'danger',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/admin/kartu-stok') || p.startsWith('/admin/billing-staging'),
      steps: [
        {
          selector: 'table, .card, main',
          title: 'Mari ulik Audit Data',
          desc: 'Filter mutasi stok atau draf tagihan.',
          note: 'Data bersifat read-only dan tidak bisa dihapus permanen.',
          level: 'warn',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/kft') || p.startsWith('/master-klinis/kft'),
      steps: [
        {
          selector: 'table, .card, main',
          title: 'Mari ulik Master KFT',
          desc: 'Kelola obat, dosis, dan interaksi klinis.',
          note: 'Izin kritis: mengubah peringatan CDSS seluruh dokter.',
          level: 'danger',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/tarif') || p.startsWith('/master-klinis/tarif'),
      steps: [
        {
          selector: 'table, .card, main',
          title: 'Mari ulik Master Tarif',
          desc: 'Atur tarif tindakan dan kode ICD.',
          note: 'Izin kritis: memengaruhi tagihan dan klaim BPJS.',
          level: 'danger',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/laporan'),
      steps: [
        {
          selector: 'form, .filter-bar, .simrs-toolbar-inline, .toolbar, .card',
          title: 'Mari ulik Filter Laporan',
          desc: 'Saring kunjungan menurut tanggal dan poli.',
        },
        {
          selector: 'table',
          title: 'Tabel Riwayat Kunjungan',
          desc: 'Lihat rekap dan ekspor data rapi.',
        },
      ],
    },
    {
      match: (p) => p.startsWith('/admin'),
      steps: [
        {
          selector: '.stats-grid, .stats-grid-4, .kpi-grid, main .card',
          title: 'Mari ulik Ringkasan Admin',
          desc: 'Pantau statistik pasien dan kuota aktif.',
        },
        {
          selector: 'table',
          title: 'Data Operasional & Master',
          desc: 'Kelola master data serta izin pengguna.',
          note: 'Hati-hati mengubah konfigurasi atau role lintas modul.',
          level: 'danger',
        },
      ],
    },
  ];

  function isElementVisible(el) {
    if (!el) return false;
    const cs = window.getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden' || Number(cs.opacity) === 0) return false;
    const r = el.getBoundingClientRect();
    return r.width > 8 && r.height > 8;
  }

  function findFirstVisible(selectorStr) {
    if (!selectorStr) return null;
    const parts = selectorStr.split(',').map((s) => s.trim()).filter(Boolean);
    for (const sel of parts) {
      try {
        const list = document.querySelectorAll(sel);
        for (const el of list) {
          if (isElementVisible(el)) return el;
        }
      } catch (_) {}
    }
    return null;
  }

  function collectSteps(path) {
    const steps = [];
    const usedEls = new Set();

    // 1. Langkah pembuka: Navigasi Sidebar (jika ada)
    const sidebarNav = document.querySelector('aside.sidebar nav, aside.sidebar .sidebar-nav');
    if (sidebarNav && isElementVisible(sidebarNav)) {
      steps.push({
        el: sidebarNav,
        inSidebar: true,
        title: 'Mari ulik Menu Navigasi',
        desc: 'Arahkan kursor untuk buka daftar menu.',
        note: 'Hanya menampilkan menu sesuai izin role akunmu.',
        level: 'warn',
      });
      usedEls.add(sidebarNav);
    }

    // 2. Elemen kustom via atribut deklaratif data-tour-desc
    const customNodes = Array.from(document.querySelectorAll('[data-tour-desc]')).sort(
      (a, b) => Number(a.dataset.tourStep || 99) - Number(b.dataset.tourStep || 99)
    );
    customNodes.forEach((el) => {
      if (!usedEls.has(el) && isElementVisible(el)) {
        steps.push({
          el,
          inSidebar: Boolean(el.closest('aside.sidebar')),
          title: el.dataset.tourTitle || 'Kenalan sama fitur ini',
          desc: el.dataset.tourDesc,
          note: el.dataset.tourNote || '',
          level: el.dataset.tourLevel || 'warn',
        });
        usedEls.add(el);
      }
    });

    // 3. Registry bawaan sesuai rute halaman
    if (customNodes.length === 0) {
      const matched = PAGE_TOURS.find((t) => t.match(path));
      if (matched) {
        matched.steps.forEach((cfg) => {
          const el = findFirstVisible(cfg.selector);
          if (el && !usedEls.has(el)) {
            steps.push({
              el,
              inSidebar: Boolean(el.closest('aside.sidebar')),
              title: cfg.title,
              desc: cfg.desc,
              note: cfg.note || '',
              level: cfg.level || 'warn',
            });
            usedEls.add(el);
          }
        });
      }
    }

    // 4. Langkah penutup: Tombol Logout (jika ada)
    const logoutBtn = document.querySelector('.sidebar-logout-btn');
    if (logoutBtn && isElementVisible(logoutBtn) && !usedEls.has(logoutBtn)) {
      steps.push({
        el: logoutBtn,
        inSidebar: true,
        title: 'Tombol Keluar Aman',
        desc: 'Akhiri sesi dan bersihkan token tab.',
        note: 'Pastikan data sudah tersimpan sebelum keluar akun.',
        level: 'danger',
      });
    }

    return steps;
  }

  /**
   * Buat SVG path aturan evenodd untuk memotong lubang rounded bersih tanpa border.
   */
  function buildCutoutPath(vw, vh, box) {
    const x = Math.max(0, box.left);
    const y = Math.max(0, box.top);
    const w = Math.max(0, Math.min(vw - x, box.width));
    const h = Math.max(0, Math.min(vh - y, box.height));
    const r = Math.max(0, Math.min(box.radius, w / 2, h / 2));

    return (
      `path(evenodd, "` +
      `M 0 0 H ${vw} V ${vh} H 0 Z ` +
      `M ${x + r} ${y} ` +
      `H ${x + w - r} ` +
      `A ${r} ${r} 0 0 1 ${x + w} ${y + r} ` +
      `V ${y + h - r} ` +
      `A ${r} ${r} 0 0 1 ${x + w - r} ${y + h} ` +
      `H ${x + r} ` +
      `A ${r} ${r} 0 0 1 ${x} ${y + h - r} ` +
      `V ${y + r} ` +
      `A ${r} ${r} 0 0 1 ${x + r} ${y} Z")`
    );
  }

  class SimrsTourEngine {
    constructor(path, role) {
      this.path = path;
      this.role = role;
      this.storageKey = `${STORAGE_PREFIX}:${role}:${resolvePageGroup(path)}`;
      this.steps = [];
      this.index = 0;
      this.active = false;
      this.forcedSidebar = false;
      this.currentBox = null;
      this.rafId = null;

      this._buildDom();
      this._bindGlobal();
    }

    _buildDom() {
      this.backdrop = document.createElement('div');
      this.backdrop.className = 'simrs-tour-backdrop';
      this.backdrop.setAttribute('aria-hidden', 'true');

      this.holeShield = document.createElement('div');
      this.holeShield.className = 'simrs-tour-hole-shield';
      this.holeShield.setAttribute('aria-hidden', 'true');
      if (!SUPPORTS_EVENODD_PATH) {
        this.holeShield.classList.add('is-fallback');
      }

      this.popover = document.createElement('div');
      this.popover.className = 'simrs-tour-popover';
      this.popover.setAttribute('role', 'dialog');
      this.popover.setAttribute('aria-modal', 'true');

      this.launcher = document.createElement('button');
      this.launcher.type = 'button';
      this.launcher.className = 'simrs-tour-launcher';
      this.launcher.setAttribute('aria-label', 'Buka panduan fitur halaman ini');
      this.launcher.innerHTML =
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<circle cx="12" cy="12" r="10"></circle>' +
        '<path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path>' +
        '<line x1="12" y1="17" x2="12.01" y2="17"></line></svg>' +
        '<span>Panduan</span>';

      document.body.appendChild(this.backdrop);
      document.body.appendChild(this.holeShield);
      document.body.appendChild(this.popover);
      document.body.appendChild(this.launcher);
    }

    _bindGlobal() {
      this.launcher.addEventListener('click', () => this.start(true));

      window.addEventListener('resize', () => {
        if (this.active) this._positionCurrent(false);
      });

      window.addEventListener('scroll', () => {
        if (this.active) this._positionCurrent(false);
      }, true);

      document.addEventListener('keydown', (e) => {
        if (!this.active) return;
        if (e.key === 'Escape') {
          e.preventDefault();
          this.stop(true);
        } else if (e.key === 'ArrowRight') {
          e.preventDefault();
          this.next();
        } else if (e.key === 'ArrowLeft') {
          e.preventDefault();
          this.prev();
        }
      });
    }

    _setSidebarHold(hold) {
      const sidebar = document.querySelector('aside.sidebar');
      if (!sidebar) return;
      if (hold) {
        sidebar.classList.add('is-rail-open');
        document.body.classList.add('srail-expanded');
        this.forcedSidebar = true;
      } else if (this.forcedSidebar) {
        sidebar.classList.remove('is-rail-open');
        document.body.classList.remove('srail-expanded');
        this.forcedSidebar = false;
      }
    }

    start(manual) {
      this.steps = collectSteps(this.path);
      if (this.steps.length === 0) return;

      if (!manual) {
        try {
          if (localStorage.getItem(this.storageKey) === '1') return;
        } catch (_) {}
      }

      window.SimrsDropdown?.closeAll?.();

      this.active = true;
      this.index = 0;
      this.currentBox = null;
      this.launcher.style.display = 'none';
      this.holeShield.classList.add('is-visible');
      if (SUPPORTS_EVENODD_PATH) {
        this.backdrop.classList.add('is-visible');
      }
      this._showStep(0);
    }

    stop(markDone) {
      if (!this.active) return;
      this.active = false;
      if (this.rafId) {
        cancelAnimationFrame(this.rafId);
        this.rafId = null;
      }
      this._setSidebarHold(false);
      this.backdrop.classList.remove('is-visible');
      this.holeShield.classList.remove('is-visible');
      this.popover.classList.remove('is-visible');
      this.launcher.style.display = 'inline-flex';
      if (markDone) {
        try {
          localStorage.setItem(this.storageKey, '1');
        } catch (_) {}
      }
    }

    next() {
      if (this.index + 1 >= this.steps.length) {
        this.stop(true);
      } else {
        this._showStep(this.index + 1);
      }
    }

    prev() {
      if (this.index > 0) {
        this._showStep(this.index - 1);
      }
    }

    _showStep(idx) {
      this.index = idx;
      const step = this.steps[idx];
      if (!step) return this.stop(true);

      this._setSidebarHold(Boolean(step.inSidebar));

      if (!step.inSidebar) {
        step.el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
      }

      this._renderPopover(step);

      const delay = step.inSidebar ? 230 : 120;
      setTimeout(() => {
        if (this.active && this.index === idx) {
          this._positionCurrent(true);
          this.popover.classList.add('is-visible');
        }
      }, delay);
    }

    _renderPopover(step) {
      const total = this.steps.length;
      const isLast = this.index === total - 1;
      const esc = (s) =>
        String(s || '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;');

      let noteHtml = '';
      if (step.note) {
        const isDanger = step.level === 'danger';
        noteHtml =
          `<div class="simrs-tour-note ${isDanger ? 'is-danger' : ''}">` +
          '<svg class="simrs-tour-note-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
          '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>' +
          '<line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>' +
          `<span>${esc(step.note)}</span></div>`;
      }

      const dotsHtml = this.steps
        .map((_, i) => `<span class="simrs-tour-dot ${i === this.index ? 'is-current' : ''}"></span>`)
        .join('');

      this.popover.innerHTML =
        `<div class="simrs-tour-head">` +
          `<span class="simrs-tour-kicker">Langkah ${this.index + 1}/${total}</span>` +
          `<button type="button" class="simrs-tour-end-btn" data-tour-act="end" aria-label="Akhiri panduan fitur">Akhiri</button>` +
        `</div>` +
        `<h3 class="simrs-tour-title">${esc(step.title)}</h3>` +
        `<p class="simrs-tour-desc">${esc(step.desc)}</p>` +
        noteHtml +
        `<div class="simrs-tour-foot">` +
          `<div class="simrs-tour-dots">${dotsHtml}</div>` +
          `<div class="simrs-tour-actions">` +
            (this.index > 0
              ? '<button type="button" class="simrs-tour-btn simrs-tour-btn-ghost" data-tour-act="prev">Kembali</button>'
              : '') +
            `<button type="button" class="simrs-tour-btn simrs-tour-btn-primary" data-tour-act="next">${isLast ? 'Selesai' : 'Lanjut'}</button>` +
          `</div>` +
        `</div>`;

      this.popover.querySelector('[data-tour-act="next"]')?.addEventListener('click', () => this.next());
      this.popover.querySelector('[data-tour-act="prev"]')?.addEventListener('click', () => this.prev());
      this.popover.querySelector('[data-tour-act="end"]')?.addEventListener('click', () => this.stop(true));
    }

    _applyCutoutBox(box) {
      const vw = window.innerWidth;
      const vh = window.innerHeight;

      this.holeShield.style.top = Math.round(box.top) + 'px';
      this.holeShield.style.left = Math.round(box.left) + 'px';
      this.holeShield.style.width = Math.round(box.width) + 'px';
      this.holeShield.style.height = Math.round(box.height) + 'px';
      this.holeShield.style.borderRadius = Math.round(box.radius) + 'px';

      if (SUPPORTS_EVENODD_PATH) {
        const pathVal = buildCutoutPath(vw, vh, box);
        this.backdrop.style.clipPath = pathVal;
        this.backdrop.style.webkitClipPath = pathVal;
      }
    }

    _animateCutoutTo(targetBox) {
      if (this.rafId) {
        cancelAnimationFrame(this.rafId);
        this.rafId = null;
      }

      const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
      if (!this.currentBox || !SUPPORTS_EVENODD_PATH || prefersReduced) {
        this.currentBox = targetBox;
        this._applyCutoutBox(targetBox);
        return;
      }

      const from = { ...this.currentBox };
      const startTime = performance.now();
      const duration = 220;

      const tick = (now) => {
        const t = Math.min(1, (now - startTime) / duration);
        const ease = 1 - Math.pow(1 - t, 3); // easeOutCubic
        const interp = {
          top: from.top + (targetBox.top - from.top) * ease,
          left: from.left + (targetBox.left - from.left) * ease,
          width: from.width + (targetBox.width - from.width) * ease,
          height: from.height + (targetBox.height - from.height) * ease,
          radius: from.radius + (targetBox.radius - from.radius) * ease,
        };
        this.currentBox = interp;
        this._applyCutoutBox(interp);

        if (t < 1 && this.active) {
          this.rafId = requestAnimationFrame(tick);
        } else {
          this.rafId = null;
        }
      };

      this.rafId = requestAnimationFrame(tick);
    }

    _positionCurrent(animate) {
      const step = this.steps[this.index];
      if (!step || !step.el) return;

      const pad = 6;
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const r = step.el.getBoundingClientRect();

      // Ikuti sudut melengkung alami elemen target (tanpa border tambahan)
      const computedRad = parseFloat(window.getComputedStyle(step.el).borderRadius) || 14;
      const targetBox = {
        top: Math.max(8, r.top - pad),
        left: Math.max(8, r.left - pad),
        width: Math.min(vw - 16, r.width + pad * 2),
        height: Math.min(vh - 24, Math.min(r.height + pad * 2, vh * 0.65)),
        radius: Math.min(20, Math.max(10, computedRad + 2)),
      };

      if (animate) {
        this._animateCutoutTo(targetBox);
      } else {
        this.currentBox = targetBox;
        this._applyCutoutBox(targetBox);
      }

      // Posisikan bubble popover rapi di luar area tersorot
      const popW = this.popover.offsetWidth || 304;
      const popH = this.popover.offsetHeight || 180;
      const gap = 14;

      let top;
      let left;

      if (step.inSidebar && targetBox.left + targetBox.width + gap + popW <= vw - 12) {
        left = targetBox.left + targetBox.width + gap;
        top = Math.min(vh - popH - 12, Math.max(12, targetBox.top));
      } else if (targetBox.top + targetBox.height + gap + popH <= vh - 12) {
        top = targetBox.top + targetBox.height + gap;
        left = Math.min(vw - popW - 12, Math.max(12, targetBox.left));
      } else if (targetBox.top - gap - popH >= 12) {
        top = targetBox.top - gap - popH;
        left = Math.min(vw - popW - 12, Math.max(12, targetBox.left));
      } else {
        top = Math.max(12, vh - popH - 16);
        left = Math.max(12, (vw - popW) / 2);
      }

      this.popover.style.top = Math.round(top) + 'px';
      this.popover.style.left = Math.round(left) + 'px';
    }
  }

  function boot() {
    const path = normalizePath(window.location.pathname);
    if (isExcludedPath(path)) return;

    const role = detectRole();
    const engine = new SimrsTourEngine(path, role);

    window.SimrsTour = {
      start: () => engine.start(true),
      end: () => engine.stop(true),
      resetAll: () => {
        try {
          Object.keys(localStorage)
            .filter((k) => k.startsWith(STORAGE_PREFIX))
            .forEach((k) => localStorage.removeItem(k));
        } catch (_) {}
      },
    };

    setTimeout(() => engine.start(false), 550);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})(window, document);
