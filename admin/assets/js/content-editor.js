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

    const dirtyEl = qs('[data-content-dirty]');
    const statusEl = qs('[data-content-autosave-status]');
    const url = form.getAttribute('data-autosave-url') || '';
    let dirty = false;
    let submitting = false;
    let timer = 0;

    const setDirty = (state) => {
      dirty = state;
      if (dirtyEl) {
        dirtyEl.textContent = state ? 'در انتظار ذخیره...' : 'تغییرات ذخیره شد';
        dirtyEl.classList.toggle('badge--warn', state);
        dirtyEl.classList.toggle('badge--ok', !state);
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
      const targetEl = e.target instanceof Element ? e.target : null;
      const card = targetEl ? targetEl.closest('[data-slot-card]') : null;
      if (card) card.classList.add('is-dirty-slot');
      if (targetEl && targetEl.hasAttribute('data-slot-input') && iframe?.contentDocument) {
        const sid = targetEl.getAttribute('data-slot-input') || '';
        const origVal = targetEl.getAttribute('data-orig-val') ?? '';
        const attrName = targetEl.getAttribute('data-slot-attr') || '';
        const val = 'value' in targetEl ? String(targetEl.value) : '';
        const doc = iframe.contentDocument;

        if (!attrName) {
          doc.querySelectorAll('ndt-slot').forEach((node) => {
            if (node.getAttribute('data-ndt-slot') === sid && node.textContent !== val) {
              node.textContent = val;
              node.setAttribute('data-ndt-edited', val !== origVal ? '1' : '0');
            }
          });
        } else {
          const safeAttr = attrName.replace(/[^a-z0-9_-]/gi, '-').toLowerCase();
          doc.querySelectorAll('[data-ndt-attr-' + safeAttr + ']').forEach((node) => {
            if (node.getAttribute('data-ndt-attr-' + safeAttr) !== sid) return;
            if (attrName === 'src' || attrName === 'href' || attrName === 'alt' || attrName === 'placeholder' || attrName === 'title' || attrName === 'aria-label') {
              node.setAttribute(attrName, val);
              if (attrName === 'placeholder' && 'placeholder' in node) {
                node.placeholder = val;
              }
            }
            node.setAttribute('data-ndt-attr-edited', val !== origVal ? '1' : '0');
          });
        }
      }
      setDirty(true);
      window.clearTimeout(timer);
      timer = window.setTimeout(runAutosave, 1800);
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
      seoForm.addEventListener('submit', async (e) => {
        const modal = seoForm.closest('#page-seo-modal');
        if (modal instanceof HTMLDialogElement) {
          e.preventDefault();
          const btn = qs('#save-page-seo-modal-btn', seoForm);
          const origTxt = btn ? btn.textContent : '';
          if (btn) {
            btn.disabled = true;
            btn.textContent = 'در حال ذخیره...';
          }
          try {
            const fd = new FormData(seoForm);
            fd.set('action', 'save_page_meta');
            fd.set('ajax', '1');
            const res = await fetch(seoForm.getAttribute('action') || '?p=content', {
              method: 'POST',
              body: fd,
              credentials: 'same-origin',
            });
            const data = await res.json();
            if (data && data.ok) {
              seoDirty = false;
              const statusEl = qs('[data-content-autosave-status]');
              if (statusEl) statusEl.textContent = 'تنظیمات سئو ذخیره شد';
              modal.close();
            }
          } catch {
            // Keep modal open on error
          } finally {
            if (btn) {
              btn.disabled = false;
              btn.textContent = origTxt || 'ذخیرهٔ تنظیمات سئو';
            }
          }
          return;
        }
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

  // 9. Visual Click-to-Edit Iframe Overlay, SEO Modal & List Fallback Toggle
  function initVisualSlotEditor() {
    const iframe = qs('#content-live-iframe');
    const visualStage = qs('#ndt-visual-stage');
    const listWrap = qs('#content-list-fallback');
    const toggleListBtn = qs('#toggle-slot-list-btn');
    const form = qs('#content-slots-form');
    const mediaModal = qs('#media-picker-modal');

    const seoModal = qs('#page-seo-modal');
    const openSeoBtn = qs('#open-page-seo-btn');
    if (seoModal && openSeoBtn) {
      openSeoBtn.addEventListener('click', () => seoModal.showModal());
      qs('[data-close-page-seo]', seoModal)?.addEventListener('click', () => seoModal.close());
    }

    if (toggleListBtn && visualStage && listWrap) {
      toggleListBtn.addEventListener('click', () => {
        const showingList = !listWrap.hidden;
        listWrap.hidden = showingList;
        visualStage.hidden = !showingList;
        toggleListBtn.setAttribute('aria-pressed', showingList ? 'false' : 'true');
        toggleListBtn.classList.toggle('is-active', !showingList);
        toggleListBtn.textContent = showingList ? 'فهرست متون' : 'بازگشت به صفحهٔ زنده';
        if (!showingList) closePopover();
      });
    }

    const popover = qs('#visual-slot-popover');
    if (!iframe || !popover || !form) return;

    const vspKind = qs('#vsp-kind', popover);
    const vspLabel = qs('#vsp-label', popover);
    const vspCloseBtn = qs('#vsp-close-btn', popover);
    const vspEditBox = qs('#vsp-edit-box', popover);
    const vspTextGroup = qs('#vsp-text-group', popover);
    const vspTextLabel = qs('#vsp-text-label', popover);
    const vspInput = qs('#vsp-input', popover);
    const vspTextarea = qs('#vsp-textarea', popover);
    const vspEmNote = qs('#vsp-em-note', popover);
    const vspFaTools = qs('#vsp-fa-tools', popover);
    const vspZwnjBtn = qs('#vsp-zwnj-btn', popover);
    const vspNormBtn = qs('#vsp-norm-btn', popover);
    const vspHrefGroup = qs('#vsp-href-group', popover);
    const vspHrefPresets = qs('#vsp-href-presets', popover);
    const vspHrefInput = qs('#vsp-href-input', popover);
    const vspImageGroup = qs('#vsp-image-group', popover);
    const vspImgThumb = qs('#vsp-img-thumb', popover);
    const vspImgSrc = qs('#vsp-img-src', popover);
    const vspImgAltWrap = qs('#vsp-img-alt-wrap', popover);
    const vspImgAlt = qs('#vsp-img-alt', popover);
    const vspStructHint = qs('#vsp-struct-hint', popover);
    const vspStructTitle = qs('#vsp-struct-title', popover);
    const vspRevertBtn = qs('#vsp-revert-btn', popover);
    const vspDoneBtn = qs('#vsp-done-btn', popover);
    const vspLockedBox = qs('#vsp-locked-box', popover);
    const vspLockedReason = qs('#vsp-locked-reason', popover);
    const vspOwnerLink = qs('#vsp-owner-link', popover);

    const slotInputs = new Map();
    qsa('[data-slot-input]', form).forEach((el) => {
      const sid = el.getAttribute('data-slot-input') || '';
      if (sid) slotInputs.set(sid, el);
    });

    const TAG_KIND_LABELS = {
      h1: 'تیتر اصلی صفحه (H1)',
      h2: 'تیتر بخش (H2)',
      h3: 'زیرتیتر (H3)',
      h4: 'تیتر H4',
      h5: 'تیتر H5',
      h6: 'تیتر H6',
      p: 'متن پاراگراف',
      em: 'متن رنگی (سبز تأکیدی)',
      strong: 'متن برجسته (Strong)',
      span: 'برچسب / نشانگر',
      a: 'متن لینک',
      button: 'متن دکمه',
      summary: 'عنوان آکاردئون / پرسش',
      div: 'متن توضیحات / پاسخ',
      li: 'آیتم فهرست',
      dt: 'عنوان شاخص',
      dd: 'مقدار شاخص',
      label: 'برچسب فیلد',
    };

    let state = {
      anchorEl: null,
      textEl: null,
      textFormInput: null,
      textCtrl: null,
      linkEl: null,
      hrefFormInput: null,
      imgEl: null,
      srcFormInput: null,
      altFormInput: null,
      fieldEl: null,
      placeholderFormInput: null,
    };

    function clearActiveHighlight() {
      if (state.textEl) state.textEl.removeAttribute('data-ndt-active');
      if (state.linkEl) state.linkEl.removeAttribute('data-ndt-active');
      if (state.imgEl) state.imgEl.removeAttribute('data-ndt-active');
      if (state.fieldEl) state.fieldEl.removeAttribute('data-ndt-active');
    }

    function closePopover() {
      clearActiveHighlight();
      state = {
        anchorEl: null,
        textEl: null,
        textFormInput: null,
        textCtrl: null,
        linkEl: null,
        hrefFormInput: null,
        imgEl: null,
        srcFormInput: null,
        altFormInput: null,
        fieldEl: null,
        placeholderFormInput: null,
      };
      popover.hidden = true;
    }

    function positionPopover(targetEl) {
      if (!targetEl || popover.hidden) return;
      const ir = iframe.getBoundingClientRect();
      let er;
      try {
        er = targetEl.getBoundingClientRect();
      } catch {
        return;
      }
      if (er.bottom < 0 || er.top > ir.height) {
        popover.style.top = '72px';
        popover.style.left = Math.max(12, Math.round(ir.left + ir.width / 2 - 200)) + 'px';
        return;
      }

      const popW = Math.min(420, window.innerWidth - 24);
      const popH = Math.min(popover.offsetHeight || 260, window.innerHeight - 84);
      let top = ir.top + er.bottom + 10;
      if (top + popH > window.innerHeight - 12) {
        const aboveTop = ir.top + er.top - popH - 10;
        top = aboveTop >= 62 ? aboveTop : Math.max(62, window.innerHeight - popH - 12);
      }
      let left = ir.left + er.left;
      if (left + popW > window.innerWidth - 12) {
        left = window.innerWidth - popW - 12;
      }
      if (left < 12) left = 12;

      popover.style.top = Math.round(top) + 'px';
      popover.style.left = Math.round(left) + 'px';
    }

    function updateRevertVisibility() {
      if (!vspRevertBtn) return;
      const checks = [
        [state.textFormInput, state.textCtrl?.value],
        [state.hrefFormInput, vspHrefInput?.value],
        [state.srcFormInput, vspImgSrc?.value],
        [state.altFormInput, vspImgAlt?.value],
        [state.placeholderFormInput, state.textCtrl?.value],
      ];
      let hasDiff = false;
      for (const [fInput, curVal] of checks) {
        if (!fInput) continue;
        const orig = fInput.getAttribute('data-orig-val') ?? '';
        if (String(curVal ?? '') !== orig) {
          hasDiff = true;
          break;
        }
      }
      vspRevertBtn.hidden = !hasDiff;
    }

    function pushInputSync(formInput, newVal) {
      if (!formInput) return;
      if (formInput.value !== newVal) {
        formInput.value = newVal;
        formInput.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }

    function resolvePreviewImgUrl(srcVal) {
      const clean = String(srcVal || '').trim();
      if (!clean) return '';
      if (/^(https?:)?\/\//i.test(clean) || clean.startsWith('data:') || clean.startsWith('/')) {
        return clean;
      }
      if (clean.startsWith('../')) {
        return '/' + clean.replace(/^(\.\.\/)+/, '');
      }
      return '/' + clean.replace(/^\.\//, '');
    }

    function updateHrefPresetSelect(hrefVal) {
      if (!vspHrefPresets) return;
      const match = Array.from(vspHrefPresets.options).find((o) => o.value === hrefVal);
      if (match) {
        vspHrefPresets.value = hrefVal;
      } else if (hrefVal) {
        vspHrefPresets.value = '__custom__';
      } else {
        vspHrefPresets.value = '';
      }
    }

    function setupRepeatableHint(anchorEl) {
      if (!vspStructHint || !vspStructTitle) return;
      const groupEl = anchorEl?.closest('[data-ndt-struct-group]');
      if (groupEl) {
        const title = groupEl.getAttribute('data-ndt-struct-title') || 'فهرست تکراری';
        vspStructTitle.textContent = 'بخشی از «' + title + '»';
        vspStructHint.hidden = false;
      } else {
        vspStructHint.hidden = true;
      }
    }

    function openInteractivePopover(opts) {
      clearActiveHighlight();

      const { slotEl, linkEl, imgEl, fieldEl } = opts;
      const anchorEl = imgEl || slotEl || linkEl || fieldEl;
      if (!anchorEl) return;

      const parentDet = anchorEl.closest('details');
      if (parentDet) parentDet.open = true;

      state = {
        anchorEl,
        textEl: slotEl || null,
        textFormInput: null,
        textCtrl: null,
        linkEl: linkEl || null,
        hrefFormInput: null,
        imgEl: imgEl || null,
        srcFormInput: null,
        altFormInput: null,
        fieldEl: fieldEl || null,
        placeholderFormInput: null,
      };

      if (vspLockedBox) vspLockedBox.hidden = true;
      if (vspEditBox) vspEditBox.hidden = false;
      if (vspTextGroup) vspTextGroup.hidden = true;
      if (vspHrefGroup) vspHrefGroup.hidden = true;
      if (vspImageGroup) vspImageGroup.hidden = true;
      if (vspEmNote) vspEmNote.hidden = true;

      let kindText = 'ویرایشگر صفحه';
      let titleText = 'ویرایش المان';
      let focusCtrl = null;

      // 1. Body text slot (<ndt-slot>) or Input/Textarea placeholder
      if (slotEl) {
        slotEl.setAttribute('data-ndt-active', '1');
        const sid = slotEl.getAttribute('data-ndt-slot') || '';
        const tag = (slotEl.getAttribute('data-ndt-tag') || '').toLowerCase();
        const dir = slotEl.getAttribute('data-ndt-dir') || 'rtl';
        const lang = slotEl.getAttribute('data-ndt-lang') || 'fa';
        const formIn = slotInputs.get(sid) || null;
        const curVal = formIn ? formIn.value : (slotEl.textContent || '');

        state.textFormInput = formIn;
        kindText = TAG_KIND_LABELS[tag] || 'ویرایش متن';
        titleText = slotEl.getAttribute('data-ndt-label') || kindText;

        if (vspTextGroup) vspTextGroup.hidden = false;
        if (vspTextLabel) vspTextLabel.textContent = linkEl ? 'متن لینک' : 'متن نمایش‌داده‌شده';
        if (vspEmNote) vspEmNote.hidden = tag !== 'em';

        const isLong = curVal.length > 75 || curVal.includes('\n') || (formIn && formIn.tagName === 'TEXTAREA');
        if (vspInput && vspTextarea) {
          vspInput.hidden = isLong;
          vspTextarea.hidden = !isLong;
          state.textCtrl = isLong ? vspTextarea : vspInput;
          state.textCtrl.dir = dir;
          state.textCtrl.value = curVal;
          focusCtrl = state.textCtrl;
        }
        if (vspFaTools) vspFaTools.hidden = lang !== 'fa';
      } else if (fieldEl) {
        fieldEl.setAttribute('data-ndt-active', '1');
        const phSid = fieldEl.getAttribute('data-ndt-attr-placeholder') || '';
        const phInput = slotInputs.get(phSid) || null;
        const curPh = phInput ? phInput.value : (fieldEl.getAttribute('placeholder') || '');
        const dir = phInput?.getAttribute('data-slot-dir') || 'rtl';
        const lang = phInput?.getAttribute('data-slot-lang') || 'fa';

        state.placeholderFormInput = phInput;
        kindText = 'متن راهنمای فیلد (Placeholder)';
        titleText = phInput?.getAttribute('data-slot-label') || 'ویرایش راهنمای فیلد';

        if (vspTextGroup) vspTextGroup.hidden = false;
        if (vspTextLabel) vspTextLabel.textContent = 'متن راهنما داخل فیلد';
        if (vspInput && vspTextarea) {
          vspInput.hidden = false;
          vspTextarea.hidden = true;
          state.textCtrl = vspInput;
          vspInput.dir = dir;
          vspInput.value = curPh;
          focusCtrl = vspInput;
        }
        if (vspFaTools) vspFaTools.hidden = lang !== 'fa';
      }

      // 2. Link destination (a[data-ndt-attr-href])
      if (linkEl) {
        linkEl.setAttribute('data-ndt-active', '1');
        const hrefSid = linkEl.getAttribute('data-ndt-attr-href') || '';
        const hrefIn = slotInputs.get(hrefSid) || null;
        const curHref = hrefIn ? hrefIn.value : (linkEl.getAttribute('href') || '');

        state.hrefFormInput = hrefIn;
        if (vspHrefGroup) vspHrefGroup.hidden = false;
        if (vspHrefInput) {
          vspHrefInput.value = curHref;
          updateHrefPresetSelect(curHref);
          if (!focusCtrl) focusCtrl = vspHrefInput;
        }
        kindText = slotEl ? 'لینک و نشانی (Text + Link)' : 'نشانی لینک (href)';
        if (!slotEl) {
          titleText = hrefIn?.getAttribute('data-slot-label') || 'ویرایش مقصد لینک';
        }
      }

      // 3. Image (img[data-ndt-attr-src] / img[data-ndt-attr-alt])
      if (imgEl) {
        imgEl.setAttribute('data-ndt-active', '1');
        const srcSid = imgEl.getAttribute('data-ndt-attr-src') || '';
        const altSid = imgEl.getAttribute('data-ndt-attr-alt') || '';
        const srcIn = srcSid ? (slotInputs.get(srcSid) || null) : null;
        const altIn = altSid ? (slotInputs.get(altSid) || null) : null;
        const curSrc = srcIn ? srcIn.value : (imgEl.getAttribute('src') || '');
        const curAlt = altIn ? altIn.value : (imgEl.getAttribute('alt') || '');

        state.srcFormInput = srcIn;
        state.altFormInput = altIn;
        kindText = 'تصویر صفحه';
        titleText = curAlt || 'ویرایش تصویر و متن جایگزین';

        if (vspImageGroup) vspImageGroup.hidden = false;
        if (vspImgSrc) {
          vspImgSrc.value = curSrc;
          if (!focusCtrl) focusCtrl = vspImgSrc;
        }
        if (vspImgThumb) {
          const prevUrl = resolvePreviewImgUrl(curSrc);
          if (prevUrl) {
            vspImgThumb.src = prevUrl;
            vspImgThumb.hidden = false;
          } else {
            vspImgThumb.hidden = true;
          }
        }
        if (vspImgAltWrap && vspImgAlt) {
          vspImgAltWrap.hidden = !altIn;
          vspImgAlt.value = curAlt;
        }
      }

      if (vspKind) vspKind.textContent = kindText;
      if (vspLabel) vspLabel.textContent = titleText;
      setupRepeatableHint(anchorEl);
      updateRevertVisibility();

      popover.hidden = false;
      positionPopover(anchorEl);

      if (focusCtrl && typeof focusCtrl.focus === 'function') {
        focusCtrl.focus();
        if (focusCtrl instanceof HTMLInputElement || focusCtrl instanceof HTMLTextAreaElement) {
          const len = focusCtrl.value.length;
          try {
            focusCtrl.setSelectionRange(len, len);
          } catch {
            // ignore for non-selectable types
          }
        }
      }
    }

    function openLockedPopover(targetEl, reason, route) {
      clearActiveHighlight();
      state.anchorEl = targetEl;

      if (vspKind) vspKind.textContent = 'بخش اشتراکی / خودکار';
      if (vspLabel) vspLabel.textContent = 'مدیریت از بخش اختصاصی';
      if (vspEditBox) vspEditBox.hidden = true;
      if (vspLockedBox) vspLockedBox.hidden = false;
      if (vspLockedReason) {
        vspLockedReason.textContent = reason || 'این بخش به‌صورت خودکار یا از ماژول اختصاصی مدیریت می‌شود.';
      }
      if (vspOwnerLink) {
        const safeRoute = ['products', 'articles', 'global', 'publish'].includes(route) ? route : 'products';
        const routeName = {
          products: 'بخش محصولات ↗',
          articles: 'بخش مقالات ↗',
          global: 'بخش تماس و منو ↗',
          publish: 'بخش انتشار سایت ↗',
        }[safeRoute] || 'باز کردن بخش مربوطه ↗';
        vspOwnerLink.href = '?p=' + encodeURIComponent(safeRoute);
        vspOwnerLink.textContent = routeName;
      }

      popover.hidden = false;
      positionPopover(targetEl);
    }

    function handleTextInputChange(newVal) {
      if (state.textEl) {
        if (state.textEl.textContent !== newVal) {
          state.textEl.textContent = newVal;
        }
        if (state.textFormInput) {
          const origVal = state.textFormInput.getAttribute('data-orig-val') ?? '';
          state.textEl.setAttribute('data-ndt-edited', newVal !== origVal ? '1' : '0');
          pushInputSync(state.textFormInput, newVal);
        }
      } else if (state.fieldEl) {
        state.fieldEl.setAttribute('placeholder', newVal);
        if ('placeholder' in state.fieldEl) state.fieldEl.placeholder = newVal;
        if (state.placeholderFormInput) {
          const origPh = state.placeholderFormInput.getAttribute('data-orig-val') ?? '';
          state.fieldEl.setAttribute('data-ndt-attr-edited', newVal !== origPh ? '1' : '0');
          pushInputSync(state.placeholderFormInput, newVal);
        }
      }
      updateRevertVisibility();
      if (state.anchorEl) positionPopover(state.anchorEl);
    }

    function handleHrefInputChange(newHref) {
      if (!state.linkEl) return;
      state.linkEl.setAttribute('href', newHref);
      if (state.hrefFormInput) {
        const origHref = state.hrefFormInput.getAttribute('data-orig-val') ?? '';
        state.linkEl.setAttribute('data-ndt-attr-edited', newHref !== origHref ? '1' : '0');
        pushInputSync(state.hrefFormInput, newHref);
      }
      updateHrefPresetSelect(newHref);
      updateRevertVisibility();
    }

    function handleImageSrcChange(newSrc) {
      if (!state.imgEl) return;
      state.imgEl.setAttribute('src', newSrc);
      if (vspImgThumb) {
        const prevUrl = resolvePreviewImgUrl(newSrc);
        if (prevUrl) {
          vspImgThumb.src = prevUrl;
          vspImgThumb.hidden = false;
        } else {
          vspImgThumb.hidden = true;
        }
      }
      if (state.srcFormInput) {
        const origSrc = state.srcFormInput.getAttribute('data-orig-val') ?? '';
        state.imgEl.setAttribute('data-ndt-attr-edited', newSrc !== origSrc ? '1' : '0');
        pushInputSync(state.srcFormInput, newSrc);
      }
      updateRevertVisibility();
    }

    function handleImageAltChange(newAlt) {
      if (!state.imgEl) return;
      state.imgEl.setAttribute('alt', newAlt);
      if (state.altFormInput) {
        pushInputSync(state.altFormInput, newAlt);
      }
      updateRevertVisibility();
    }

    [vspInput, vspTextarea].forEach((ctrl) => {
      if (!ctrl) return;
      ctrl.addEventListener('input', () => handleTextInputChange(ctrl.value));
      ctrl.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          e.preventDefault();
          closePopover();
        } else if (e.key === 'Enter' && (ctrl === vspInput || e.ctrlKey || e.metaKey)) {
          e.preventDefault();
          closePopover();
        }
      });
    });

    vspHrefPresets?.addEventListener('change', () => {
      const val = vspHrefPresets.value;
      if (!val || val === '__custom__') {
        vspHrefInput?.focus();
        return;
      }
      if (vspHrefInput) {
        vspHrefInput.value = val;
        handleHrefInputChange(val);
      }
    });

    vspHrefInput?.addEventListener('input', () => handleHrefInputChange(vspHrefInput.value));
    vspHrefInput?.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        closePopover();
      } else if (e.key === 'Enter') {
        e.preventDefault();
        closePopover();
      }
    });

    vspImgSrc?.addEventListener('input', () => handleImageSrcChange(vspImgSrc.value));
    vspImgAlt?.addEventListener('input', () => handleImageAltChange(vspImgAlt.value));

    vspZwnjBtn?.addEventListener('click', () => {
      if (!state.textCtrl || !('selectionStart' in state.textCtrl)) return;
      const s = state.textCtrl.selectionStart ?? state.textCtrl.value.length;
      const end = state.textCtrl.selectionEnd ?? s;
      state.textCtrl.value = state.textCtrl.value.slice(0, s) + '\u200c' + state.textCtrl.value.slice(end);
      state.textCtrl.setSelectionRange(s + 1, s + 1);
      state.textCtrl.focus();
      handleTextInputChange(state.textCtrl.value);
    });

    vspNormBtn?.addEventListener('click', () => {
      if (!state.textCtrl) return;
      const normalized = state.textCtrl.value
        .replace(/ي/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/ة/g, 'ه');
      if (normalized !== state.textCtrl.value) {
        state.textCtrl.value = normalized;
        handleTextInputChange(normalized);
      }
      state.textCtrl.focus();
    });

    vspRevertBtn?.addEventListener('click', () => {
      if (state.textFormInput && state.textCtrl) {
        const orig = state.textFormInput.getAttribute('data-orig-val') ?? '';
        state.textCtrl.value = orig;
        handleTextInputChange(orig);
      }
      if (state.placeholderFormInput && state.textCtrl) {
        const orig = state.placeholderFormInput.getAttribute('data-orig-val') ?? '';
        state.textCtrl.value = orig;
        handleTextInputChange(orig);
      }
      if (state.hrefFormInput && vspHrefInput) {
        const orig = state.hrefFormInput.getAttribute('data-orig-val') ?? '';
        vspHrefInput.value = orig;
        handleHrefInputChange(orig);
      }
      if (state.srcFormInput && vspImgSrc) {
        const orig = state.srcFormInput.getAttribute('data-orig-val') ?? '';
        vspImgSrc.value = orig;
        handleImageSrcChange(orig);
      }
      if (state.altFormInput && vspImgAlt) {
        const orig = state.altFormInput.getAttribute('data-orig-val') ?? '';
        vspImgAlt.value = orig;
        handleImageAltChange(orig);
      }
      updateRevertVisibility();
    });

    vspCloseBtn?.addEventListener('click', closePopover);
    vspDoneBtn?.addEventListener('click', closePopover);

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !popover.hidden && !(mediaModal && mediaModal.open)) {
        closePopover();
      }
    });

    document.addEventListener('mousedown', (e) => {
      if (popover.hidden) return;
      const t = e.target instanceof Node ? e.target : null;
      if (mediaModal && (mediaModal.open || (t && mediaModal.contains(t)))) return;
      if (t && !popover.contains(t) && t !== iframe) {
        closePopover();
      }
    });

    window.addEventListener('resize', () => {
      if (state.anchorEl && !popover.hidden) positionPopover(state.anchorEl);
    });

    function handleIframeTarget(t) {
      if (!t || typeof t.closest !== 'function') return;

      // 1. Shared Chrome regions (Header, Footer, Door Menu, Mobile Dock)
      const chromeEl = t.closest('.site-header, .site-footer, #door-menu, .door-menu, .mobile-dock, [data-door-menu]');
      if (chromeEl) {
        openLockedPopover(
          chromeEl,
          'منو، لوگو، اطلاعات تماس، هدر و فوتر در کل سایت مشترک هستند و از بخش «تماس و منو» ویرایش می‌شوند.',
          'global'
        );
        return;
      }

      // 2. Module-locked regions (Products, Articles, Auto Filters)
      const lockedEl = t.closest('ndt-locked, [data-ndt-locked]');
      if (lockedEl) {
        openLockedPopover(
          lockedEl,
          lockedEl.getAttribute('data-ndt-reason') || '',
          lockedEl.getAttribute('data-ndt-route') || 'products'
        );
        return;
      }

      // 3. Editable image
      const imgEl = t.closest('img[data-ndt-attr-src], img[data-ndt-attr-alt]');
      const linkEl = t.closest('a[data-ndt-attr-href]');
      if (imgEl) {
        openInteractivePopover({ imgEl, linkEl });
        return;
      }

      // 4. Editable text slot (or button/summary/link wrapper containing a single slot)
      let slotEl = t.closest('ndt-slot');
      if (!slotEl && linkEl) {
        slotEl = linkEl.querySelector('ndt-slot');
      }
      if (!slotEl) {
        const wrapBtn = t.closest('button, summary');
        if (wrapBtn) {
          const innerLocked = wrapBtn.querySelector('ndt-locked, [data-ndt-locked]');
          if (innerLocked) {
            openLockedPopover(
              innerLocked,
              innerLocked.getAttribute('data-ndt-reason') || '',
              innerLocked.getAttribute('data-ndt-route') || 'products'
            );
            return;
          }
          slotEl = wrapBtn.querySelector('ndt-slot');
        }
      }

      if (slotEl || linkEl) {
        openInteractivePopover({ slotEl, linkEl });
        return;
      }

      // 5. Editable input / textarea placeholder
      const fieldEl = t.closest('input[data-ndt-attr-placeholder], textarea[data-ndt-attr-placeholder]');
      if (fieldEl) {
        openInteractivePopover({ fieldEl });
        return;
      }

      // 6. Locked card edge fallback
      const cardWrap = t.closest('a, .product-card, .article-card, .svc-item');
      const nestedLock = cardWrap?.querySelector('ndt-locked, [data-ndt-locked]');
      if (nestedLock) {
        openLockedPopover(
          nestedLock,
          nestedLock.getAttribute('data-ndt-reason') || '',
          nestedLock.getAttribute('data-ndt-route') || 'products'
        );
        return;
      }

      if (!popover.hidden) closePopover();
    }

    function bindIframeFallback() {
      let doc;
      let win;
      try {
        doc = iframe.contentDocument;
        win = iframe.contentWindow;
      } catch {
        return;
      }
      if (!doc || !win || !doc.body) return;
      const href = String(win.location?.href || '');
      if (!href || href === 'about:blank') return;

      if (win.__ndtPendingTarget) {
        const pending = win.__ndtPendingTarget;
        win.__ndtPendingTarget = null;
        handleIframeTarget(pending);
      }

      if (win.__ndtVisualBridgeActive || doc.documentElement.dataset.ndtVisualBound === '1') {
        return;
      }
      doc.documentElement.dataset.ndtVisualBound = '1';

      doc.addEventListener('submit', (e) => e.preventDefault(), true);
      doc.addEventListener(
        'click',
        (e) => {
          const t = e.target instanceof win.Element
            ? e.target
            : (e.target instanceof Element ? e.target : null);
          if (!t) return;
          if (t.closest('a, area, ndt-slot, ndt-locked, [data-ndt-locked], img[data-ndt-attr-src], [data-ndt-attr-placeholder], .site-header, .site-footer, #door-menu, .mobile-dock')) {
            e.preventDefault();
            e.stopPropagation();
          }
          handleIframeTarget(t);
        },
        true
      );
      win.addEventListener(
        'scroll',
        () => {
          if (state.anchorEl && !popover.hidden) positionPopover(state.anchorEl);
        },
        { passive: true }
      );
    }

    window.addEventListener('ndt:iframe-click', (e) => {
      const target = e.detail && e.detail.target ? e.detail.target : null;
      if (iframe.contentWindow) iframe.contentWindow.__ndtPendingTarget = null;
      if (target) handleIframeTarget(target);
    });

    window.addEventListener('ndt:iframe-scroll', () => {
      if (state.anchorEl && !popover.hidden) {
        positionPopover(state.anchorEl);
      }
    });

    window.addEventListener('ndt:iframe-ready', bindIframeFallback);
    iframe.addEventListener('load', bindIframeFallback);
    bindIframeFallback();
  }

  initSlotFilters();
  initSlotTools();
  initContentAutosaveAndPreview();
  initSeoFlushAndTabs();
  initSerpLive();
  initContentMediaPicker();
  initStructuralActions();
  initGlobalNavRows();
  initVisualSlotEditor();
})();
