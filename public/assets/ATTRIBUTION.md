# Atribusi Aset Visual & Tipografi Non-AI (SIMRS-REG)

Seluruh aset pada direktori `public/assets/` diambil dari sumber terbuka berlisensi komersial bebas royalti (non-AI generated) dan di-host secara lokal untuk kebutuhan produksi maupun presentasi tanpa ketergantungan CDN runtime.

## 1. Ikon UI (`public/assets/icons/` & `simrs-icons.svg`)

- **Paket:** [Lucide Static Icons](https://lucide.dev/) (`lucide-static` via jsDelivr)
- **Pembuat:** Lucide Contributors (fork terbuka dari Feather Icons oleh Cole Bemis)
- **Lisensi:** **ISC / MIT License** (bebas untuk penggunaan komersial, modifikasi, dan distribusi ulang tanpa kewajiban atribusi pada antarmuka)
- **Standar Teknis:** Outline/stroke seragam `1.75px`, `stroke-linecap="round"`, `stroke-linejoin="round"`, `viewBox="0 0 24 24"`.
- **Daftar file ikon (42 SVG + 1 sprite `simrs-icons.svg`):**
  - `dashboard.svg` (`layout-grid`), `laporan.svg` (`file-text`), `file-simple.svg` (`file`), `database.svg` (`database`)
  - `monitoring.svg` (`activity`), `konfigurasi.svg` (`sliders-horizontal`), `settings.svg` (`settings`)
  - `users.svg` (`users`), `user.svg` (`user`), `mapping-nakes.svg` (`user-plus`), `pasien.svg` (`user-round`)
  - `sla-clock.svg` (`clock`), `kartu-stok.svg` (`package`), `table.svg` (`table`)
  - `billing.svg` (`receipt`), `dollar.svg` (`circle-dollar-sign`), `outbox.svg` (`send`)
  - `admisi.svg` (`clipboard-edit`), `apm.svg` (`scan-qr-code`), `tablet.svg` (`tablet`), `ticket.svg` (`ticket`)
  - `display-tv.svg` (`monitor`), `perawat.svg` (`stethoscope`), `dokter.svg` (`clipboard-plus`)
  - `farmasi.svg` (`pill`), `kft.svg` (`flask-conical`), `tarif.svg` (`tag`)
  - `calendar.svg` (`calendar`), `search.svg` (`search`), `bell.svg` (`bell`), `panduan.svg` (`help-circle`)
  - `logout.svg` (`log-out`), `chevron-right.svg` (`chevron-right`), `chevron-down.svg` (`chevron-down`)
  - `book.svg` (`book-open`), `alert.svg` (`alert-triangle`), `minus-circle.svg` (`minus-circle`)
  - `external-link.svg` (`arrow-up-right`), `info.svg` (`info`), `x.svg` (`x`), `menu.svg` (`menu`), `pulse.svg` (`heart-pulse`)

## 2. Foto Klinisi Hero Portal Pasien (`public/assets/img/hero-clinician.webp`)

- **Sumber:** [Pexels Photo #5215024](https://www.pexels.com/photo/5215024/)
- **Fotografer:** **Antoni Shkraba** (`@shkrabaanthony` on Pexels)
- **URL CDN Sumber:** `https://images.pexels.com/photos/5215024/pexels-photo-5215024.jpeg?auto=compress&cs=tinysrgb&w=900`
- **Lisensi:** **Pexels License** (gratis untuk penggunaan pribadi & komersial, modifikasi diizinkan, tanpa wajib atribusi)
- **Optimasi Lokal:** Resize proporsional `720×1080` WebP quality 78 (`24,574 bytes` / `< 80 KB`) disimpan di `public/assets/img/hero-clinician.webp`. Disiapkan untuk Hero Banner Portal Pasien (Fase 5).

## 3. Tipografi Lokal (`public/assets/fonts/`)

- **Font Family:** **Plus Jakarta Sans** (Latin subset, bobot `400`, `500`, `600`, `700`)
- **Sumber:** [Fontsource `@fontsource/plus-jakarta-sans`](https://fontsource.org/fonts/plus-jakarta-sans) (Tokotype)
- **Lisensi:** **SIL Open Font License 1.1 (OFL-1.1)** (bebas digunakan secara komersial dan di-self-host)
- **File Lokal:**
  - `plus-jakarta-sans-latin-400.woff2`
  - `plus-jakarta-sans-latin-500.woff2`
  - `plus-jakarta-sans-latin-600.woff2`
  - `plus-jakarta-sans-latin-700.woff2`

## 4. Pola Tekstur & Avatar Inisial

- Corak arsir diagonal grafik (`.simrs-hatched-*`) dan watermark grid hero banner (`.simrs-hero-pattern`) dibuat murni menggunakan CSS `repeating-linear-gradient` / SVG data URI geometris sederhana (0 KB aset eksternal).
- Avatar pengguna/pasien tanpa foto menggunakan komponen inisial CSS murni (aman UU PDP).
- Logo `logo-anu-medicine.svg` beserta turunannya (`favicon-*.png`, `apple-touch-icon.png`) merupakan aset internal proyek yang sudah ada sebelum penyelarasan design system.
