<?php
$roleCode      = strtoupper((string) ($currentUser['kode_role'] ?? 'USER'));
$roleLabel     = ucwords(strtolower(str_replace('_', ' ', $roleCode)));
$activeMenuKey = $activeMenu ?? 'dashboard';
$bodyClasses   = [];
if ($roleCode === 'PASIEN') {
    $bodyClasses[] = 'role-pasien';
}
if ($roleCode === 'APM_KIOSK') {
    $bodyClasses[] = 'role-apm_kiosk';
}
$fullNameDisplay = (string) ($currentUser['nama_lengkap'] ?? 'Pengguna');
$usernameDisplay = (string) ($currentUser['username'] ?? '-');
$avatarInitial   = strtoupper(substr(trim($fullNameDisplay) !== '' ? trim($fullNameDisplay) : 'U', 0, 1));
$navItems        = \Config\AccessPolicy::navItemsFor($roleCode);
$iconMap         = [
    'grid'         => 'dashboard',
    'file'         => 'laporan',
    'file_simple'  => 'file-simple',
    'database'     => 'database',
    'activity'     => 'monitoring',
    'settings'     => 'konfigurasi',
    'user'         => 'user',
    'user_plus'    => 'mapping-nakes',
    'users'        => 'users',
    'clock'        => 'sla-clock',
    'table'        => 'kartu-stok',
    'dollar'       => 'billing',
    'edit'         => 'admisi',
    'tv'           => 'display-tv',
    'tablet'       => 'tablet',
    'ticket'       => 'ticket',
    'calendar'     => 'calendar',
    'search'       => 'search',
    'pulse'        => 'perawat',
    'doc_plus'     => 'dokter',
    'pill'         => 'farmasi',
    'pill_single'  => 'kft',
    'minus_circle' => 'minus-circle',
    'book'         => 'book',
    'alert'        => 'alert',
];
$spriteUrl = base_url('assets/icons/simrs-icons.svg?v=1');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?= $this->include('partials/tab_guard') ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-name" content="<?= esc(csrf_token()) ?>">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <meta name="csrf-header" content="<?= esc(config('Security')->headerName) ?>">
    <title><?= esc($title ?? 'SIMRS-REG') ?> | SIMRS Titik 1</title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= base_url('assets/img/favicon-32x32.png?v=2') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= base_url('assets/img/favicon-16x16.png?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= base_url('assets/img/apple-touch-icon.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-theme.css?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css?v=3') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-revision-clean.css?v=1') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-dropdown.css?v=4') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-sidebar-hover.css?v=4') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-responsive-roles.css?v=1') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-scale-airy.css?v=1') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/patient-responsive.css?v=5') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/simrs-onboarding.css?v=4') ?>">
