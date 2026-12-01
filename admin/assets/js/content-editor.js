(function () {
  'use strict';

  const qs = (sel, root = document) => root.querySelector(sel);
  const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  // 1. Page Quick Switcher (flush unsaved drafts before leaving)
  const switcher = qs('#page-quick-switch');
  if (switcher) {
    switcher.addEventListener('change', async () => {
      const base = switcher.getAttribute('data-base-content-url') || '?p=content';
      const val = switcher.value;
      if (!val) return;
      const slotsForm = qs('#content-slots-form');
      const seoForm = qs('#page-seo-form');
      if (slotsForm && typeof slotsForm._ndtFlush === 'function') {
        await slotsForm._ndtFlush();
      }
      if (seoForm && typeof seoForm._ndtFlush === 'function') {
        await seoForm._ndtFlush();
      }
      window.dispatchEvent(new CustomEvent('ndt:clear-dirty'));
      window.location.href = base + '&page=' + encodeURIComponent(val);
    });
  }

  qsa('a[data-flush-before-nav]').forEach((link) => {
    link.addEventListener('click', async (e) => {
      const href = link.getAttribute('href');
      if (!href) return;
      e.preventDefault();
      const slotsForm = qs('#content-slots-form');
      const seoForm = qs('#page-seo-form');
      if (slotsForm && typeof slotsForm._ndtFlush === 'function') {
        await slotsForm._ndtFlush();
      }
      if (seoForm && typeof seoForm._ndtFlush === 'function') {
        await seoForm._ndtFlush();
      }
      window.dispatchEvent(new CustomEvent('ndt:clear-dirty'));
      window.location.href = href;
    });
  });

  // 2. Local Slot Filtering (section, type, search text)
  function initSlotFilters() {
    const cards = qsa('[data-slot-card]');
    if (!cards.length) return;

    const searchInput = qs('#slot-local-search');
    const typeSelect = qs('#slot-type-filter');
    const sectionBtns = qsa('[data-section-filter]');
    let activeSection = '';

    const applyFilters = () => {
      const term = (searchInput?.value || '').trim().toLowerCase();
      const tFilter = typeSelect?.value || '';

      cards.forEach((card) => {
        const sec = card.getAttribute('data-section') || '';
        const typ = card.getAttribute('data-slot-type') || '';
        const isDraft = card.getAttribute('data-is-draft') === '1';

        const secOk = !activeSection || sec === activeSection;
        const typeOk =
          !tFilter ||
          (tFilter === 'draft' ? isDraft : typ === tFilter);

        let textOk = true;
        if (term) {
          const valEl = qs('input, textarea', card);
          const curVal = valEl ? valEl.value.toLowerCase() : '';
          const txt = (card.textContent || '').toLowerCase() + ' ' + curVal;
          textOk = txt.includes(term);
        }

        card.hidden = !(secOk && typeOk && textOk);
      });
    };

    searchInput?.addEventListener('input', applyFilters);
    typeSelect?.addEventListener('change', applyFilters);
    sectionBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeSection = btn.getAttribute('data-section-filter') || '';
        sectionBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
        applyFilters();
      });
    });
  }

  // 3. ZWNJ Insert, Arabic -> Persian Normalizer & Revert Slot
  function initSlotTools() {
    document.addEventListener('click', (e) => {
      const target = e.target instanceof Element ? e.target : null;
      if (!target) return;

      const zwnjBtn = target.closest('[data-insert-zwnj]');
      if (zwnjBtn) {
        const sel = zwnjBtn.getAttribute('data-insert-zwnj');
        const el = sel ? qs(sel) : null;
        if (el && ('selectionStart' in el)) {
          const s = el.selectionStart ?? el.value.length;
          const end = el.selectionEnd ?? s;
          el.value = el.value.slice(0, s) + '\u200c' + el.value.slice(end);
          el.setSelectionRange(s + 1, s + 1);
          el.focus();
          el.dispatchEvent(new Event('input', { bubbles: true }));
        }
        return;
      }

      const normBtn = target.closest('[data-normalize-fa]');
      if (normBtn) {
        const sel = normBtn.getAttribute('data-normalize-fa');
        const el = sel ? qs(sel) : null;
        if (el) {
          const normalized = el.value
            .replace(/ي/g, 'ی')
            .replace(/ك/g, 'ک')
            .replace(/ة/g, 'ه');
          if (normalized !== el.value) {
            el.value = normalized;
            el.dispatchEvent(new Event('input', { bubbles: true }));
          }
          el.focus();
        }
        return;
      }

      const revBtn = target.closest('[data-revert-slot]');
      if (revBtn) {
        const sel = revBtn.getAttribute('data-target-input');
        const orig = revBtn.getAttribute('data-original-val') ?? '';
        const el = sel ? qs(sel) : null;
        if (el) {
          el.value = orig;
          el.dispatchEvent(new Event('input', { bubbles: true }));
          const card = el.closest('[data-slot-card]');
          card?.classList.remove('is-dirty-slot');
        }
      }
    });
  }

  // 4. Autosave + Ctrl+S + Unsaved Guard + Live Iframe Refresh
  function initContentAutosaveAndPreview() {
    const form = qs('#content-slots-form');
    const iframe = qs('#content-live-iframe');
    const reloadBtn = qs('#reload-preview-iframe');
    const frameWrap = qs('#preview-frame-wrap');

    qsa('[data-preview-viewport]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const mode = btn.getAttribute('data-preview-viewport') || 'desktop';
        qsa('[data-preview-viewport]').forEach((b) => b.classList.toggle('is-active', b === btn));
        if (frameWrap) {
          frameWrap.classList.toggle('is-mobile-viewport', mode === 'mobile');
        }
      });
    });

    const reloadIframe = () => {
      if (!iframe) return;
      const base = iframe.getAttribute('src') || '';
      if (!base) return;
      const clean = base.replace(/([?&])_r=\d+/g, '').replace(/[?&]$/, '');
      const sep = clean.includes('?') ? '&' : '?';
      iframe.src = clean + sep + '_r=' + Date.now();
    };

    reloadBtn?.addEventListener('click', reloadIframe);

    if (!form) {
      qsa('form[method="post"]').forEach((f) => {
        window.NdtInlineEngine?.attachTextSlotBridge(f);
      });
      return;
    }

    window.NdtInlineEngine?.attachTextSlotBridge(form);

    const dirtyEl = qs('[data-content-dirty]', form);
    const statusEl = qs('[data-content-autosave-status]', form);
    const url = form.getAttribute('data-autosave-url') || '';
    let dirty = false;
    let submitting = false;
    let timer = 0;

    const setDirty = (state) => {
      dirty = state;
      if (dirtyEl) {
        dirtyEl.textContent = state ? 'تغییرات ذخیره‌نشده وجود دارد (Ctrl+S)' : 'پیش‌نویس‌ها در پایگاه داده ذخیره شدند';
      }
    };

    const runAutosave = async () => {
      if (!url || submitting) return;
      const fd = new FormData(form);
      fd.set('action', 'autosave_slots');
      fd.set('ajax', '1');
      if (statusEl) statusEl.textContent = 'در حال ذخیرهٔ خودکار...';

      try {
        const res = await fetch(url, {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (data && data.ok) {
          setDirty(false);
          if (statusEl) statusEl.textContent = 'ذخیرهٔ خودکار: ' + (data.saved_at || 'انجام شد');
          reloadIframe();
        } else if (statusEl) {
          statusEl.textContent = (data && data.errors && data.errors[0]) || 'خطا در ذخیرهٔ خودکار';
        }
      } catch {
        if (statusEl) statusEl.textContent = 'عدم ارتباط با سرور';
      }
    };

    form._ndtFlush = async () => {
      window.clearTimeout(timer);
      if (!dirty || !url) return true;
      const fd = new FormData(form);
      fd.set('action', 'save_slots');
      fd.set('ajax', '1');
      if (statusEl) statusEl.textContent = 'در حال ذخیرهٔ پیش‌نویس‌ها...';
      try {
        const res = await fetch(url, {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (data && data.ok) {
          setDirty(false);
          if (statusEl) statusEl.textContent = 'ذخیرهٔ پیش‌نویس انجام شد';
          return true;
        }
        if (statusEl) {
          statusEl.textContent = (data && data.errors && data.errors[0]) || 'خطا در ذخیرهٔ پیش‌نویس';
        }
        return false;
      } catch {
        if (statusEl) statusEl.textContent = 'عدم ارتباط با سرور';
        return false;
      }
    };

    form.addEventListener('input', (e) => {
      const card = e.target instanceof Element ? e.target.closest('[data-slot-card]') : null;
      if (card) card.classList.add('is-dirty-slot');
      setDirty(true);
      window.clearTimeout(timer);
      timer = window.setTimeout(runAutosave, 2200);
    });

    form.addEventListener('submit', () => {
      submitting = true;
      window.clearTimeout(timer);
      dirty = false;
    });

    window.addEventListener('ndt:clear-dirty', () => {
      submitting = true;
      window.clearTimeout(timer);
      setDirty(false);
    });

    document.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
        e.preventDefault();
        window.clearTimeout(timer);
        const saveBtn = qs('button[type="submit"][value="save_slots"]', form) || qs('button[type="submit"]', form);
        if (form.requestSubmit) {
          if (saveBtn) form.requestSubmit(saveBtn);
          else form.requestSubmit();
        } else {
          form.submit();
        }
      }
    });

    window.addEventListener('beforeunload', (e) => {
      if (dirty && !submitting) {
        e.preventDefault();
        e.returnValue = '';
      }
    });
  }

  function initSeoFlushAndTabs() {
    const seoForm = qs('#page-seo-form');
    if (seoForm) {
      let seoDirty = false;
      let seoSubmitting = false;

      seoForm.addEventListener('input', () => {
        seoDirty = true;
      });
      seoForm.addEventListener('change', () => {
        seoDirty = true;
      });
      seoForm.addEventListener('submit', () => {
        seoSubmitting = true;
        seoDirty = false;
      });

      window.addEventListener('ndt:clear-dirty', () => {
        seoSubmitting = true;
        seoDirty = false;
      });

      seoForm._ndtFlush = async () => {
        if (!seoDirty) return true;
        const fd = new FormData(seoForm);
        fd.set('action', 'save_page_meta');
        fd.set('ajax', '1');
        try {
          const res = await fetch(seoForm.getAttribute('action') || '?p=content', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
          });
          const data = await res.json();
          if (data && data.ok) {
            seoDirty = false;
            return true;
          }
          return false;
        } catch {
          return false;
        }
      };

      window.addEventListener('beforeunload', (e) => {
        if (seoDirty && !seoSubmitting) {
          e.preventDefault();
          e.returnValue = '';
        }
      });
    }

    qsa('.tabs a.tab-btn[role="tab"]').forEach((tabLink) => {
      tabLink.addEventListener('click', async (e) => {
        const href = tabLink.getAttribute('href') || '';
        if (!href) return;
        const slotsForm = qs('#content-slots-form');
        const hasFlush =
          (slotsForm && typeof slotsForm._ndtFlush === 'function') ||
          (seoForm && typeof seoForm._ndtFlush === 'function');
        if (!hasFlush) return;
        e.preventDefault();
        if (slotsForm && typeof slotsForm._ndtFlush === 'function') {
          await slotsForm._ndtFlush();
        }
        if (seoForm && typeof seoForm._ndtFlush === 'function') {
          await seoForm._ndtFlush();
        }
        window.dispatchEvent(new CustomEvent('ndt:clear-dirty'));
        window.location.href = href;
      });
    });
  }

  // 5. SERP Live Title/Desc Preview
  function initSerpLive() {
    const titleInput = qs('#pm-title');
    const descInput = qs('#pm-desc');
    const titleOut = qs('#serp-live-title');
    const descOut = qs('#serp-live-desc');
    if (titleInput && titleOut) {
      titleInput.addEventListener('input', () => {
        titleOut.textContent = titleInput.value.trim();
      });
    }
    if (descInput && descOut) {
      descInput.addEventListener('input', () => {
        descOut.textContent = descInput.value.trim();
      });
    }
  }

  // 6. Content Media Picker with configurable prefix
  function initContentMediaPicker() {
    const dialog = qs('#media-picker-modal');
    const search = qs('#content-media-search');
    const grid = qs('#content-media-grid');
    if (!dialog || !grid) return;

    let targetId = '';
    let prefix = 'assets/projects-images/';

    document.addEventListener('click', (e) => {
      const opener = e.target instanceof Element ? e.target.closest('[data-content-media-open]') : null;
      if (!opener) return;
      targetId = opener.getAttribute('data-content-media-open') || '';
      prefix = opener.getAttribute('data-media-prefix') || 'assets/projects-images/';
      if (search) search.value = '';
      qsa('.media-pick-item', grid).forEach((el) => {
        el.hidden = false;
      });
      dialog.showModal();
    });

    qs('[data-close-content-media]', dialog)?.addEventListener('click', () => dialog.close());

    search?.addEventListener('input', () => {
      const q = search.value.trim().toLowerCase();
      qsa('.media-pick-item', grid).forEach((btn) => {
        const fn = (btn.getAttribute('data-content-pick-file') || '').toLowerCase();
        const alt = (btn.getAttribute('data-content-pick-alt') || '').toLowerCase();
        btn.hidden = !!q && !fn.includes(q) && !alt.includes(q);
      });
    });

    grid.addEventListener('click', (e) => {
      const item = e.target instanceof Element ? e.target.closest('[data-content-pick-file]') : null;
      if (!item) return;
      const fn = item.getAttribute('data-content-pick-file') || '';
      const input = targetId ? qs('#' + CSS.escape(targetId)) : null;
      if (input && fn) {
        input.value = prefix + fn;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }
      dialog.close();
    });
  }

  // 7. Layer A5: Structural Action Diff Preview & Apply Modal
  function initStructuralActions() {
    const dialog = qs('#struct-diff-modal');
    const container = qs('#struct-diff-container');
    if (!dialog || !container) return;

    const pageIn = qs('#sc-page', dialog);
    const groupIn = qs('#sc-group', dialog);
    const opIn = qs('#sc-op', dialog);
    const idxIn = qs('#sc-index', dialog);
    const priIn = qs('#sc-primary', dialog);
    const secIn = qs('#sc-secondary', dialog);

    qs('[data-close-struct-modal]', dialog)?.addEventListener('click', () => dialog.close());

    qsa('[data-struct-op]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const page = btn.getAttribute('data-struct-page') || '';
        const groupId = btn.getAttribute('data-struct-group') || '';
        const op = btn.getAttribute('data-struct-op') || '';
        const idx = btn.getAttribute('data-struct-index') || '0';
        const priSel = btn.getAttribute('data-pri-input');
        const secSel = btn.getAttribute('data-sec-input');
        const priVal = priSel ? (qs(priSel)?.value || '') : '';
        const secVal = secSel ? (qs(secSel)?.value || '') : '';
        const csrfInput = qs('#struct-confirm-form input[name="_csrf"]');
        const postUrl = qs('#struct-confirm-form')?.getAttribute('action') || '?p=content';

        const fd = new FormData();
        fd.set('_csrf', csrfInput?.value || '');
        fd.set('action', 'structural_action');
        fd.set('ajax', '1');
        fd.set('page', page);
        fd.set('group_id', groupId);
        fd.set('op', op);
        fd.set('index', idx);
        fd.set('primary_text', priVal);
        fd.set('secondary_text', secVal);

        btn.disabled = true;
        try {
          const res = await fetch(postUrl, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
          });
          const data = await res.json();
          if (!data || !data.ok) {
            container.textContent = (data && data.error) || 'خطا در محاسبهٔ تفاوت.';
          } else {
            container.replaceChildren();
            const lines = Array.isArray(data.diff) ? data.diff : [];
            if (!lines.length) {
              const empty = document.createElement('div');
              empty.className = 'search-empty-msg';
              empty.textContent = 'تفاوتی برای نمایش وجود ندارد.';
              container.appendChild(empty);
            } else {
              lines.forEach((dl) => {
                const row = document.createElement('div');
                row.className = 'diff-line diff-line--' + (dl.type || 'ctx');

                const lnOld = document.createElement('span');
                lnOld.className = 'diff-ln';
                lnOld.textContent = dl.old !== null && dl.old !== undefined ? String(dl.old) : '';

                const lnNew = document.createElement('span');
                lnNew.className = 'diff-ln';
                lnNew.textContent = dl.new !== null && dl.new !== undefined ? String(dl.new) : '';

                const sign = document.createElement('span');
                sign.textContent = dl.type === 'add' ? '+' : dl.type === 'del' ? '-' : ' ';

                const txt = document.createElement('span');
                txt.textContent = dl.text || '';

                row.append(lnOld, lnNew, sign, txt);
                container.appendChild(row);
              });
            }
            if (pageIn) pageIn.value = page;
            if (groupIn) groupIn.value = groupId;
            if (opIn) opIn.value = op;
            if (idxIn) idxIn.value = idx;
            if (priIn) priIn.value = priVal;
            if (secIn) secIn.value = secVal;
            dialog.showModal();
          }
        } catch {
          container.textContent = 'خطا در برقراری ارتباط با سرور.';
          dialog.showModal();
        } finally {
          btn.disabled = false;
        }
      });
    });
  }

  // 8. Global Nav Repeatable Rows (views/global.php)
  function initGlobalNavRows() {
    document.addEventListener('click', (e) => {
      const target = e.target instanceof Element ? e.target : null;
      if (!target) return;

      const addBtn = target.closest('[data-add-nav-row]');
      if (addBtn) {
        const lang = addBtn.getAttribute('data-add-nav-row') || 'fa';
        const list = qs('[data-global-nav-list="' + lang + '"]');
        if (!list) return;
        const nextIdx = qsa('[data-nav-row]', list).length;
        const row = document.createElement('div');
        row.className = 'repeatable-row repeatable-row--3';
        row.setAttribute('data-nav-row', '');

        const inId = document.createElement('input');
        inId.className = 'input mono';
        inId.type = 'text';
        inId.dir = 'ltr';
        inId.name = 'items[' + nextIdx + '][id]';
        inId.placeholder = 'شناسه';

        const inTitle = document.createElement('input');
        inTitle.className = 'input';
        inTitle.type = 'text';
        inTitle.dir = lang === 'en' ? 'ltr' : 'rtl';
        inTitle.name = 'items[' + nextIdx + '][title]';
        inTitle.placeholder = 'عنوان منو';

        const inHref = document.createElement('input');
        inHref.className = 'input mono';
        inHref.type = 'text';
        inHref.dir = 'ltr';
        inHref.name = 'items[' + nextIdx + '][href]';
        inHref.placeholder = 'مسیر (href)';

        const act = document.createElement('div');
        act.className = 'row-actions';
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'btn btn--sm btn--danger';
        del.setAttribute('data-remove-nav-row', '');
        del.textContent = 'حذف';
        act.appendChild(del);

        row.append(inId, inTitle, inHref, act);
        list.appendChild(row);
        inTitle.focus();
        return;
      }

      const remBtn = target.closest('[data-remove-nav-row]');
      if (remBtn) {
        const row = remBtn.closest('[data-nav-row]');
        const list = row?.parentElement;
        if (row && list && qsa('[data-nav-row]', list).length > 1) {
          row.remove();
        }
      }
    });
  }

  initSlotFilters();
  initSlotTools();
  initContentAutosaveAndPreview();
  initSeoFlushAndTabs();
  initSerpLive();
  initContentMediaPicker();
  initStructuralActions();
  initGlobalNavRows();
})();
