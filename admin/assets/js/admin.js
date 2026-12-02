(function () {
  'use strict';

  const qs = (sel, root = document) => root.querySelector(sel);
  const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  // 1. Theme persistence (auto / light / dark)
  function initTheme() {
    const root = document.documentElement;
    if (root.getAttribute('data-dark-disabled') === '1') {
      root.setAttribute('data-theme', 'light');
      return;
    }
    const saved = localStorage.getItem('ndt_admin_theme');
    if (saved === 'light' || saved === 'dark') {
      root.setAttribute('data-theme', saved);
    }
    const btn = qs('[data-theme-toggle]');
    if (!btn) return;
    btn.addEventListener('click', () => {
      const current = root.getAttribute('data-theme');
      const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
      let next = 'dark';
      if (current === 'dark') next = 'light';
      else if (current === 'light') next = 'dark';
      else next = prefersDark ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      localStorage.setItem('ndt_admin_theme', next);
    });
  }

  // 2. Sidebar collapse + Mobile drawer
  function initNavigation() {
    const shell = qs('.app-shell');
    const collapseBtn = qs('[data-sidebar-collapse]');
    if (shell && collapseBtn) {
      if (localStorage.getItem('ndt_sidebar_collapsed') === '1') {
        shell.classList.add('is-collapsed');
      }
      collapseBtn.addEventListener('click', () => {
        const collapsed = shell.classList.toggle('is-collapsed');
        localStorage.setItem('ndt_sidebar_collapsed', collapsed ? '1' : '0');
        collapseBtn.setAttribute('aria-expanded', String(!collapsed));
      });
    }

    const sidebar = qs('#admin-sidebar');
    const backdrop = qs('#sidebar-backdrop');
    const mobileBtn = qs('[data-mobile-menu]');
    if (sidebar && backdrop && mobileBtn) {
      const closeDrawer = () => {
        sidebar.classList.remove('is-open');
        backdrop.hidden = true;
        mobileBtn.setAttribute('aria-expanded', 'false');
      };
      const openDrawer = () => {
        sidebar.classList.add('is-open');
        backdrop.hidden = false;
        mobileBtn.setAttribute('aria-expanded', 'true');
      };
      mobileBtn.addEventListener('click', () => {
        if (sidebar.classList.contains('is-open')) closeDrawer();
        else openDrawer();
      });
      backdrop.addEventListener('click', closeDrawer);
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidebar.classList.contains('is-open')) {
          closeDrawer();
          mobileBtn.focus();
        }
      });
    }
  }

  // 3. User dropdown menu
  function initUserMenu() {
    const trigger = qs('[data-user-menu-btn]');
    const menu = qs('[data-user-menu-dropdown]');
    if (!trigger || !menu) return;

    const close = () => {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
    };

    trigger.addEventListener('click', (e) => {
      e.stopPropagation();
      const willOpen = menu.hidden;
      menu.hidden = !willOpen;
      trigger.setAttribute('aria-expanded', String(willOpen));
    });

    document.addEventListener('click', (e) => {
      if (!menu.hidden && !menu.contains(e.target) && e.target !== trigger) {
        close();
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !menu.hidden) {
        close();
        trigger.focus();
      }
    });
  }

  // 4. Global quick search across admin sections
  function initQuickSearch() {
    const input = qs('#global-quick-search');
    const pop = qs('#global-search-results');
    if (!input || !pop) return;

    const navLinks = qsa('.sidebar-nav .nav-link').map((a) => ({
      title: a.querySelector('.nav-label')?.textContent?.trim() || a.textContent.trim(),
      href: a.getAttribute('href') || '#',
    }));

    const render = (q) => {
      const term = q.trim().toLowerCase();
      if (!term) {
        pop.hidden = true;
        pop.replaceChildren();
        return;
      }
      const matches = navLinks.filter((item) => item.title.toLowerCase().includes(term));
      pop.replaceChildren();
      if (!matches.length) {
        const empty = document.createElement('div');
        empty.className = 'search-empty-msg';
        empty.textContent = 'موردی یافت نشد';
        pop.appendChild(empty);
      } else {
        matches.forEach((item) => {
          const a = document.createElement('a');
          a.href = item.href;
          a.textContent = item.title;
          pop.appendChild(a);
        });
      }
      pop.hidden = false;
    };

    input.addEventListener('input', () => render(input.value));
    input.addEventListener('focus', () => {
      if (input.value.trim()) render(input.value);
    });
    document.addEventListener('click', (e) => {
      if (!pop.contains(e.target) && e.target !== input) {
        pop.hidden = true;
      }
    });
    document.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        input.focus();
        input.select();
      }
    });
  }

  // 5. Toasts
  function initToasts() {
    qsa('.toast').forEach((toast) => {
      const closeBtn = qs('.toast-close', toast);
      const remove = () => toast.remove();
      closeBtn?.addEventListener('click', remove);
      let timer = window.setTimeout(remove, 6000);
      toast.addEventListener('mouseenter', () => window.clearTimeout(timer));
      toast.addEventListener('mouseleave', () => {
        timer = window.setTimeout(remove, 3500);
      });
    });
  }

  function shouldPublishOpen(form, submitter) {
    if (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) {
      if (submitter.value === 'preview-live' || submitter.formTarget === '_blank') {
        return false;
      }
      if (submitter.hasAttribute('data-publish-open')) {
        return true;
      }
    }
    return form.hasAttribute('data-publish-open');
  }

  function showInlineErrorToast(message) {
    const stack = qs('.toast-stack');
    if (!stack) return;
    const toast = document.createElement('div');
    toast.className = 'toast toast--error';
    toast.setAttribute('role', 'alert');
    const txt = document.createElement('span');
    txt.textContent = message;
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'toast-close';
    cls.textContent = '×';
    cls.addEventListener('click', () => toast.remove());
    toast.append(txt, cls);
    stack.appendChild(toast);
    window.setTimeout(() => toast.remove(), 6000);
  }

  async function runPublishAndOpen(form, submitter, preOpenedTab) {
    const btn = submitter instanceof HTMLButtonElement ? submitter : qs('button[type="submit"]', form);
    if (btn) {
      if (!btn.dataset.originalText) {
        btn.dataset.originalText = btn.textContent || '';
      }
      btn.disabled = true;
      btn.textContent = 'در حال انتشار...';
    }

    try {
      form.dispatchEvent(new CustomEvent('ndt:sync-before-submit'));

      const flushSel = form.getAttribute('data-flush-forms') || '';
      if (flushSel) {
        for (const f of qsa(flushSel)) {
          if (typeof f._ndtFlush === 'function') {
            const flushed = await f._ndtFlush();
            if (flushed === false) {
              try {
                if (preOpenedTab && !preOpenedTab.closed) preOpenedTab.close();
              } catch {
                // Ignore
              }
              if (btn) {
                btn.disabled = false;
                if (btn.dataset.originalText) btn.textContent = btn.dataset.originalText;
              }
              showInlineErrorToast('ابتدا خطاهای ذخیره‌سازی فرم را برطرف کنید.');
              return;
            }
          }
        }
      }

      const fd = new FormData(form);
      if ((submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) && submitter.name) {
        fd.set(submitter.name, submitter.value || '');
      }
      fd.set('ajax_publish', '1');

      const actionUrl = form.getAttribute('action') || window.location.href;
      const res = await fetch(actionUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
      });
      if (!res.ok) {
        throw new Error('HTTP ' + res.status);
      }
      const data = await res.json();

      if (data && data.ok && data.published_url) {
        if (preOpenedTab && !preOpenedTab.closed) {
          preOpenedTab.location.href = data.published_url;
          try {
            preOpenedTab.opener = null;
          } catch {
            // Ignore cross-origin opener guard
          }
        } else {
          window.open(data.published_url, '_blank', 'noopener');
        }
      } else {
        try {
          if (preOpenedTab && !preOpenedTab.closed) preOpenedTab.close();
        } catch {
          // Ignore
        }
      }

      window.dispatchEvent(new CustomEvent('ndt:clear-dirty', { detail: { form } }));
      const nextUrl = (data && data.redirect_url) ? data.redirect_url : window.location.href;
      window.location.href = nextUrl;
    } catch {
      try {
        if (preOpenedTab && !preOpenedTab.closed) preOpenedTab.close();
      } catch {
        // Ignore
      }
      if (btn) {
        btn.disabled = false;
        if (btn.dataset.originalText) btn.textContent = btn.dataset.originalText;
      }
      showInlineErrorToast('خطا در برقراری ارتباط با سرور هنگام انتشار. لطفاً دوباره تلاش کنید.');
    }
  }

  // 6. Accessible Confirmation Modal (replaces window.confirm)
  function initConfirmModal() {
    const dialog = qs('#confirm-modal');
    if (!dialog) return;
    const msgEl = qs('#confirm-modal-message', dialog);
    const okBtn = qs('#confirm-modal-ok', dialog);
    const cancelBtn = qs('#confirm-modal-cancel', dialog);
    let pendingForm = null;
    let pendingSubmitter = null;

    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (!(form instanceof HTMLFormElement)) return;
      const submitter = e.submitter;
      const msg = submitter?.getAttribute('data-confirm') || form.getAttribute('data-confirm');
      if (!msg || form.dataset.confirmed === '1') {
        return;
      }
      e.preventDefault();
      pendingForm = form;
      pendingSubmitter = submitter instanceof HTMLElement ? submitter : null;
      if (msgEl) msgEl.textContent = msg;
      dialog.showModal();
      okBtn?.focus();
    });

    okBtn?.addEventListener('click', () => {
      if (!pendingForm) return;
      const form = pendingForm;
      const submitter = pendingSubmitter;
      pendingForm = null;
      pendingSubmitter = null;
      dialog.close();

      qsa('input[data-confirm-injected]', form).forEach((el) => el.remove());

      if (shouldPublishOpen(form, submitter)) {
        if (!form.checkValidity()) {
          form.reportValidity?.();
          return;
        }
        const liveTab = window.open('about:blank', '_blank');
        runPublishAndOpen(form, submitter, liveTab);
        return;
      }

      if ((submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) && submitter.name) {
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = submitter.name;
        hidden.value = submitter.value || '';
        hidden.setAttribute('data-confirm-injected', '1');
        form.appendChild(hidden);
      }
      form.dataset.confirmed = '1';
      form.requestSubmit ? form.requestSubmit() : form.submit();
    });

    cancelBtn?.addEventListener('click', () => {
      if (pendingForm) delete pendingForm.dataset.confirmed;
      pendingForm = null;
      pendingSubmitter = null;
      dialog.close();
    });
  }

  function toFaDigits(value) {
    const map = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    return String(value).replace(/\d/g, (d) => map[Number(d)] ?? d);
  }

  // 7. Table Search, Status Pills & Attribute Filters
  function initTableFilters() {
    qsa('[data-filter-table]').forEach((wrap) => {
      const tableSel = wrap.getAttribute('data-filter-table');
      const table = tableSel ? qs(tableSel) : null;
      if (!table) return;
      const rows = qsa('tbody tr', table);
      const searchInput = qs('[data-table-search]', wrap);
      const selects = qsa('[data-table-select]', wrap);
      const pills = qsa('[data-status-pill]', wrap);
      const emptyBanner = qs('[data-table-empty]', wrap);
      const defaultExclude = wrap.getAttribute('data-default-exclude') || '';

      let activePill = '';
      const initialActive = pills.find((p) => p.classList.contains('is-active'));
      if (initialActive) {
        activePill = initialActive.getAttribute('data-status-pill') || 'active';
      }

      const apply = () => {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const criteria = selects.map((s) => ({
          attr: s.getAttribute('data-table-select'),
          val: s.value,
        }));
        let visible = 0;
        rows.forEach((tr) => {
          const rowStatus = tr.getAttribute('data-status') || '';
          let statusOk = true;
          if (activePill === 'active') {
            statusOk = !defaultExclude || rowStatus !== defaultExclude;
          } else if (activePill !== '' && activePill !== 'all') {
            statusOk = rowStatus === activePill;
          }
          const textOk = !q || tr.textContent.toLowerCase().includes(q);
          const attrOk = criteria.every((c) => !c.val || tr.getAttribute('data-' + c.attr) === c.val);
          const show = statusOk && textOk && attrOk;
          tr.hidden = !show;
          if (!show) {
            const cb = qs('input[data-bulk-row]', tr);
            if (cb && cb.checked) cb.checked = false;
          }
          if (show) visible++;
        });
        if (emptyBanner) emptyBanner.hidden = visible > 0;
        table.dispatchEvent(new CustomEvent('ndt:table-filtered'));
      };

      pills.forEach((pill) => {
        pill.addEventListener('click', () => {
          pills.forEach((p) => p.classList.remove('is-active'));
          pill.classList.add('is-active');
          activePill = pill.getAttribute('data-status-pill') || 'active';
          apply();
        });
      });

      searchInput?.addEventListener('input', apply);
      selects.forEach((s) => s.addEventListener('change', apply));
      if (pills.length) apply();
    });
  }

  // 8. Live Password Strength Meter & Form Saving State
  function initFormsAndStrength() {
    qsa('input[data-password-strength]').forEach((input) => {
      const targetId = input.getAttribute('data-password-strength');
      const box = targetId ? qs('#' + targetId) : null;
      if (!box) return;
      const fill = qs('.strength-fill', box);
      const text = qs('.strength-text', box);

      const evaluate = () => {
        const val = input.value;
        let score = 0;
        if (val.length >= 12) score++;
        if (/[a-z]/.test(val)) score++;
        if (/[A-Z]/.test(val)) score++;
        if (/[0-9]/.test(val)) score++;
        if (/[^a-zA-Z0-9\s]/.test(val)) score++;

        const labels = [
          'خیلی ضعیف (حداقل ۱۲ کاراکتر، حروف بزرگ/کوچک، عدد و نماد)',
          'ضعیف',
          'متوسط',
          'نسبتاً قوی',
          'قوی',
          'بسیار قوی و استاندارد',
        ];
        if (val.length) {
          box.dataset.score = String(score);
        } else {
          delete box.dataset.score;
        }
        if (text) {
          text.textContent = val.length ? 'قدرت رمز: ' + labels[score] : labels[0];
        }
      };

      input.addEventListener('input', evaluate);
      evaluate();
    });

    // Save indicator and publish new-tab flow on form submission
    document.addEventListener('submit', (e) => {
      if (e.defaultPrevented) return;
      const form = e.target;
      if (!(form instanceof HTMLFormElement)) return;
      const submitter = e.submitter;
      const confirmMsg =
        (submitter instanceof Element ? submitter.getAttribute('data-confirm') : null) ||
        form.getAttribute('data-confirm');
      if (confirmMsg && form.dataset.confirmed !== '1') return;

      if (shouldPublishOpen(form, submitter)) {
        e.preventDefault();
        const liveTab = window.open('about:blank', '_blank');
        runPublishAndOpen(form, submitter, liveTab);
        return;
      }

      if (
        submitter instanceof HTMLButtonElement &&
        submitter.formTarget !== '_blank' &&
        !submitter.hasAttribute('data-no-loading')
      ) {
        window.setTimeout(() => {
          submitter.dataset.originalText = submitter.textContent || '';
          submitter.disabled = true;
          submitter.textContent = 'در حال انجام...';
        }, 0);
      }
    });
  }

  // 9. Copy to Clipboard buttons
  function initCopyButtons() {
    qsa('[data-copy-text]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const value = btn.getAttribute('data-copy-text') || '';
        const orig = btn.textContent;
        try {
          await navigator.clipboard.writeText(value);
          btn.textContent = 'کپی شد ✓';
          window.setTimeout(() => {
            btn.textContent = orig;
          }, 2000);
        } catch {
          btn.textContent = 'خطا در کپی';
        }
      });
    });
  }

  // 10. Phase 2: Product Delete Confirmation Modal
  function initProductDeleteModal() {
    const dialog = qs('#product-delete-modal');
    if (!dialog) return;

    const idInput = qs('#delete-modal-id', dialog);
    const nameEl = qs('#delete-modal-name', dialog);
    const pathEl = qs('#delete-modal-path', dialog);
    const confirmInput = qs('#delete-confirm-title', dialog);
    const submitBtn = qs('#delete-confirm-submit', dialog);
    const targetSelect = qs('#delete-redirect-target', dialog);
    const refWarnBox = qs('#delete-ref-articles-warn', dialog);
    const refListEl = qs('#delete-ref-articles-list', dialog);
    let expectedTitle = '';

    qsa('[data-open-delete-modal]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const pid = btn.getAttribute('data-delete-id') || '';
        const title = btn.getAttribute('data-delete-title') || '';
        const slug = btn.getAttribute('data-delete-slug') || '';
        const refRaw = btn.getAttribute('data-ref-articles') || '[]';
        expectedTitle = title.trim();

        if (idInput) idInput.value = pid;
        if (nameEl) nameEl.textContent = '«' + title + '»';
        if (pathEl) pathEl.textContent = '/products/' + slug;
        if (confirmInput) {
          confirmInput.value = '';
          confirmInput.placeholder = title;
        }
        if (submitBtn) submitBtn.disabled = true;

        if (refWarnBox && refListEl) {
          refListEl.textContent = '';
          let refs = [];
          try {
            const parsed = JSON.parse(refRaw);
            if (Array.isArray(parsed)) refs = parsed;
          } catch {
            refs = [];
          }
          if (refs.length > 0) {
            refs.forEach((ra) => {
              const li = document.createElement('li');
              const t = String(ra?.title || '');
              const s = String(ra?.slug || '');
              const r = String(ra?.reason || '');
              li.textContent = t + (s ? ' (/articles/' + s + ')' : '') + (r ? ' — ' + r : '');
              refListEl.appendChild(li);
            });
            refWarnBox.hidden = false;
          } else {
            refWarnBox.hidden = true;
          }
        }

        if (targetSelect) {
          const selfPath = '/products/' + slug;
          Array.from(targetSelect.options).forEach((opt) => {
            opt.disabled = opt.value === selfPath || opt.value === selfPath + '.html';
          });
          if (targetSelect.value === selfPath || targetSelect.value === selfPath + '.html') {
            targetSelect.value = '/products';
          }
        }

        dialog.showModal();
        confirmInput?.focus();
      });
    });

    confirmInput?.addEventListener('input', () => {
      if (!submitBtn) return;
      submitBtn.disabled = confirmInput.value.trim() !== expectedTitle || expectedTitle === '';
    });

    qs('[data-close-delete-modal]', dialog)?.addEventListener('click', () => {
      dialog.close();
    });
  }

  // 11. Phase 2: Drag & Drop Product Reordering
  function initProductDragSort() {
    const tbody = qs('[data-sortable-body]');
    if (!tbody) return;

    const url = tbody.getAttribute('data-reorder-url') || '';
    const csrf = tbody.getAttribute('data-csrf') || '';
    let draggingRow = null;

    const refreshArrows = () => {
      const rows = qsa('tr[data-product-id]', tbody);
      rows.forEach((row, idx) => {
        const up = qs('button[name="direction"][value="up"]', row);
        const down = qs('button[name="direction"][value="down"]', row);
        if (up) up.disabled = idx === 0;
        if (down) down.disabled = idx === rows.length - 1;
      });
    };

    const persistOrder = async () => {
      if (!url || !csrf) return;
      const ids = qsa('tr[data-product-id]', tbody).map((r) => r.getAttribute('data-product-id') || '');
      const body = new URLSearchParams();
      body.set('_csrf', csrf);
      body.set('action', 'reorder');
      body.set('ajax', '1');
      ids.forEach((id) => {
        if (id) body.append('order[]', id);
      });
      try {
        await fetch(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          credentials: 'same-origin',
        });
      } catch {
        // Silent fallback: explicit up/down form buttons remain available
      }
    };

    qsa('tr[data-product-id]', tbody).forEach((row) => {
      row.addEventListener('dragstart', (e) => {
        if (e.target && e.target.closest('button, a, input, select, .kebab-wrap')) {
          e.preventDefault();
          return;
        }
        draggingRow = row;
        row.classList.add('is-dragging');
        if (e.dataTransfer) {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', row.getAttribute('data-product-id') || '');
        }
      });

      row.addEventListener('dragover', (e) => {
        if (!draggingRow || draggingRow === row) return;
        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
        row.classList.add('is-drop-target');
      });

      row.addEventListener('dragleave', () => {
        row.classList.remove('is-drop-target');
      });

      row.addEventListener('drop', (e) => {
        e.preventDefault();
        row.classList.remove('is-drop-target');
        if (!draggingRow || draggingRow === row) return;
        const rect = row.getBoundingClientRect();
        const after = e.clientY - rect.top > rect.height / 2;
        if (after) {
          row.after(draggingRow);
        } else {
          row.before(draggingRow);
        }
        refreshArrows();
        persistOrder();
      });

      row.addEventListener('dragend', () => {
        row.classList.remove('is-dragging');
        qsa('tr.is-drop-target', tbody).forEach((el) => el.classList.remove('is-drop-target'));
        draggingRow = null;
      });
    });
  }

  // 12. Phase 2: Product Editor Tabs
  function initEditorTabs() {
    const tabList = qs('[data-editor-tabs]');
    if (!tabList) return;
    const buttons = qsa('[data-tab-btn]', tabList);
    const panels = qsa('[data-tab-panel]');
    if (!buttons.length || !panels.length) return;

    const activate = (name, updateHash) => {
      buttons.forEach((btn) => {
        const match = btn.getAttribute('data-tab-btn') === name;
        btn.setAttribute('aria-selected', String(match));
      });
      panels.forEach((panel) => {
        panel.hidden = panel.getAttribute('data-tab-panel') !== name;
      });
      if (updateHash) {
        history.replaceState(null, '', '#tab-' + name);
      }
    };

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const target = btn.getAttribute('data-tab-btn');
        if (target) activate(target, true);
      });
    });

    const hashMatch = window.location.hash.match(/^#tab-([a-z0-9_-]+)$/);
    if (hashMatch && buttons.some((b) => b.getAttribute('data-tab-btn') === hashMatch[1])) {
      activate(hashMatch[1], false);
    }

    const form = qs('#product-editor-form');
    if (form) {
      form.addEventListener(
        'invalid',
        (e) => {
          const panel = e.target instanceof Element ? e.target.closest('[data-tab-panel]') : null;
          const tabName = panel?.getAttribute('data-tab-panel');
          if (tabName && panel.hidden) {
            activate(tabName, true);
          }
        },
        true
      );
    }
  }

  // 13. Phase 2: Layout Variant Switcher (specs vs showcase)
  function initVariantToggle() {
    const select = qs('[data-variant-select]');
    if (!select) return;
    const sections = qsa('[data-variant-section]');
    const sync = () => {
      const val = select.value;
      sections.forEach((sec) => {
        sec.hidden = sec.getAttribute('data-variant-section') !== val;
      });
    };
    select.addEventListener('change', sync);
    sync();
  }

  // 14. Phase 2: Repeatable Row Builders & Gallery Thumbnail Sync
  function syncThumbnailPreview(item) {
    const img = qs('[data-thumb-preview]', item);
    if (!img) return;
    const srcInput = qs('input[name$="[src]"], input[data-name-pattern$="[src]"]', item);
    const raw = (srcInput?.value || '').trim().replace(/[?#].*$/, '');
    const file = raw.split(/[\\/]/).pop() || '';
    const form = item.closest('form');
    const base = form?.getAttribute('data-img-base') || '../assets/projects-images/';
    if (file) {
      img.src = base + encodeURIComponent(file);
      img.hidden = false;
    } else {
      img.removeAttribute('src');
      img.hidden = true;
    }
  }

  function reindexRepeatableList(list) {
    const items = qsa('[data-repeatable-item]', list);
    items.forEach((item, idx) => {
      const sIdx = String(idx);
      qsa('input, textarea, select', item).forEach((el) => {
        let pat = el.getAttribute('data-name-pattern');
        if (!pat) {
          const curName = el.getAttribute('name') || '';
          if (/\[\d+\]/.test(curName)) {
            pat = curName.replace(/\[\d+\]/, '[__IDX__]');
            el.setAttribute('data-name-pattern', pat);
          }
        }
        if (pat) {
          el.setAttribute('name', pat.replace(/__IDX__/g, sIdx));
        }

        let idPat = el.getAttribute('data-id-pattern');
        if (!idPat) {
          const curId = el.getAttribute('id') || '';
          if (/-\d+$/.test(curId)) {
            idPat = curId.replace(/-\d+$/, '-__IDX__');
            el.setAttribute('data-id-pattern', idPat);
          }
        }
        if (idPat) {
          el.setAttribute('id', idPat.replace(/__IDX__/g, sIdx));
        }
      });

      qsa('[data-pick-dynamic]', item).forEach((btn) => {
        const raw = btn.getAttribute('data-pick-dynamic') || '';
        const parts = raw.split('|');
        if (parts[0]) btn.setAttribute('data-open-media-picker', parts[0].replace(/__IDX__/g, sIdx));
        if (parts[1]) btn.setAttribute('data-alt-target', parts[1].replace(/__IDX__/g, sIdx));
      });

      qsa('[data-open-media-picker]:not([data-pick-dynamic])', item).forEach((btn) => {
        const t = btn.getAttribute('data-open-media-picker') || '';
        const a = btn.getAttribute('data-alt-target') || '';
        if (/-\d+$/.test(t)) {
          btn.setAttribute('data-open-media-picker', t.replace(/-\d+$/, '-' + sIdx));
        }
        if (/-\d+$/.test(a)) {
          btn.setAttribute('data-alt-target', a.replace(/-\d+$/, '-' + sIdx));
        }
      });

      const upBtn = qs('[data-move-row="up"]', item);
      const downBtn = qs('[data-move-row="down"]', item);
      if (upBtn) upBtn.disabled = idx === 0;
      if (downBtn) downBtn.disabled = idx === items.length - 1;
    });
  }

  function initRepeatableGroups() {
    const form = qs('#product-editor-form') || document;

    qsa('[data-repeatable-list]', form).forEach((list) => {
      reindexRepeatableList(list);
      qsa('[data-repeatable-item]', list).forEach(syncThumbnailPreview);
    });

    form.addEventListener('click', (e) => {
      const target = e.target instanceof Element ? e.target : null;
      if (!target) return;

      const addBtn = target.closest('[data-add-row]');
      if (addBtn) {
        const key = addBtn.getAttribute('data-add-row');
        const container = key ? qs('[data-repeatable="' + key + '"]', form) : null;
        const tpl = container ? qs('template[data-row-template="' + key + '"]', container) : null;
        const list = container ? qs('[data-repeatable-list="' + key + '"]', container) : null;
        if (tpl && list && tpl.content.firstElementChild) {
          const clone = tpl.content.firstElementChild.cloneNode(true);
          list.appendChild(clone);
          reindexRepeatableList(list);
          syncThumbnailPreview(clone);
          form.dispatchEvent(new Event('input', { bubbles: true }));
          const firstField = qs('input, textarea', clone);
          firstField?.focus();
        }
        return;
      }

      const removeBtn = target.closest('[data-remove-row]');
      if (removeBtn) {
        const item = removeBtn.closest('[data-repeatable-item]');
        const list = item?.parentElement;
        if (item && list) {
          item.remove();
          reindexRepeatableList(list);
          form.dispatchEvent(new Event('input', { bubbles: true }));
        }
        return;
      }

      const moveBtn = target.closest('[data-move-row]');
      if (moveBtn) {
        const dir = moveBtn.getAttribute('data-move-row');
        const item = moveBtn.closest('[data-repeatable-item]');
        const list = item?.parentElement;
        if (item && list) {
          if (dir === 'up' && item.previousElementSibling) {
            item.previousElementSibling.before(item);
          } else if (dir === 'down' && item.nextElementSibling) {
            item.nextElementSibling.after(item);
          }
          reindexRepeatableList(list);
          form.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }
    });

    form.addEventListener('input', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLInputElement)) return;
      const name = target.getAttribute('name') || '';
      if (name.endsWith('[src]')) {
        const item = target.closest('[data-repeatable-item]');
        if (item) syncThumbnailPreview(item);
      }
    });
  }

  // 15. Phase 2: Media Picker & Inline Quick Upload Modal
  function initMediaPicker() {
    const dialog = qs('#media-picker-modal');
    if (!dialog || dialog.hasAttribute('data-custom-media-picker')) return;

    const searchInput = qs('#media-picker-search', dialog);
    const grid = qs('#media-picker-grid', dialog);
    const closeBtn = qs('[data-close-media-picker]', dialog);
    const uploadFile = qs('#quick-upload-file', dialog);
    const uploadAlt = qs('#quick-upload-alt', dialog);
    const uploadBtn = qs('#quick-upload-btn', dialog);
    const uploadErr = qs('#quick-upload-err', dialog);

    let targetInputId = '';
    let targetAltId = '';

    const applyPickedImage = (filename, altText) => {
      const targetInput = targetInputId ? qs('#' + CSS.escape(targetInputId)) : null;
      if (targetInput) {
        targetInput.value = filename;
        targetInput.dispatchEvent(new Event('input', { bubbles: true }));
        targetInput.dispatchEvent(new Event('change', { bubbles: true }));
      }
      if (targetAltId && altText) {
        const altInput = qs('#' + CSS.escape(targetAltId));
        if (altInput && !altInput.value.trim()) {
          altInput.value = altText;
          altInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }
      dialog.close();
    };

    document.addEventListener('click', (e) => {
      const opener = e.target instanceof Element ? e.target.closest('[data-open-media-picker]') : null;
      if (!opener) return;
      targetInputId = opener.getAttribute('data-open-media-picker') || '';
      targetAltId = opener.getAttribute('data-alt-target') || '';
      if (searchInput) searchInput.value = '';
      if (uploadErr) {
        uploadErr.textContent = '';
        uploadErr.hidden = true;
      }
      qsa('.media-pick-item', grid).forEach((el) => {
        el.hidden = false;
      });
      dialog.showModal();
    });

    closeBtn?.addEventListener('click', () => dialog.close());

    searchInput?.addEventListener('input', () => {
      const q = searchInput.value.trim().toLowerCase();
      qsa('.media-pick-item', grid).forEach((item) => {
        const fn = (item.getAttribute('data-pick-filename') || '').toLowerCase();
        const alt = (item.getAttribute('data-pick-alt') || '').toLowerCase();
        item.hidden = !!q && !fn.includes(q) && !alt.includes(q);
      });
    });

    grid?.addEventListener('click', (e) => {
      const btn = e.target instanceof Element ? e.target.closest('.media-pick-item') : null;
      if (!btn) return;
      const fn = btn.getAttribute('data-pick-filename') || '';
      const alt = btn.getAttribute('data-pick-alt') || '';
      if (fn) applyPickedImage(fn, alt);
    });

    uploadBtn?.addEventListener('click', async () => {
      if (!uploadFile || !uploadAlt || !uploadBtn) return;
      const showErr = (msg) => {
        if (!uploadErr) return;
        uploadErr.textContent = msg;
        uploadErr.hidden = !msg;
      };
      showErr('');

      const file = uploadFile.files && uploadFile.files[0];
      if (!file) {
        showErr('لطفاً ابتدا یک فایل تصویر انتخاب کنید.');
        return;
      }
      let alt = uploadAlt.value.trim();
      if (!alt) {
        alt = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim() || 'تصویر';
      }
      if (alt.length < 3) {
        alt = alt + ' سایت';
      }

      const fd = new FormData();
      fd.set('_csrf', uploadBtn.getAttribute('data-csrf') || '');
      fd.set('action', 'media-upload');
      fd.set('ajax', '1');
      fd.set('image', file);
      fd.set('alt', alt);

      const origText = uploadBtn.textContent || 'آپلود';
      uploadBtn.disabled = true;
      uploadBtn.textContent = 'در حال آپلود...';

      try {
        const res = await fetch(uploadBtn.getAttribute('data-upload-url') || '', {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (!data || !data.ok) {
          showErr((data && data.error) || 'خطا در آپلود تصویر.');
          return;
        }
        const fn = String(data.filename || '');
        if (grid && fn) {
          const itemBtn = document.createElement('button');
          itemBtn.type = 'button';
          itemBtn.className = 'media-pick-item';
          itemBtn.setAttribute('data-pick-filename', fn);
          itemBtn.setAttribute('data-pick-alt', alt);

          const imgEl = document.createElement('img');
          imgEl.src = '../assets/projects-images/' + encodeURIComponent(fn);
          imgEl.alt = alt;
          imgEl.loading = 'lazy';

          const nameSpan = document.createElement('span');
          nameSpan.className = 'mono text-sm break-all';
          nameSpan.textContent = fn;

          itemBtn.append(imgEl, nameSpan);
          grid.prepend(itemBtn);
        }
        uploadFile.value = '';
        uploadAlt.value = '';
        if (fn) applyPickedImage(fn, alt);
      } catch {
        showErr('ارتباط با سرور هنگام آپلود برقرار نشد.');
      } finally {
        uploadBtn.disabled = false;
        uploadBtn.textContent = origText;
      }
    });
  }

  // 16. Phase 2: Live SEO Checklist & Character Counters
  function initCountersAndSeoAudit() {
    const counters = qsa('[data-counter-for]');
    const updateCounter = (badge) => {
      const id = badge.getAttribute('data-counter-for');
      const input = id ? qs('#' + CSS.escape(id)) : null;
      if (!input) return;
      const len = input.value.trim().length;
      const min = Number(badge.getAttribute('data-ideal-min') || 0);
      const max = Number(badge.getAttribute('data-ideal-max') || 999);
      badge.textContent = len + ' / ' + max + ' کاراکتر';
      badge.classList.remove('char-counter--ok', 'char-counter--warn', 'char-counter--err');
      if (len === 0) {
        // default neutral
      } else if (len > max) {
        badge.classList.add('char-counter--err');
      } else if (len < min) {
        badge.classList.add('char-counter--warn');
      } else {
        badge.classList.add('char-counter--ok');
      }
    };

    counters.forEach((badge) => {
      const id = badge.getAttribute('data-counter-for');
      const input = id ? qs('#' + CSS.escape(id)) : null;
      if (input) {
        input.addEventListener('input', () => updateCounter(badge));
      }
      updateCounter(badge);
    });

    const checklist = qs('#seo-live-checklist');
    const form = qs('#product-editor-form');
    if (!checklist || !form) return;

    const evaluateSeo = () => {
      const titleFa = (qs('#f-title-fa', form)?.value || '').trim();
      const metaTitle = (qs('#f-seo-title', form)?.value || '').trim();
      const metaDesc = (qs('#f-seo-desc', form)?.value || '').trim();
      const cover = (qs('#f-cover-image', form)?.value || '').trim();
      const coverAlt = (qs('#f-cover-alt', form)?.value || '').trim();
      const ogImg = (qs('#f-og-img', form)?.value || '').trim();
      const faqInputs = qsa('[data-faq-row] input[data-seo-watch="faq"]', form);
      const validFaqs = faqInputs.filter((el) => el.value.trim().length > 3).length;

      const checks = {
        title: (metaTitle || titleFa).length > 0 && (metaTitle || titleFa).length <= 60,
        desc: metaDesc.length >= 120 && metaDesc.length <= 160,
        cover: cover.length > 0 && (ogImg.length > 0 || cover.length > 0),
        alt: coverAlt.length >= 3,
        faqs: validFaqs >= 3,
      };

      Object.entries(checks).forEach(([key, ok]) => {
        const li = qs('[data-seo-item="' + key + '"]', checklist);
        if (!li) return;
        li.classList.toggle('is-ok', ok);
        li.classList.toggle('is-warn', !ok);
      });
    };

    form.addEventListener('input', evaluateSeo);
    form.addEventListener('change', evaluateSeo);
    evaluateSeo();
  }

  // 17. Phase 2: Dirty State, LocalStorage Draft Backup & Background Autosave
  function initEditorAutosave() {
    const form = qs('#product-editor-form');
    if (!form) return;

    const pid = Number(form.getAttribute('data-product-id') || '0');
    const autosaveUrl = form.getAttribute('data-autosave-url') || '';
    const versionInput = qs('#product-version-input', form);
    const dirtyEl = qs('[data-dirty-indicator]', form);
    const statusEl = qs('[data-autosave-status]');
    const lsKey = 'ndt_product_draft_' + (pid > 0 ? pid : 'new');

    let isDirty = false;
    let submitting = false;
    let timer = 0;

    const setDirty = (state) => {
      isDirty = state;
      if (dirtyEl) {
        dirtyEl.textContent = state ? 'تغییرات ذخیره‌نشده وجود دارد' : 'همهٔ تغییرات ذخیره شده‌اند';
      }
    };

    const saveLocalBackup = () => {
      try {
        const fd = new FormData(form);
        const snapshot = {};
        fd.forEach((v, k) => {
          if (k === '_csrf' || k === 'action') return;
          if (typeof v === 'string') {
            if (!Object.prototype.hasOwnProperty.call(snapshot, k)) snapshot[k] = v;
            else if (Array.isArray(snapshot[k])) snapshot[k].push(v);
            else snapshot[k] = [snapshot[k], v];
          }
        });
        localStorage.setItem(lsKey, JSON.stringify({ ts: Date.now(), fields: snapshot }));
      } catch {
        // Ignore storage quota issues
      }
    };

    const runServerAutosave = async () => {
      if (pid <= 0 || !autosaveUrl || submitting) return;
      const fd = new FormData(form);
      fd.set('action', 'autosave');
      if (statusEl) statusEl.textContent = 'در حال ذخیرهٔ خودکار...';

      try {
        const res = await fetch(autosaveUrl, {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (data && data.ok) {
          if (data.version && versionInput) {
            versionInput.value = String(data.version);
          }
          setDirty(false);
          if (statusEl) statusEl.textContent = 'ذخیرهٔ خودکار: ' + (data.saved_at || 'انجام شد');
        } else {
          if (statusEl) statusEl.textContent = 'هشدار ذخیرهٔ خودکار';
        }
      } catch {
        if (statusEl) statusEl.textContent = 'ذخیرهٔ خودکار موقتاً قطع شد';
      }
    };

    const scheduleAutosave = () => {
      setDirty(true);
      saveLocalBackup();
      if (pid <= 0) return;
      window.clearTimeout(timer);
      timer = window.setTimeout(runServerAutosave, 2500);
    };

    form.addEventListener('input', scheduleAutosave);
    form.addEventListener('change', scheduleAutosave);

    form.addEventListener('submit', () => {
      submitting = true;
      window.clearTimeout(timer);
      setDirty(false);
      try {
        localStorage.removeItem(lsKey);
      } catch {
        // Ignore
      }
    });

    window.addEventListener('beforeunload', (e) => {
      if (isDirty && !submitting) {
        e.preventDefault();
        e.returnValue = '';
      }
    });
  }

  // 18. Phase 3: Article Delete Modal & Bulk Select-All
  function initArticleListControls() {
    qsa('[data-select-all]').forEach((master) => {
      const sel = master.getAttribute('data-select-all');
      const table = sel ? qs(sel) : null;
      if (!table) return;
      master.addEventListener('change', () => {
        qsa('tbody tr:not([hidden]) input[data-bulk-row]', table).forEach((cb) => {
          cb.checked = master.checked;
        });
        table.dispatchEvent(new CustomEvent('ndt:selection-changed'));
      });
    });

    const dialog = qs('#article-delete-modal');
    if (!dialog) return;
    const idInput = qs('#art-delete-modal-id', dialog);
    const nameEl = qs('#art-delete-modal-name', dialog);
    const pathEl = qs('#art-delete-modal-path', dialog);
    const confirmInput = qs('#art-delete-confirm-title', dialog);
    const submitBtn = qs('#art-delete-confirm-submit', dialog);
    const targetSelect = qs('#art-delete-redirect-target', dialog);
    let expectedTitle = '';

    qsa('[data-open-article-delete-modal]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const aid = btn.getAttribute('data-delete-id') || '';
        const title = btn.getAttribute('data-delete-title') || '';
        const slug = btn.getAttribute('data-delete-slug') || '';
        expectedTitle = title.trim();

        if (idInput) idInput.value = aid;
        if (nameEl) nameEl.textContent = '«' + title + '»';
        if (pathEl) pathEl.textContent = '/articles/' + slug;
        if (confirmInput) {
          confirmInput.value = '';
          confirmInput.placeholder = title;
        }
        if (submitBtn) submitBtn.disabled = true;

        if (targetSelect) {
          const selfPath = '/articles/' + slug;
          Array.from(targetSelect.options).forEach((opt) => {
            opt.disabled = opt.value === selfPath || opt.value === selfPath + '.html';
          });
          if (targetSelect.value === selfPath || targetSelect.value === selfPath + '.html') {
            targetSelect.value = '/articles';
          }
        }

        dialog.showModal();
        confirmInput?.focus();
      });
    });

    confirmInput?.addEventListener('input', () => {
      if (!submitBtn) return;
      submitBtn.disabled = confirmInput.value.trim() !== expectedTitle || expectedTitle === '';
    });

    qs('[data-close-article-delete-modal]', dialog)?.addEventListener('click', () => {
      dialog.close();
    });
  }

  // 19. Stage A: Kebab Action Menus (⋯)
  function initKebabMenus() {
    if (!qs('[data-kebab-menu]')) return;

    const closeAll = (exceptWrap = null) => {
      qsa('[data-kebab-menu]').forEach((wrap) => {
        if (wrap === exceptWrap) return;
        const btn = qs('[data-kebab-toggle]', wrap);
        const panel = qs('[data-kebab-panel]', wrap);
        if (panel) {
          panel.hidden = true;
          panel.classList.remove('kebab-dropdown--up');
          panel.style.left = '';
          panel.style.top = '';
        }
        btn?.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('is-open');
        wrap.closest('tr')?.classList.remove('is-kebab-active');
        wrap.closest('.table-wrap')?.classList.remove('has-kebab-open');
      });
    };

    const positionPanel = (btn, panel) => {
      const btnRect = btn.getBoundingClientRect();
      const panelRect = panel.getBoundingClientRect();
      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const margin = 12;

      // Anchor inward from the button's left edge in RTL so edge-left menus never clip offscreen
      let left = btnRect.left;
      if (left + panelRect.width > vw - margin) {
        left = vw - panelRect.width - margin;
      }
      if (left < margin) {
        left = margin;
      }

      let top = btnRect.bottom + 4;
      let openUp = false;
      if (top + panelRect.height > vh - margin && btnRect.top - 4 - panelRect.height >= margin) {
        top = btnRect.top - panelRect.height - 4;
        openUp = true;
      } else if (top + panelRect.height > vh - margin) {
        top = Math.max(margin, vh - panelRect.height - margin);
      }

      panel.classList.toggle('kebab-dropdown--up', openUp);
      panel.style.left = Math.round(left) + 'px';
      panel.style.top = Math.round(top) + 'px';
    };

    document.addEventListener('click', (e) => {
      const target = e.target instanceof Element ? e.target : null;
      const toggleBtn = target?.closest('[data-kebab-toggle]');
      if (toggleBtn) {
        e.preventDefault();
        e.stopPropagation();
        const wrap = toggleBtn.closest('[data-kebab-menu]');
        const panel = wrap ? qs('[data-kebab-panel]', wrap) : null;
        if (!wrap || !panel) return;
        const isOpening = panel.hidden;
        closeAll(wrap);
        if (!isOpening) {
          closeAll();
          return;
        }
        panel.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'true');
        wrap.classList.add('is-open');
        wrap.closest('tr')?.classList.add('is-kebab-active');
        wrap.closest('.table-wrap')?.classList.add('has-kebab-open');
        positionPanel(toggleBtn, panel);
        return;
      }

      if (target?.closest('[data-kebab-panel]')) {
        return;
      }
      closeAll();
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closeAll();
    });

    window.addEventListener('resize', () => closeAll());
    document.addEventListener(
      'scroll',
      (e) => {
        if (e.target instanceof Element && e.target.closest('[data-kebab-panel]')) return;
        closeAll();
      },
      true
    );
  }

  // 20. Stage A: Clickable Table Rows
  function initClickableRows() {
    qsa('tr[data-row-href]').forEach((row) => {
      row.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;
        if (target.closest('a, button, input, select, textarea, label, form, .kebab-wrap, .drag-handle, dialog')) {
          return;
        }
        const sel = window.getSelection ? window.getSelection().toString().trim() : '';
        if (sel.length > 0) return;
        const href = row.getAttribute('data-row-href');
        if (href) window.location.href = href;
      });
    });
  }

  // 21. Stage A: Contextual Bulk Bar
  function initBulkContextBar() {
    qsa('[data-bulk-bar]').forEach((bar) => {
      const sel = bar.getAttribute('data-bulk-bar');
      const table = sel ? qs(sel) : null;
      if (!table) return;
      const countEl = qs('[data-bulk-count]', bar);
      const masterCb = qs('[data-select-all]', table);
      const bulkOp = qs('select[name="bulk_op"]', bar);
      const bulkCat = qs('select[name="bulk_category"]', bar);

      const syncCatVisibility = () => {
        if (!bulkOp || !bulkCat) return;
        bulkCat.hidden = bulkOp.value !== 'set-category';
      };

      const sync = () => {
        const visibleCbs = qsa('tbody tr:not([hidden]) input[data-bulk-row]', table);
        const checked = visibleCbs.filter((cb) => cb.checked);
        const count = checked.length;
        bar.hidden = count === 0;
        if (countEl) {
          countEl.textContent = toFaDigits(count) + ' مورد انتخاب شده';
        }
        if (masterCb) {
          masterCb.checked = visibleCbs.length > 0 && count === visibleCbs.length;
          masterCb.indeterminate = count > 0 && count < visibleCbs.length;
        }
      };

      table.addEventListener('change', (e) => {
        if (e.target instanceof Element && e.target.matches('input[data-bulk-row]')) {
          sync();
        }
      });
      table.addEventListener('ndt:table-filtered', sync);
      table.addEventListener('ndt:selection-changed', sync);
      bulkOp?.addEventListener('change', syncCatVisibility);
      syncCatVisibility();
      sync();
    });
  }

  // 22. Stage A: Generic Modal Triggers & Auto-Open
  function initGenericModals() {
    qsa('[data-open-modal]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = btn.getAttribute('data-open-modal');
        const dialog = id ? qs('#' + CSS.escape(id)) : null;
        if (dialog && typeof dialog.showModal === 'function') {
          dialog.showModal();
        }
      });
    });

    qsa('[data-close-modal]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = btn.getAttribute('data-close-modal');
        const dialog = id ? qs('#' + CSS.escape(id)) : btn.closest('dialog');
        if (dialog && typeof dialog.close === 'function') {
          dialog.close();
        }
      });
    });

    qsa('dialog.admin-modal').forEach((dialog) => {
      dialog.addEventListener('click', (e) => {
        if (e.target === dialog) dialog.close();
      });
      if (dialog.getAttribute('data-auto-open') === '1' && !dialog.open) {
        dialog.showModal();
      }
    });
  }

  // 23. Stage A: Dedicated Media Library UI (?p=media)
  function initMediaLibrary() {
    const dropzone = qs('[data-media-dropzone]');
    if (dropzone) {
      const input = qs('[data-dropzone-input]', dropzone);
      const countBadge = qs('[data-dropzone-count]', dropzone);

      const updateFilesBadge = () => {
        if (!countBadge || !input) return;
        const n = input.files ? input.files.length : 0;
        countBadge.hidden = n === 0;
        if (n > 0) {
          countBadge.textContent = toFaDigits(n) + ' تصویر انتخاب شد';
        }
      };

      dropzone.addEventListener('click', (e) => {
        if (e.target !== input) input?.click();
      });

      input?.addEventListener('change', updateFilesBadge);

      ['dragenter', 'dragover'].forEach((evt) => {
        dropzone.addEventListener(evt, (e) => {
          e.preventDefault();
          dropzone.classList.add('is-dragover');
        });
      });

      ['dragleave', 'drop'].forEach((evt) => {
        dropzone.addEventListener(evt, (e) => {
          e.preventDefault();
          dropzone.classList.remove('is-dragover');
        });
      });

      dropzone.addEventListener('drop', (e) => {
        if (!input || !e.dataTransfer?.files?.length) return;
        try {
          input.files = e.dataTransfer.files;
        } catch {
          // Some browsers restrict programmatic FileList assignment
        }
        updateFilesBadge();
      });
    }

    const lib = qs('[data-media-library]');
    if (lib) {
      const pills = qsa('[data-media-usage-filter]', lib);
      const searchInput = qs('[data-media-search]', lib);
      const cards = qsa('[data-media-card]', lib);
      const emptyEl = qs('[data-media-empty]', lib);
      let usageFilter = 'all';

      const applyMediaFilter = () => {
        const q = (searchInput?.value || '').trim().toLowerCase();
        let visible = 0;
        cards.forEach((card) => {
          const used = card.getAttribute('data-used') || 'unused';
          const hay = card.getAttribute('data-search') || '';
          const okUsage = usageFilter === 'all' || used === usageFilter;
          const okQuery = !q || hay.includes(q);
          const show = okUsage && okQuery;
          card.hidden = !show;
          if (show) visible++;
        });
        if (emptyEl) emptyEl.hidden = visible > 0;
      };

      pills.forEach((pill) => {
        pill.addEventListener('click', () => {
          pills.forEach((p) => p.classList.remove('is-active'));
          pill.classList.add('is-active');
          usageFilter = pill.getAttribute('data-media-usage-filter') || 'all';
          applyMediaFilter();
        });
      });

      searchInput?.addEventListener('input', applyMediaFilter);
    }

    const modal = qs('#media-detail-modal');
    if (modal) {
      const imgEl = qs('#media-detail-img', modal);
      const dimsEl = qs('#media-detail-dims', modal);
      const pathInput = qs('#media-detail-path', modal);
      const usageWrap = qs('#media-detail-usage', modal);
      const copyBtn = qs('#media-detail-copy', modal);
      const closeBtn = qs('[data-close-media-detail]', modal);

      qsa('[data-open-media-detail]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const fn = btn.getAttribute('data-filename') || '';
          const src = btn.getAttribute('data-src') || '';
          const alt = btn.getAttribute('data-alt') || fn;
          const dims = btn.getAttribute('data-dims') || '';
          const usageRaw = btn.getAttribute('data-usage') || '[]';

          if (imgEl) {
            imgEl.setAttribute('src', src);
            imgEl.setAttribute('alt', alt);
          }
          if (dimsEl) dimsEl.textContent = dims;
          if (pathInput) pathInput.value = 'assets/projects-images/' + fn;

          if (usageWrap) {
            usageWrap.textContent = '';
            let list = [];
            try {
              const parsed = JSON.parse(usageRaw);
              if (Array.isArray(parsed)) list = parsed;
            } catch {
              list = [];
            }
            if (!list.length) {
              const emptyTag = document.createElement('span');
              emptyTag.className = 'badge badge--warn';
              emptyTag.textContent = 'این تصویر هنوز در هیچ محصول یا مقاله‌ای استفاده نشده است.';
              usageWrap.appendChild(emptyTag);
            } else {
              list.forEach((u) => {
                const tag = document.createElement('span');
                tag.className = 'badge badge--neutral';
                tag.textContent = String(u?.type === 'article' ? 'مقاله: ' : 'محصول: ') + String(u?.title || '');
                usageWrap.appendChild(tag);
              });
            }
          }

          modal.showModal();
        });
      });

      copyBtn?.addEventListener('click', async () => {
        if (!pathInput) return;
        const orig = copyBtn.textContent;
        try {
          await navigator.clipboard.writeText(pathInput.value);
          copyBtn.textContent = 'کپی شد ✓';
          window.setTimeout(() => {
            copyBtn.textContent = orig;
          }, 1800);
        } catch {
          copyBtn.textContent = 'خطا';
        }
      });

      closeBtn?.addEventListener('click', () => modal.close());
    }
  }

  initTheme();
  initNavigation();
  initUserMenu();
  initQuickSearch();
  initToasts();
  initConfirmModal();
  initTableFilters();
  initFormsAndStrength();
  initCopyButtons();
  initProductDeleteModal();
  initProductDragSort();
  initEditorTabs();
  initVariantToggle();
  initRepeatableGroups();
  initMediaPicker();
  initCountersAndSeoAudit();
  initEditorAutosave();
  initArticleListControls();
  initKebabMenus();
  initClickableRows();
  initBulkContextBar();
  initGenericModals();
  initMediaLibrary();
})();
