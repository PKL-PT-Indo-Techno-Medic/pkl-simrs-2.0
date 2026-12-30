/**
 * SIMRS Zero-Scroll Anchor-Lock Sidebar Rail Controller
 * - Membungkus ikon setiap menu, brand, dan tombol logout dalam .srail-icon-box (40px)
 *   agar posisi ikon 100% presisi di tengah rail 64px dan tidak bergeser 1px pun saat hover.
 * - Intent delay (40ms enter / 120ms leave) anti-flicker + dukungan fokus keyboard.
 */
(function (window, document) {
  'use strict';

  const ENTER_DELAY_MS = 40;
  const LEAVE_DELAY_MS = 120;
  const DESKTOP_HOVER_MQ = '(min-width: 901px) and (hover: hover) and (pointer: fine)';

  function ensureIconBox(parent, iconNode) {
    if (!iconNode) return;
    if (iconNode.parentElement && iconNode.parentElement.classList.contains('srail-icon-box')) {
      return;
    }
    const box = document.createElement('span');
    box.className = 'srail-icon-box';
    parent.insertBefore(box, iconNode);
    box.appendChild(iconNode);
  }

  function structureItem(item) {
    if (!item || item.dataset.srailReady === '1') return;
    // Skip items already pre-annotated cleanly in layouts/admin.php
    if (item.querySelector(':scope > .srail-icon-box')) {
      item.dataset.srailReady = '1';
      return;
    }
    item.dataset.srailReady = '1';

    const nodes = Array.from(item.childNodes);
    let iconFound = false;

    nodes.forEach((node) => {
      if (node.nodeType === Node.TEXT_NODE) {
        const text = (node.textContent || '').trim();
        if (text.length > 0) {
          const span = document.createElement('span');
          span.className = 'srail-label';
          span.textContent = text;
          item.replaceChild(span, node);
        } else {
          node.remove();
        }
        return;
      }

      if (node.nodeType === Node.ELEMENT_NODE) {
        const tag = node.tagName.toLowerCase();
        const cls = typeof node.className === 'string' ? node.className : '';

        const isIcon =
          tag === 'svg' ||
          tag === 'i' ||
          tag === 'img' ||
          /\b(icon|nav-icon|menu-icon|sidebar-icon|fa-|bi-)\b/i.test(cls);

        const isChevron =
          /\b(chevron|arrow|caret|submenu-arrow)\b/i.test(cls) ||
          ['›', '>', '▸', '▾'].includes((node.textContent || '').trim());

        if (!iconFound && isIcon) {
          ensureIconBox(item, node);
          iconFound = true;
        } else if (isChevron) {
          node.classList.add('srail-chevron');
        } else if (!node.classList.contains('srail-icon-box')) {
          node.classList.add('srail-label');
        }
      }
    });
  }

  function annotateSidebar(sidebar) {
    // 1. Brand header (logo 28x28 masuk ke .srail-icon-box 40px)
    const brand =
      sidebar.querySelector('.sidebar-brand, .brand, .sidebar-header') ||
      sidebar.firstElementChild;

    if (brand && !brand.matches('nav, .sidebar-nav, .sidebar-logout-slot')) {
      brand.classList.add('srail-brand');
      if (!brand.querySelector(':scope > .srail-icon-box')) {
        const kids = Array.from(brand.children);
        if (kids.length >= 1) {
          ensureIconBox(brand, kids[0]);
        }
        if (kids.length >= 2) {
          for (let i = 1; i < kids.length; i++) {
            kids[i].classList.add('srail-brand-text');
          }
        }
      }
    }

    // 2. Nav items, section labels, & submenu
    const nav = sidebar.querySelector('nav, .sidebar-nav');
    if (nav) {
      nav.querySelectorAll('.nav-section, .nav-label-group, .nav-group-title, .menu-section').forEach((el) => {
        el.classList.add('srail-section-label');
      });

      Array.from(nav.children).forEach((child) => {
        if (
          child.matches('div, p, span, h6') &&
          !child.querySelector('a, button, svg, input') &&
          (child.textContent || '').trim().length > 0
        ) {
          child.classList.add('srail-section-label');
        }
      });

      nav.querySelectorAll('.submenu, .nav-submenu, .sidebar-submenu, ul ul').forEach((sub) => {
        sub.classList.add('srail-submenu');
      });

      nav.querySelectorAll(':scope > a, :scope > button, .nav-item > a, .nav-item > button, .nav-group > button').forEach((el) => {
        if (!el.closest('.srail-submenu')) {
          structureItem(el);
        }
      });

      nav.querySelectorAll('a, button').forEach((el) => {
        if (!el.closest('.srail-submenu')) {
          structureItem(el);
        }
      });
    }

    // 3. Tombol Logout merah solid di slot bawah
    const logoutBtn = sidebar.querySelector('.sidebar-logout-btn');
    if (logoutBtn) {
      structureItem(logoutBtn);
    }
  }

  function init() {
    const sidebar = document.querySelector('aside.sidebar');
    if (!sidebar) return;

    annotateSidebar(sidebar);

    const mq = window.matchMedia(DESKTOP_HOVER_MQ);
    let enterTimer = null;
    let leaveTimer = null;
    let pointerInside = false;

    // Hilangkan tooltip abu-abu bawaan browser saat sidebar terbuka agar teks menu bersih
    const toggleNativeTitles = (expanded) => {
      sidebar.querySelectorAll('a, button').forEach((el) => {
        if (expanded) {
          if (el.hasAttribute('title')) {
            el.dataset.srailTitle = el.getAttribute('title') || '';
            el.removeAttribute('title');
          }
        } else if (el.dataset.srailTitle) {
          el.setAttribute('title', el.dataset.srailTitle);
        }
      });
    };

    const openRail = () => {
      clearTimeout(leaveTimer);
      sidebar.classList.add('is-rail-open');
      document.body.classList.add('srail-expanded');
      toggleNativeTitles(true);
    };

    const closeRail = () => {
      clearTimeout(enterTimer);
      sidebar.classList.remove('is-rail-open');
      document.body.classList.remove('srail-expanded');
      toggleNativeTitles(false);
    };

    sidebar.addEventListener('mouseenter', () => {
      if (!mq.matches) return;
      pointerInside = true;
      clearTimeout(leaveTimer);
      enterTimer = setTimeout(openRail, ENTER_DELAY_MS);
    });

    sidebar.addEventListener('mouseleave', () => {
      if (!mq.matches) return;
      pointerInside = false;
      clearTimeout(enterTimer);
      leaveTimer = setTimeout(() => {
        if (!pointerInside && !sidebar.matches(':focus-within')) {
          closeRail();
        }
      }, LEAVE_DELAY_MS);
    });

    sidebar.addEventListener('focusin', () => {
      if (mq.matches) openRail();
    });

    sidebar.addEventListener('focusout', (e) => {
      if (!mq.matches) return;
      const next = e.relatedTarget;
      if (!pointerInside && (!next || !sidebar.contains(next))) {
        leaveTimer = setTimeout(closeRail, LEAVE_DELAY_MS);
      }
    });

    const syncMode = () => {
      if (mq.matches) {
        document.documentElement.classList.add('srail-js');
      } else {
        clearTimeout(enterTimer);
        clearTimeout(leaveTimer);
        sidebar.classList.remove('is-rail-open');
        document.body.classList.remove('srail-expanded');
        toggleNativeTitles(false);
      }
    };

    if (typeof mq.addEventListener === 'function') {
      mq.addEventListener('change', syncMode);
    } else if (typeof mq.addListener === 'function') {
      mq.addListener(syncMode);
    }
    syncMode();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})(window, document);
