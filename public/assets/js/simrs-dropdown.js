/**
 * SIMRS Unified Floating Popover Dropdown Engine
 * - Otomatis meng-upgrade seluruh <select> di semua halaman & 9 role.
 * - Mempertahankan <select> asli agar form submit, validasi HTML5, event 'change',
 *   dan penulisan `el.value = '...'` pada script lama tetap berjalan 100%.
 * - Mendukung <optgroup> & data-divider="true" sebagai garis pemisah grup.
 * - Menggunakan MutationObserver untuk <select> / <option> yang dirender lewat AJAX.
 */
(function (window, document) {
  'use strict';

  const INSTANCE_KEY = '__simrsDropdown';
  const CHEVRON_SVG =
    '<svg class="simrs-dd-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">' +
    '<path d="M5.5 7.75L10 12.25L14.5 7.75" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>' +
    '</svg>';

  let activeInstance = null;
  let uidCounter = 0;

  function shouldEnhance(select) {
    if (!select || select.tagName !== 'SELECT') return false;
    if (select[INSTANCE_KEY]) return false;
    if (select.multiple) return false;
    if (select.size && Number(select.size) > 1) return false;
    if (select.dataset.nativeSelect === 'true') return false;
    if (select.closest('.simrs-dd')) return false;
    return true;
  }

  class SimrsDropdownInstance {
    constructor(select) {
      this.select = select;
      this.id = 'simrs-dd-' + ++uidCounter;
      this.isOpen = false;
      this.highlightedIndex = -1;
      this.optionButtons = [];
      this.typeBuffer = '';
      this.typeTimer = null;

      this._build();
      this._patchValueSetter();
      this._bindEvents();
      this._observeSelect();
      this.sync();

      select[INSTANCE_KEY] = this;
    }

    _build() {
      const s = this.select;

      // Wrapper
      this.wrapper = document.createElement('div');
      this.wrapper.className = 'simrs-dd';

      // Deteksi konteks ukuran kompak (misal filter bar / pagination per_page)
      const cs = window.getComputedStyle(s);
      if (s.classList.contains('form-select-sm') || s.classList.contains('input-sm')) {
        this.wrapper.classList.add('is-sm');
      }
      if (s.dataset.compact === 'true' || cs.display === 'inline-block') {
        this.wrapper.classList.add('is-compact');
      }

      // Teruskan inline sizing/margin dari <select> ke wrapper agar tata letak eksisting tetap utuh
      ['width', 'minWidth', 'maxWidth', 'marginTop', 'marginBottom', 'marginLeft', 'marginRight', 'flex'].forEach((prop) => {
        if (s.style && s.style[prop]) {
          this.wrapper.style[prop] = s.style[prop];
        }
      });

      // Pindahkan <select> ke dalam wrapper
      s.parentNode.insertBefore(this.wrapper, s);
      this.wrapper.appendChild(s);
      s.classList.add('simrs-dd-native');
      s.tabIndex = -1;
      s.setAttribute('aria-hidden', 'true');

      // Tombol Trigger
      this.trigger = document.createElement('button');
      this.trigger.type = 'button';
      this.trigger.className = 'simrs-dd-trigger';
      this.trigger.setAttribute('role', 'combobox');
      this.trigger.setAttribute('aria-haspopup', 'listbox');
      this.trigger.setAttribute('aria-expanded', 'false');
      this.trigger.setAttribute('aria-controls', this.id + '-menu');

      // Hubungkan dengan <label for="..."> bila ada
      if (s.id) {
        const lbl = document.querySelector('label[for="' + CSS.escape(s.id) + '"]');
        if (lbl) {
          if (!lbl.id) lbl.id = this.id + '-label';
          this.trigger.setAttribute('aria-labelledby', lbl.id);
        }
      }

      this.labelEl = document.createElement('span');
      this.labelEl.className = 'simrs-dd-label';

      this.trigger.appendChild(this.labelEl);
      this.trigger.insertAdjacentHTML('beforeend', CHEVRON_SVG);
      this.wrapper.appendChild(this.trigger);

      // Floating Popover Panel (di-portal ke body agar bebas clipping overflow)
      this.menu = document.createElement('div');
      this.menu.id = this.id + '-menu';
      this.menu.className = 'simrs-dd-menu';
      this.menu.setAttribute('role', 'listbox');
      document.body.appendChild(this.menu);
    }

    _patchValueSetter() {
      // Menjaga sinkronisasi otomatis saat script lama mengubah `select.value = 'X'`
      const protoDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
      if (!protoDesc || !protoDesc.get || !protoDesc.set) return;

      const self = this;
      Object.defineProperty(this.select, 'value', {
        configurable: true,
        get() {
          return protoDesc.get.call(this);
        },
        set(val) {
          protoDesc.set.call(this, val);
          self.syncLabel();
          if (self.isOpen) self._syncSelectedState();
        },
      });
    }

    _bindEvents() {
      this._onTriggerClick = (e) => {
        e.preventDefault();
        if (this.select.disabled) return;
        this.isOpen ? this.close(true) : this.open();
      };

      this._onTriggerKeydown = (e) => {
        if (this.select.disabled) return;
        const key = e.key;

        if (key === 'ArrowDown' || key === 'ArrowUp') {
          e.preventDefault();
          if (!this.isOpen) {
            this.open();
          } else {
            this._moveHighlight(key === 'ArrowDown' ? 1 : -1);
          }
          return;
        }

        if (key === 'Enter' || key === ' ') {
          e.preventDefault();
          if (!this.isOpen) {
            this.open();
          } else if (this.highlightedIndex >= 0) {
            const btn = this.optionButtons[this.highlightedIndex];
            if (btn && !btn.classList.contains('is-disabled')) {
              this.selectByValue(btn.dataset.value);
            }
          }
          return;
        }

        if (key === 'Escape' && this.isOpen) {
          e.preventDefault();
          this.close(true);
          return;
        }

        if (key === 'Tab' && this.isOpen) {
          this.close(false);
          return;
        }

        // Pencarian cepat ketik huruf (type-ahead)
        if (key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
          this._handleTypeAhead(key);
        }
      };

      this._onSelectChange = () => {
        this.syncLabel();
        if (this.isOpen) this._syncSelectedState();
      };

      this._onFormReset = () => {
        setTimeout(() => this.sync(), 0);
      };

      this._onInvalid = (e) => {
        e.preventDefault();
        this.trigger.style.borderColor = '#ef4444';
        if (!this.select.form || this.select.form.querySelector(':invalid') === this.select) {
          this.trigger.focus();
        }
      };

      this.trigger.addEventListener('click', this._onTriggerClick);
      this.trigger.addEventListener('keydown', this._onTriggerKeydown);
      this.select.addEventListener('change', this._onSelectChange);
      this.select.addEventListener('invalid', this._onInvalid);

      if (this.select.form) {
        this.select.form.addEventListener('reset', this._onFormReset);
      }
    }

    _observeSelect() {
      // Menangkap pembaruan <option> dinamis dari AJAX (SimrsAjax / fetch) atau toggle disabled
      this.observer = new MutationObserver(() => {
        this.sync();
      });
      this.observer.observe(this.select, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['disabled', 'label', 'selected'],
      });
    }

    _renderOptions() {
      this.menu.innerHTML = '';
      this.optionButtons = [];

      const children = Array.from(this.select.children);
      if (children.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'simrs-dd-empty';
        empty.textContent = 'Tidak ada pilihan';
        this.menu.appendChild(empty);
        return;
      }

      const appendOptionBtn = (opt) => {
        if (opt.hidden) return;

        // Dukungan garis pemisah eksplisit via <option data-divider="true">
        if (opt.dataset.divider === 'true' && this.menu.children.length > 0) {
          const hr = document.createElement('div');
          hr.className = 'simrs-dd-divider';
          hr.setAttribute('role', 'separator');
          this.menu.appendChild(hr);
        }

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'simrs-dd-option';
        btn.setAttribute('role', 'option');
        btn.dataset.value = opt.value;
        btn.textContent = opt.textContent.trim();

        const isDisabled = opt.disabled || (opt.parentElement.tagName === 'OPTGROUP' && opt.parentElement.disabled);
        if (isDisabled) {
          btn.classList.add('is-disabled');
          btn.disabled = true;
          btn.setAttribute('aria-disabled', 'true');
        }

        const idx = this.optionButtons.length;
        btn.addEventListener('mouseenter', () => {
          if (!isDisabled) this._setHighlight(idx);
        });
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          if (!isDisabled) this.selectByValue(opt.value);
        });

        this.optionButtons.push(btn);
        this.menu.appendChild(btn);
      };

      children.forEach((node, idx) => {
        if (node.tagName === 'OPTGROUP') {
          if (idx > 0 && this.menu.children.length > 0) {
            const hr = document.createElement('div');
            hr.className = 'simrs-dd-divider';
            hr.setAttribute('role', 'separator');
            this.menu.appendChild(hr);
          }
          const grpLabel = (node.getAttribute('label') || '').trim();
          // Jika label optgroup diawali "_" atau kosong, tampilkan sebagai divider bersih saja (seperti gambar referensi)
          if (grpLabel && !grpLabel.startsWith('_')) {
            const lbl = document.createElement('div');
            lbl.className = 'simrs-dd-group-label';
            lbl.textContent = grpLabel;
            this.menu.appendChild(lbl);
          }
          Array.from(node.children).forEach((opt) => {
            if (opt.tagName === 'OPTION') appendOptionBtn(opt);
          });
        } else if (node.tagName === 'OPTION') {
          appendOptionBtn(node);
        }
      });

      this._syncSelectedState();
    }

    syncLabel() {
      const s = this.select;
      const selectedOpt = s.options[s.selectedIndex];
      const text = selectedOpt ? selectedOpt.textContent.trim() : (s.dataset.placeholder || 'Pilih...');
      const isPlaceholder = !selectedOpt || (selectedOpt.value === '' && selectedOpt.index === 0);

      this.labelEl.textContent = text;
      this.labelEl.classList.toggle('is-placeholder', isPlaceholder);

      const isDisabled = Boolean(s.disabled);
      this.trigger.disabled = isDisabled;
      this.wrapper.classList.toggle('is-disabled', isDisabled);
      if (isDisabled && this.isOpen) this.close(false);
    }

    _syncSelectedState() {
      const currentVal = this.select.value;
      let selectedIdx = -1;

      this.optionButtons.forEach((btn, i) => {
        const isSel = btn.dataset.value === currentVal;
        btn.classList.toggle('is-selected', isSel);
        btn.setAttribute('aria-selected', isSel ? 'true' : 'false');
        if (isSel) selectedIdx = i;
      });

      if (this.isOpen && selectedIdx >= 0) {
        this._setHighlight(selectedIdx);
      }
    }

    sync() {
      this.syncLabel();
      this._renderOptions();
    }

    position() {
      const rect = this.trigger.getBoundingClientRect();
      const gap = 6;
      const vw = window.innerWidth;
      const vh = window.innerHeight;

      const minWidth = Math.max(rect.width, 180);
      const maxWidth = Math.min(vw - 16, Math.max(minWidth, 320));
      this.menu.style.minWidth = minWidth + 'px';
      this.menu.style.maxWidth = maxWidth + 'px';

      // Ukur tinggi aktual panel
      const menuHeight = Math.min(this.menu.scrollHeight + 2, 296);
      const spaceBelow = vh - rect.bottom - gap - 12;
      const spaceAbove = rect.top - gap - 12;
      const openAbove = spaceBelow < menuHeight && spaceAbove > spaceBelow;

      let top = openAbove ? rect.top - gap - menuHeight : rect.bottom + gap;
      let left = rect.left;

      const actualWidth = Math.max(this.menu.offsetWidth, minWidth);
      if (left + actualWidth > vw - 8) {
        left = Math.max(8, vw - actualWidth - 8);
      }
      if (top < 8) top = 8;

      this.menu.classList.toggle('is-above', openAbove);
      this.menu.style.top = Math.round(top) + 'px';
      this.menu.style.left = Math.round(left) + 'px';
    }

    open() {
      if (this.select.disabled) return;
      if (activeInstance && activeInstance !== this) {
        activeInstance.close(false);
      }

      this._renderOptions();
      this.position();

      this.isOpen = true;
      activeInstance = this;
      this.wrapper.classList.add('is-open');
      this.menu.classList.add('is-open');
      this.trigger.setAttribute('aria-expanded', 'true');

      const selIdx = this.optionButtons.findIndex((b) => b.classList.contains('is-selected') && !b.classList.contains('is-disabled'));
      const firstEnabled = this.optionButtons.findIndex((b) => !b.classList.contains('is-disabled'));
      this._setHighlight(selIdx >= 0 ? selIdx : firstEnabled);

      if (this.highlightedIndex >= 0 && this.optionButtons[this.highlightedIndex]) {
        this.optionButtons[this.highlightedIndex].scrollIntoView({ block: 'nearest' });
      }
    }

    close(restoreFocus) {
      if (!this.isOpen) return;
      this.isOpen = false;
      if (activeInstance === this) activeInstance = null;

      this.wrapper.classList.remove('is-open');
      this.menu.classList.remove('is-open');
      this.trigger.setAttribute('aria-expanded', 'false');
      this._setHighlight(-1);

      if (restoreFocus) {
        this.trigger.focus({ preventScroll: true });
      }
    }

    selectByValue(val) {
      const prev = this.select.value;
      this.select.value = val;
      this.syncLabel();
      this.close(true);

      if (prev !== val) {
        this.select.dispatchEvent(new Event('input', { bubbles: true }));
        this.select.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }

    _setHighlight(index) {
      this.optionButtons.forEach((btn, i) => {
        btn.classList.toggle('is-highlighted', i === index);
      });
      this.highlightedIndex = index;
    }

    _moveHighlight(step) {
      const total = this.optionButtons.length;
      if (total === 0) return;

      let next = this.highlightedIndex;
      for (let i = 0; i < total; i++) {
        next = (next + step + total) % total;
        if (!this.optionButtons[next].classList.contains('is-disabled')) {
          this._setHighlight(next);
          this.optionButtons[next].scrollIntoView({ block: 'nearest' });
          return;
        }
      }
    }

    _handleTypeAhead(char) {
      clearTimeout(this.typeTimer);
      this.typeBuffer += char.toLowerCase();
      this.typeTimer = setTimeout(() => { this.typeBuffer = ''; }, 600);

      const idx = this.optionButtons.findIndex(
        (b) => !b.classList.contains('is-disabled') && b.textContent.toLowerCase().startsWith(this.typeBuffer)
      );
      if (idx >= 0) {
        if (this.isOpen) {
          this._setHighlight(idx);
          this.optionButtons[idx].scrollIntoView({ block: 'nearest' });
        } else {
          this.selectByValue(this.optionButtons[idx].dataset.value);
        }
      }
    }

    destroy() {
      this.close(false);
      if (this.observer) this.observer.disconnect();
      this.trigger.removeEventListener('click', this._onTriggerClick);
      this.trigger.removeEventListener('keydown', this._onTriggerKeydown);
      this.select.removeEventListener('change', this._onSelectChange);
      if (this.select.form) this.select.form.removeEventListener('reset', this._onFormReset);
      if (this.menu.parentNode) this.menu.parentNode.removeChild(this.menu);
      delete this.select[INSTANCE_KEY];
    }
  }

  function enhanceAll(root) {
    const scope = root || document;
    if (scope.tagName === 'SELECT') {
      if (shouldEnhance(scope)) new SimrsDropdownInstance(scope);
      return;
    }
    if (!scope.querySelectorAll) return;
    scope.querySelectorAll('select').forEach((sel) => {
      if (shouldEnhance(sel)) new SimrsDropdownInstance(sel);
    });
  }

  // Event global tutup saat klik luar & reposisi saat scroll/resize
  document.addEventListener('mousedown', (e) => {
    if (!activeInstance) return;
    const inTrigger = activeInstance.wrapper.contains(e.target);
    const inMenu = activeInstance.menu.contains(e.target);
    if (!inTrigger && !inMenu) {
      activeInstance.close(false);
    }
  });

  window.addEventListener('resize', () => {
    if (activeInstance) activeInstance.position();
  });

  window.addEventListener('scroll', (e) => {
    if (!activeInstance) return;
    // Jangan tutup jika user sedang menggulir di dalam menu dropdown itu sendiri
    if (e.target === activeInstance.menu) return;
    activeInstance.position();
  }, true);

  // Otomatis tangkap <select> baru yang di-inject secara dinamis (modal, filter dinamis, tab AJAX)
  function startDomObserver() {
    if (!document.body) return;
    const domObs = new MutationObserver((mutations) => {
      for (const m of mutations) {
        for (const node of m.addedNodes) {
          if (node.nodeType === 1) {
            if (node.tagName === 'SELECT' || node.querySelector?.('select')) {
              enhanceAll(node);
            }
          }
        }
      }
    });
    domObs.observe(document.body, { childList: true, subtree: true });
  }

  function boot() {
    enhanceAll(document);
    startDomObserver();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  // Public API untuk dipanggil manual bila diperlukan
  window.SimrsDropdown = {
    enhanceAll,
    refresh(el) {
      const target = typeof el === 'string' ? document.querySelector(el) : el;
      if (target && target[INSTANCE_KEY]) target[INSTANCE_KEY].sync();
    },
    closeAll() {
      if (activeInstance) activeInstance.close(false);
    },
  };
})(window, document);