</head>
<body class="<?= esc(implode(' ', $bodyClasses), 'attr') ?>" data-simrs-role="<?= esc($roleCode, 'attr') ?>">
<div class="app-shell">
    <!-- Clean White & Blue Zero-Scroll Anchor-Lock Hover Mini-Rail Sidebar -->
    <aside class="sidebar" aria-label="Navigasi utama">
        <div class="sidebar-brand srail-brand">
            <span class="srail-icon-box" aria-hidden="true">
                <span class="sidebar-brand-logo">
                    <img src="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>" alt="Logo Anu Medicine Internasional" width="28" height="28">
                </span>
            </span>
            <div class="srail-brand-text">
                <h1>SIMRS-REG</h1>
                <span>Layanan Rawat Jalan</span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <?php foreach ($navItems as $item): ?>
                <?php if (($item['type'] ?? '') === 'section'): ?>
                    <div class="nav-section srail-section-label"><?= esc($item['label']) ?></div>
                <?php elseif (($item['type'] ?? '') === 'group'): ?>
                    <?php
                    $isGroupOpen = in_array($activeMenuKey, $item['openKeys'] ?? [], true);
                    $sym         = $iconMap[$item['icon'] ?? ''] ?? 'database';
                    ?>
                    <button type="button" class="nav-group-btn" id="btnMasterGroup" onclick="toggleMasterMenu()" aria-expanded="<?= $isGroupOpen ? 'true' : 'false' ?>" aria-controls="masterSubmenu" title="<?= esc($item['label'], 'attr') ?>">
                        <span class="srail-icon-box" aria-hidden="true">
                            <svg class="nav-icon" width="18" height="18"><use href="<?= esc($spriteUrl . '#icon-' . $sym, 'attr') ?>"></use></svg>
                        </span>
                        <span class="srail-label"><?= esc($item['label']) ?></span>
                        <span id="masterChevron" class="srail-chevron" aria-hidden="true">
                            <svg class="ui-icon ui-icon-sm" width="14" height="14" style="<?= $isGroupOpen ? 'transform:rotate(90deg);' : '' ?>"><use href="<?= esc($spriteUrl . '#icon-chevron-right', 'attr') ?>"></use></svg>
                        </span>
                    </button>
                    <div class="nav-submenu srail-submenu <?= $isGroupOpen ? 'open' : '' ?>" id="masterSubmenu">
                        <?php foreach ($item['children'] ?? [] as $child): ?>
                            <a href="<?= esc(base_url(ltrim((string) $child['url'], '/'))) ?>"
                               class="nav-sublink <?= $activeMenuKey === ($child['key'] ?? '') ? 'active' : '' ?>"
                               title="<?= esc($child['label'], 'attr') ?>">
                                <?= esc($child['label']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <?php $sym = $iconMap[$item['icon'] ?? ''] ?? 'dashboard'; ?>
                    <a href="<?= esc(base_url(ltrim((string) $item['url'], '/'))) ?>"
                       class="nav-link <?= $activeMenuKey === ($item['key'] ?? '') ? 'active' : '' ?>"
                       title="<?= esc($item['label'], 'attr') ?>"
                       <?= $activeMenuKey === ($item['key'] ?? '') ? 'aria-current="page"' : '' ?>
                       <?= ! empty($item['new_tab']) ? 'target="_blank" rel="noopener"' : '' ?>>
                        <span class="srail-icon-box" aria-hidden="true">
                            <svg class="nav-icon" width="18" height="18"><use href="<?= esc($spriteUrl . '#icon-' . $sym, 'attr') ?>"></use></svg>
                        </span>
                        <span class="srail-label">
                            <?= esc($item['label']) ?>
                            <?php if (! empty($item['new_tab'])): ?>
                                <svg class="ui-icon ui-icon-sm nav-ext-icon" width="13" height="13" aria-hidden="true"><use href="<?= esc($spriteUrl . '#icon-external-link', 'attr') ?>"></use></svg>
                            <?php endif; ?>
                        </span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <!-- Slot Logout Permanen (Merah Solid Kontras Tinggi, Semua 9 Role) -->
        <div class="sidebar-logout-slot">
            <form method="post" action="<?= base_url('logout') ?>" class="sidebar-logout-form" onsubmit="sessionStorage.clear();">
                <?= csrf_field() ?>
                <button type="submit" class="sidebar-logout-btn" title="Logout">
                    <span class="srail-icon-box" aria-hidden="true">
                        <svg width="18" height="18"><use href="<?= esc($spriteUrl . '#icon-logout', 'attr') ?>"></use></svg>
                    </span>
                    <span class="srail-label">Logout</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <div class="topbar-search-wrap" role="search">
                    <svg class="topbar-search-icon" width="16" height="16" aria-hidden="true"><use href="<?= esc($spriteUrl . '#icon-search', 'attr') ?>"></use></svg>
                    <input type="search" id="simrsQuickMenuSearch" class="topbar-search-input" placeholder="Cari menu cepat..." autocomplete="off" aria-label="Cari menu cepat">
                    <div class="topbar-search-results" id="simrsQuickMenuResults" hidden></div>
                </div>
            </div>

            <div class="topbar-right">
                <button type="button" class="topbar-icon-btn" title="Informasi Sistem" aria-label="Buka informasi sistem" onclick="document.getElementById('infoModal').classList.add('open')">
                    <svg width="18" height="18" aria-hidden="true"><use href="<?= esc($spriteUrl . '#icon-info', 'attr') ?>"></use></svg>
                </button>

                <div class="topbar-user">
                    <div class="avatar-circle" aria-hidden="true">
                        <?= esc($avatarInitial) ?>
                    </div>
                    <div class="topbar-user-meta">
                        <span class="user-name-label"><?= esc($fullNameDisplay) ?></span>
                        <span class="user-role-sub"><?= esc($roleLabel) ?> &middot; <?= esc($usernameDisplay) ?></span>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            <div class="page-header-bar">
                <div class="page-header-left">
                    <h2 class="page-header-title"><?= esc($title ?? 'SIMRS-REG') ?></h2>
                </div>
                <div class="page-breadcrumb">SIMRS-REG / <?= esc($title ?? 'Dashboard') ?></div>
            </div>

            <?php if (session()->getFlashdata('success')): ?>
                <div class="alert alert-success" role="status"><?= esc(session()->getFlashdata('success')) ?></div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger" role="alert"><?= esc(session()->getFlashdata('error')) ?></div>
            <?php endif; ?>

            <?= $this->renderSection('content') ?>
        </main>

        <footer class="app-footer">
            SIMRS-REG &middot; Modul Pendaftaran Pasien Multi-Channel &amp; Manajemen Antrean
        </footer>
    </div>
</div>

<!-- Info Modal -->
<div class="modal-backdrop" id="infoModal" role="dialog" aria-modal="true" aria-labelledby="infoModalTitle">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header">
            <h3 id="infoModalTitle">Informasi Sistem SIMRS-REG</h3>
            <button type="button" class="btn btn-outline btn-sm modal-close-btn" aria-label="Tutup" onclick="document.getElementById('infoModal').classList.remove('open')">
                <svg class="ui-icon" width="16" height="16" aria-hidden="true"><use href="<?= esc($spriteUrl . '#icon-x', 'attr') ?>"></use></svg>
            </button>
        </div>
        <div class="modal-body simrs-prose" style="font-size:13.5px;line-height:1.6;">
            <p style="margin-top:0;"><strong>SIMRS-REG</strong> mengelola pendaftaran rawat jalan multi-kanal (E-Pasien, Mobile JKN, Kios APM, dan Loket Admisi) di atas PostgreSQL.</p>
            <ul style="padding-left:18px;margin-bottom:0;">
                <li><strong>Batas Daftar:</strong> BPJS maks H-30 | Umum/Asuransi maks H-5</li>
                <li><strong>Zona 1:</strong> Mata, THT, Saraf, Gigi, Kebidanan, Onkologi</li>
                <li><strong>Zona 2:</strong> Penyakit Dalam, Paru, Jantung</li>
                <li><strong>Cut-off Hari-H:</strong> 60 menit sebelum praktik selesai</li>
            </ul>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/js/simrs-ajax.js?v=2') ?>"></script>
<script src="<?= base_url('assets/js/simrs-dropdown.js?v=3') ?>"></script>
<script src="<?= base_url('assets/js/admin-table.js') ?>"></script>
<script src="<?= base_url('assets/js/simrs-sidebar-hover.js?v=2') ?>"></script>
<script>
function toggleMasterMenu() {
    const sub = document.getElementById('masterSubmenu');
    const btn = document.getElementById('btnMasterGroup');
    const chev = document.getElementById('masterChevron');
    if (!sub) return;
    const isOpen = sub.classList.toggle('open');
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    const chevSvg = chev ? chev.querySelector('svg') : null;
    if (chevSvg) chevSvg.style.transform = isOpen ? 'rotate(90deg)' : '';
}

(function () {
    const modal = document.getElementById('infoModal');
    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) modal.classList.remove('open');
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('open')) {
                modal.classList.remove('open');
            }
        });
    }

    const input = document.getElementById('simrsQuickMenuSearch');
    const box = document.getElementById('simrsQuickMenuResults');
    if (!input || !box) return;

    const links = Array.from(document.querySelectorAll('aside.sidebar a.nav-link, aside.sidebar a.nav-sublink'))
        .map(function (a) {
            return {
                label: (a.textContent || '').trim(),
                href: a.getAttribute('href') || '#',
                newTab: a.getAttribute('target') === '_blank'
            };
        })
        .filter(function (item) { return item.label !== ''; });

    function renderResults(q) {
        const term = q.trim().toLowerCase();
        if (!term) {
            box.hidden = true;
            box.innerHTML = '';
            return;
        }
        const matched = links.filter(function (item) {
            return item.label.toLowerCase().indexOf(term) !== -1;
        }).slice(0, 8);

        box.innerHTML = '';
        if (matched.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'topbar-search-empty';
            empty.textContent = 'Menu tidak ditemukan';
            box.appendChild(empty);
        } else {
            matched.forEach(function (item) {
                const a = document.createElement('a');
                a.className = 'topbar-search-item';
                a.href = item.href;
                if (item.newTab) {
                    a.target = '_blank';
                    a.rel = 'noopener';
                }
                a.textContent = item.label;
                box.appendChild(a);
            });
        }
        box.hidden = false;
    }

    input.addEventListener('input', function () { renderResults(input.value); });
    input.addEventListener('focus', function () { if (input.value.trim()) renderResults(input.value); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            box.hidden = true;
            input.blur();
        } else if (e.key === 'Enter') {
            const first = box.querySelector('a.topbar-search-item');
            if (first) {
                e.preventDefault();
                first.click();
            }
        }
    });
    document.addEventListener('click', function (e) {
        if (!box.hidden && !input.contains(e.target) && !box.contains(e.target)) {
            box.hidden = true;
        }
    });
})();
</script>
<script src="<?= base_url('assets/js/patient-responsive.js?v=3') ?>"></script>
<script src="<?= base_url('assets/js/epasien-ticket-live.js?v=5') ?>"></script>
<script src="<?= base_url('assets/js/simrs-onboarding.js?v=2') ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
