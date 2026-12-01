(function () {
  'use strict';

  const E = window.NdtInlineEngine;
  const form = document.querySelector('#product-canvas-form');
  if (!E || !form) return;

  const qs = (sel, root = document) => root.querySelector(sel);
  const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const pid = Number(form.getAttribute('data-product-id') || '0');
  const isNew = form.getAttribute('data-is-new') === '1';
  const has3d = form.getAttribute('data-has-3d') === '1';
  const slugLocked = form.getAttribute('data-slug-locked') === '1';
  const autosaveUrl = form.getAttribute('data-autosave-url') || '';
  const slugSuggestUrl = form.getAttribute('data-slug-suggest-url') || '';
  const uploadUrl = form.getAttribute('data-upload-url') || '';
  const csrfToken = form.getAttribute('data-csrf') || '';

  const versionIn = qs('#product-version-input', form);
  const titleIn = qs('#p-title-fa', form);
  const breadcrumbTitle = qs('#canvas-breadcrumb-title', form);
  const leadIn = qs('#p-lead-fa', form);
  const slugIn = qs('#p-slug', form);
  const variantSelect = qs('#p-layout-variant', form);
  const variantPills = qsa('[data-pick-variant]', form);

  const coverImgIn = qs('#p-cover-image', form);
  const coverAltIn = qs('#p-cover-alt', form);
  const thumb3d = qs('#canvas-3d-cover-thumb', form);
  const activeGalleryImg = qs('#canvas-gallery-active-img', form);
  const emptyGalleryBox = qs('#canvas-gallery-empty', form);

  const cardCustomChk = qs('#p-card-summary-custom', form);
  const customSummariesBox = qs('#p-custom-summaries-box', form);
  const homeSumIn = qs('#p-home-sum', form);
  const catUseIn = qs('#p-cat-use', form);
  const jsSumIn = qs('#p-js-sum', form);

  const seoTitleIn = qs('#p-seo-title', form);
  const seoDescIn = qs('#p-seo-desc', form);
  const ogImgIn = qs('#p-og-img', form);
  const ogAltIn = qs('#p-og-alt', form);
  const ogTitleIn = qs('#p-og-title', form);
  const ogDescIn = qs('#p-og-desc', form);
  const twTitleIn = qs('#p-tw-title', form);
  const twDescIn = qs('#p-tw-desc', form);
  const svcTypeIn = qs('#p-svc-type', form);
  const svcDescIn = qs('#p-svc-desc', form);

  const serpSlugEl = qs('#p-serp-slug', form);
  const serpTitleEl = qs('#p-serp-title', form);
  const serpDescEl = qs('#p-serp-desc', form);

  const settingsDrawer = qs('#product-settings-drawer', form);
  const toggleSettingsBtn = qs('#toggle-prod-settings-btn', form);
  const closeSettingsBtn = qs('#close-prod-settings-btn', form);
  const undoBtn = qs('#prod-undo-btn', form);
  const redoBtn = qs('#prod-redo-btn', form);
  const statusBadgeEl = qs('[data-autosave-status]', form);
  const dirtyBadgeEl = qs('[data-dirty-indicator]', form);

  let dirty = false;
  let submitting = false;
  let autosaveTimer = 0;
  let historyTimer = 0;
  let slugEditedManually = !isNew;
  const saveConfirmed = form.getAttribute('data-save-confirmed') === '1';
  const hasOldPost = form.getAttribute('data-has-old-post') === '1';
  const lsKey = 'ndt_product_canvas_draft_' + (pid > 0 ? pid : 'new');

  // ===== 1. History & Snapshot State =====
  const history = E.createHistory(40);

  function captureState() {
    const simple = {};
    qsa('input, textarea, select', form).forEach((el) => {
      const name = el.getAttribute('name') || '';
      if (!name || name === '_csrf' || name === 'action' || name === 'version') return;
      if (el.closest('[data-p-repeatable]')) return;
      if (el instanceof HTMLInputElement && el.type === 'checkbox') {
        if (!simple[name]) simple[name] = [];
        if (el.checked) simple[name].push(el.value);
      } else {
        simple[name] = el.value;
      }
    });

    const repeatables = {};
    qsa('[data-p-repeatable]', form).forEach((box) => {
      const key = box.getAttribute('data-p-repeatable') || '';
      const list = qs('[data-p-repeatable-list="' + key + '"]', box);
      if (!key || !list) return;
      repeatables[key] = qsa('[data-p-repeatable-item]', list).map((item) => {
        const vals = [];
        qsa('input, textarea, select', item).forEach((f) => vals.push(f.value));
        return vals;
      });
    });

    return { simple, repeatables };
  }

  function restoreState(snap) {
    if (!snap || !snap.simple) return;

    Object.entries(snap.repeatables || {}).forEach(([key, rows]) => {
      const box = qs('[data-p-repeatable="' + key + '"]', form);
      const list = box ? qs('[data-p-repeatable-list="' + key + '"]', box) : null;
      const tpl = box ? qs('template[data-p-row-template="' + key + '"]', box) : null;
      if (!list || !tpl || !tpl.content.firstElementChild) return;
      list.replaceChildren();
      (Array.isArray(rows) ? rows : []).forEach((vals) => {
        const clone = tpl.content.firstElementChild.cloneNode(true);
        const inputs = qsa('input, textarea, select', clone);
        inputs.forEach((f, idx) => {
          if (idx < vals.length) f.value = vals[idx];
        });
        list.appendChild(clone);
      });
      reindexRepeatableList(list);
    });

    qsa('input, textarea, select', form).forEach((el) => {
      const name = el.getAttribute('name') || '';
      if (!name || el.closest('[data-p-repeatable]')) return;
      if (!Object.prototype.hasOwnProperty.call(snap.simple, name)) return;
      if (el instanceof HTMLInputElement && el.type === 'checkbox') {
        const arr = Array.isArray(snap.simple[name]) ? snap.simple[name] : [];
        el.checked = arr.includes(el.value);
      } else {
        el.value = String(snap.simple[name] ?? '');
      }
    });

    syncAllEmHeadingsFromHidden();
    syncVariantUi(variantSelect?.value || 'specs');
    syncCtaPreview();
    syncCardSummaryToggle();
    syncGalleryPreviewFromSelection();
    syncBreadcrumbAndSeoUi();
    syncRelatedPreview();
    autoResizeTextareas();
    refreshUndoButtons();
  }

  function refreshUndoButtons() {
    if (undoBtn) undoBtn.disabled = !history.canUndo();
    if (redoBtn) redoBtn.disabled = !history.canRedo();
  }

  function pushHistoryNow() {
    window.clearTimeout(historyTimer);
    history.push(captureState());
    refreshUndoButtons();
  }

  function markDirty(immediateHistory) {
    dirty = true;
    if (dirtyBadgeEl) dirtyBadgeEl.textContent = 'تغییرات ذخیره‌نشده';
    if (immediateHistory) {
      pushHistoryNow();
    } else {
      window.clearTimeout(historyTimer);
      historyTimer = window.setTimeout(pushHistoryNow, 450);
    }
    saveLocalBackup();
    scheduleServerAutosave();
    syncBreadcrumbAndSeoUi();
  }

  // ===== 2. Floating Toolbar, Link Modal & *word* Inline Headings =====
  const linkModal = E.initLinkModal(qs('#ndt-link-modal'), {
    getAnchors: () => [],
  });

  E.initFloatingToolbar(qs('#ndt-floating-toolbar'), {
    onRequestLink(req) {
      linkModal?.open(req);
    },
    onFormat() {
      // input event handles sync cleanly
    },
  });

  function syncEmHeadingFromHidden(el) {
    const targetId = el.getAttribute('data-em-target') || '';
    const hiddenIn = targetId ? qs('#' + CSS.escape(targetId), form) : null;
    if (!hiddenIn) return;
    E.emMarkedToDom(el, hiddenIn.value || '');
  }

  function syncAllEmHeadingsFromHidden() {
    qsa('[data-ndt-em-only="1"]', form).forEach(syncEmHeadingFromHidden);
  }

  qsa('[data-ndt-em-only="1"]', form).forEach((el) => {
    const targetId = el.getAttribute('data-em-target') || '';
    const hiddenIn = targetId ? qs('#' + CSS.escape(targetId), form) : null;
    if (!hiddenIn) return;
    E.emMarkedToDom(el, hiddenIn.value || '');

    el.addEventListener('input', () => {
      hiddenIn.value = E.domToEmMarked(el);
      markDirty(false);
    });

    el.addEventListener('paste', (e) => {
      e.preventDefault();
      const plain = e.clipboardData?.getData('text/plain') || '';
      E.insertFragmentAtSelection(E.sanitizePasteToFragment('', plain, true));
      hiddenIn.value = E.domToEmMarked(el);
      markDirty(false);
    });
  });

  // ===== 3. Custom Media Picker & Quick Upload =====
  const mediaModal = qs('#media-picker-modal');
  const mediaGrid = qs('#media-picker-grid');
  const mediaSearch = qs('#media-picker-search');
  let mediaCallback = null;

  function prependMediaGridItem(fn, alt) {
    if (!mediaGrid || !fn) return;
    const itemBtn = document.createElement('button');
    itemBtn.type = 'button';
    itemBtn.className = 'media-pick-item';
    itemBtn.setAttribute('data-pick-filename', fn);
    itemBtn.setAttribute('data-pick-alt', alt || fn);

    const imgEl = document.createElement('img');
    imgEl.src = '../assets/projects-images/' + encodeURIComponent(fn);
    imgEl.alt = alt || fn;
    imgEl.loading = 'lazy';

    const nameSpan = document.createElement('span');
    nameSpan.className = 'mono text-sm break-all';
    nameSpan.textContent = fn;

    itemBtn.append(imgEl, nameSpan);
    mediaGrid.prepend(itemBtn);
  }

  function openMediaPickerWithCallback(cb) {
    mediaCallback = cb;
    if (mediaSearch) mediaSearch.value = '';
    qsa('.media-pick-item', mediaGrid).forEach((el) => {
      el.hidden = false;
    });
    const errEl = qs('#quick-upload-err', mediaModal);
    if (errEl) {
      errEl.textContent = '';
      errEl.hidden = true;
    }
    mediaModal?.showModal();
  }

  document.addEventListener('click', (e) => {
    const opener = e.target instanceof Element ? e.target.closest('[data-open-media-picker]') : null;
    if (!opener || !form.contains(opener) && opener.closest('#media-picker-modal')) return;
    if (!opener) return;
    const targetId = opener.getAttribute('data-open-media-picker') || '';
    const altId = opener.getAttribute('data-alt-target') || '';
    if (!targetId) return;
    openMediaPickerWithCallback((fn, alt) => {
      const targetIn = qs('#' + CSS.escape(targetId), form);
      if (targetIn) {
        targetIn.value = fn;
        targetIn.dispatchEvent(new Event('input', { bubbles: true }));
        targetIn.dispatchEvent(new Event('change', { bubbles: true }));
      }
      if (altId && alt) {
        const altIn = qs('#' + CSS.escape(altId), form);
        if (altIn && !altIn.value.trim()) {
          altIn.value = alt;
          altIn.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }
    });
  });

  qs('[data-close-media-picker]', mediaModal)?.addEventListener('click', () => mediaModal?.close());

  mediaSearch?.addEventListener('input', () => {
    const q = mediaSearch.value.trim().toLowerCase();
    qsa('.media-pick-item', mediaGrid).forEach((item) => {
      const fn = (item.getAttribute('data-pick-filename') || '').toLowerCase();
      const alt = (item.getAttribute('data-pick-alt') || '').toLowerCase();
      item.hidden = !!q && !fn.includes(q) && !alt.includes(q);
    });
  });

  mediaGrid?.addEventListener('click', (e) => {
    const item = e.target instanceof Element ? e.target.closest('[data-pick-filename]') : null;
    if (!item) return;
    const fn = item.getAttribute('data-pick-filename') || '';
    const alt = item.getAttribute('data-pick-alt') || '';
    if (typeof mediaCallback === 'function') mediaCallback(fn, alt);
    mediaModal?.close();
  });

  const quickUploadBtn = qs('#quick-upload-btn', mediaModal);
  quickUploadBtn?.addEventListener('click', async () => {
    const fileIn = qs('#quick-upload-file', mediaModal);
    const altIn = qs('#quick-upload-alt', mediaModal);
    const errEl = qs('#quick-upload-err', mediaModal);
    if (errEl) errEl.hidden = true;
    const file = fileIn?.files?.[0];
    if (!file) {
      if (errEl) {
        errEl.textContent = 'لطفاً ابتدا یک فایل تصویر انتخاب کنید.';
        errEl.hidden = false;
      }
      return;
    }
    const alt = (altIn?.value || '').trim();
    if (alt.length < 3) {
      if (errEl) {
        errEl.textContent = 'متن جایگزین (Alt) حداقل ۳ کاراکتر الزامی است.';
        errEl.hidden = false;
      }
      altIn?.focus();
      return;
    }

    const orig = quickUploadBtn.textContent || 'آپلود';
    quickUploadBtn.disabled = true;
    quickUploadBtn.textContent = 'در حال آپلود...';
    try {
      const res = await E.uploadImageFile(
        file,
        alt,
        quickUploadBtn.getAttribute('data-upload-url') || uploadUrl,
        quickUploadBtn.getAttribute('data-csrf') || csrfToken,
        slugIn?.value || 'product'
      );
      if (res && res.ok && res.filename) {
        prependMediaGridItem(res.filename, alt);
        if (fileIn) fileIn.value = '';
        if (altIn) altIn.value = '';
        if (typeof mediaCallback === 'function') mediaCallback(res.filename, alt);
        mediaModal?.close();
      } else if (errEl) {
        errEl.textContent = (res && res.error) || 'آپلود ناموفق بود.';
        errEl.hidden = false;
      }
    } catch {
      if (errEl) {
        errEl.textContent = 'خطا در ارتباط با سرور هنگام آپلود.';
        errEl.hidden = false;
      }
    } finally {
      quickUploadBtn.disabled = false;
      quickUploadBtn.textContent = orig;
    }
  });

  // ===== 4. Gallery Stage & Slide Strip (Photo Mode) =====
  function addGallerySlide(fn, alt, title) {
    const box = qs('[data-p-repeatable="images_fa"]', form);
    const list = box ? qs('[data-p-repeatable-list="images_fa"]', box) : null;
    const tpl = box ? qs('template[data-p-row-template="images_fa"]', box) : null;
    if (!list || !tpl || !tpl.content.firstElementChild) return;

    const clone = tpl.content.firstElementChild.cloneNode(true);
    list.appendChild(clone);
    reindexRepeatableList(list);

    const srcIn = qs('input[name$="[src]"]', clone);
    const titleInSlide = qs('input[name$="[title]"]', clone);
    const altInSlide = qs('input[name$="[alt]"]', clone);

    if (srcIn && fn) srcIn.value = fn;
    if (altInSlide && alt) altInSlide.value = alt;
    if (titleInSlide) titleInSlide.value = title || (titleIn?.value || '');

    if (coverImgIn && !coverImgIn.value.trim() && fn) {
      coverImgIn.value = fn;
    }
    if (coverAltIn && !coverAltIn.value.trim() && alt) {
      coverAltIn.value = alt;
    }

    selectSlideItem(clone);
    syncThumbInItem(clone);
    markDirty(true);
  }

  function selectSlideItem(slideEl) {
    const list = qs('#gallery-slides-list', form);
    if (!list) return;
    qsa('[data-slide-item]', list).forEach((s) => s.classList.remove('is-selected-slide'));
    if (slideEl) {
      slideEl.classList.add('is-selected-slide');
    }
    syncGalleryPreviewFromSelection();
  }

  function syncThumbInItem(item) {
    const thumb = qs('[data-thumb-preview]', item);
    if (!thumb) return;
    const srcInput = qs('input[name$="[src]"], input[data-name-pattern$="[src]"]', item);
    const file = (srcInput?.value || '').trim().replace(/[?#].*$/, '').split(/[\\/]/).pop() || '';
    if (file) {
      thumb.src = '../assets/projects-images/' + encodeURIComponent(file);
      thumb.hidden = false;
    } else {
      thumb.removeAttribute('src');
      thumb.hidden = true;
    }
  }

  function syncGalleryPreviewFromSelection() {
    if (thumb3d) {
      const cov = (coverImgIn?.value || '').trim().replace(/[?#].*$/, '').split(/[\\/]/).pop() || '';
      if (cov) {
        thumb3d.src = '../assets/projects-images/' + encodeURIComponent(cov);
        thumb3d.hidden = false;
      } else {
        thumb3d.hidden = true;
      }
    }

    if (!activeGalleryImg || !emptyGalleryBox) return;
    const list = qs('#gallery-slides-list', form);
    let selected = list ? qs('[data-slide-item].is-selected-slide', list) : null;
    if (!selected && list) {
      selected = qs('[data-slide-item]', list);
      if (selected) selected.classList.add('is-selected-slide');
    }
    const slideSrc = selected ? (qs('input[name$="[src]"]', selected)?.value || '').trim() : '';
    const file = (slideSrc || (coverImgIn?.value || '').trim()).replace(/[?#].*$/, '').split(/[\\/]/).pop() || '';
    if (file) {
      activeGalleryImg.src = '../assets/projects-images/' + encodeURIComponent(file);
      activeGalleryImg.alt = coverAltIn?.value || titleIn?.value || '';
      activeGalleryImg.hidden = false;
      emptyGalleryBox.hidden = true;
    } else {
      activeGalleryImg.hidden = true;
      emptyGalleryBox.hidden = false;
    }
  }

  qs('#gallery-add-slide-btn', form)?.addEventListener('click', () => {
    openMediaPickerWithCallback((fn, alt) => {
      addGallerySlide(fn, alt, titleIn?.value || '');
    });
  });

  const galleryDrop = qs('#gallery-drop-target', form);
  if (galleryDrop && !has3d) {
    galleryDrop.addEventListener('dragover', (e) => {
      e.preventDefault();
      galleryDrop.classList.add('is-dragover');
    });
    galleryDrop.addEventListener('dragleave', () => {
      galleryDrop.classList.remove('is-dragover');
    });
    galleryDrop.addEventListener('drop', async (e) => {
      e.preventDefault();
      galleryDrop.classList.remove('is-dragover');
      const files = Array.from(e.dataTransfer?.files || []).filter((f) => /^image\/(jpeg|png|webp)$/i.test(f.type));
      if (!files.length) return;
      if (statusBadgeEl) statusBadgeEl.textContent = 'در حال آپلود تصویر گالری...';
      for (const file of files) {
        try {
          const alt = (titleIn?.value || 'تصویر محصول').trim();
          const res = await E.uploadImageFile(file, alt, uploadUrl, csrfToken, slugIn?.value || 'product');
          if (res && res.ok && res.filename) {
            prependMediaGridItem(res.filename, alt);
            addGallerySlide(res.filename, alt, titleIn?.value || '');
          }
        } catch {
          // Ignore single drop error
        }
      }
      if (statusBadgeEl) statusBadgeEl.textContent = 'آپلود انجام شد';
    });
  }

  // ===== 5. Repeatable Rows Engine (Zero Collision with admin.js) =====
  function reindexRepeatableList(list) {
    const items = qsa('[data-p-repeatable-item]', list);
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

      const upBtn = qs('[data-p-move-row="up"]', item);
      const downBtn = qs('[data-p-move-row="down"]', item);
      if (upBtn) upBtn.disabled = idx === 0;
      if (downBtn) downBtn.disabled = idx === items.length - 1;
    });
  }

  qsa('[data-p-repeatable-list]', form).forEach((list) => {
    reindexRepeatableList(list);
    qsa('[data-p-repeatable-item]', list).forEach(syncThumbInItem);
  });

  form.addEventListener('click', (e) => {
    const target = e.target instanceof Element ? e.target : null;
    if (!target) return;

    const addBtn = target.closest('[data-p-add-row]');
    if (addBtn) {
      const key = addBtn.getAttribute('data-p-add-row') || '';
      const box = qs('[data-p-repeatable="' + key + '"]', form);
      const list = box ? qs('[data-p-repeatable-list="' + key + '"]', box) : null;
      const tpl = box ? qs('template[data-p-row-template="' + key + '"]', box) : null;
      if (list && tpl && tpl.content.firstElementChild) {
        const clone = tpl.content.firstElementChild.cloneNode(true);
        list.appendChild(clone);
        reindexRepeatableList(list);
        syncThumbInItem(clone);
        autoResizeTextareas();
        markDirty(true);
        qs('input, textarea', clone)?.focus();
      }
      return;
    }

    const removeBtn = target.closest('[data-p-remove-row]');
    if (removeBtn) {
      const item = removeBtn.closest('[data-p-repeatable-item]');
      const list = item?.parentElement;
      if (item && list) {
        item.remove();
        reindexRepeatableList(list);
        syncGalleryPreviewFromSelection();
        markDirty(true);
      }
      return;
    }

    const moveBtn = target.closest('[data-p-move-row]');
    if (moveBtn) {
      const dir = moveBtn.getAttribute('data-p-move-row');
      const item = moveBtn.closest('[data-p-repeatable-item]');
      const list = item?.parentElement;
      if (item && list) {
        if (dir === 'up' && item.previousElementSibling) {
          item.previousElementSibling.before(item);
        } else if (dir === 'down' && item.nextElementSibling) {
          item.nextElementSibling.after(item);
        }
        reindexRepeatableList(list);
        syncGalleryPreviewFromSelection();
        markDirty(true);
      }
      return;
    }

    const selSlideBtn = target.closest('[data-select-slide]');
    if (selSlideBtn) {
      const item = selSlideBtn.closest('[data-slide-item]');
      if (item) selectSlideItem(item);
    }
  });

  // ===== 6. Layout Variant, CTA Popover, Card Summary & Related Preview =====
  function syncVariantUi(variant) {
    const v = variant === 'showcase' ? 'showcase' : 'specs';
    if (variantSelect && variantSelect.value !== v) {
      variantSelect.value = v;
    }
    variantPills.forEach((pill) => {
      pill.classList.toggle('is-active', pill.getAttribute('data-pick-variant') === v);
    });
    qsa('[data-variant-section]', form).forEach((sec) => {
      sec.hidden = sec.getAttribute('data-variant-section') !== v;
    });
    const scopeBand = qs('#canvas-scope-band', form);
    const faqBand = qs('#canvas-faq-band', form);
    if (scopeBand) scopeBand.classList.toggle('detail-band--surface', v === 'specs');
    if (faqBand) faqBand.classList.toggle('detail-band--surface', v === 'showcase');
  }

  variantPills.forEach((pill) => {
    pill.addEventListener('click', () => {
      syncVariantUi(pill.getAttribute('data-pick-variant') || 'specs');
      markDirty(true);
    });
  });

  variantSelect?.addEventListener('change', () => {
    syncVariantUi(variantSelect.value);
    markDirty(true);
  });

  const ctaPrimaryIn = qs('#p-cta-primary', form);
  const ctaSecondaryIn = qs('#p-cta-secondary-label', form);
  const ctaSecondaryHrefIn = qs('#p-cta-secondary-href', form);
  const ctaPrimaryPreview = qs('#preview-cta-primary-label', form);
  const ctaSecondaryPreview = qs('#preview-cta-secondary-label', form);
  const ctaPopover = qs('#cta-meta-popover', form);

  function syncCtaPreview() {
    if (ctaPrimaryPreview && ctaPrimaryIn) {
      ctaPrimaryPreview.textContent = ctaPrimaryIn.value.trim() || 'درخواست مشاوره و قیمت';
    }
    if (ctaSecondaryPreview && ctaSecondaryIn) {
      ctaSecondaryPreview.textContent = ctaSecondaryIn.value.trim() || 'بازگشت به لیست محصولات';
    }
  }

  qsa('[data-toggle-cta-popover]', form).forEach((btn) => {
    btn.addEventListener('click', () => {
      if (ctaPopover) ctaPopover.hidden = !ctaPopover.hidden;
    });
  });

  qs('#close-cta-popover-btn', form)?.addEventListener('click', () => {
    if (ctaPopover) ctaPopover.hidden = true;
  });

  qs('#pick-cta-href-btn', form)?.addEventListener('click', () => {
    linkModal?.open({
      text: ctaSecondaryIn?.value || '',
      href: ctaSecondaryHrefIn?.value || '../products',
      apply(res) {
        if (!res) return;
        if (res.remove) {
          if (ctaSecondaryHrefIn) ctaSecondaryHrefIn.value = '../products';
        } else {
          if (res.href && ctaSecondaryHrefIn) ctaSecondaryHrefIn.value = res.href;
          if (res.label && ctaSecondaryIn) ctaSecondaryIn.value = res.label;
        }
        syncCtaPreview();
        markDirty(true);
      },
    });
  });

  function syncCardSummaryToggle() {
    const custom = !!cardCustomChk?.checked;
    if (customSummariesBox) customSummariesBox.hidden = !custom;
    if (!custom && leadIn) {
      const leadTxt = leadIn.value.trim();
      if (homeSumIn) homeSumIn.value = leadTxt;
      if (catUseIn) catUseIn.value = leadTxt;
      if (jsSumIn) jsSumIn.value = leadTxt;
    }
  }

  cardCustomChk?.addEventListener('change', () => {
    syncCardSummaryToggle();
    markDirty(true);
  });

  const relModeIn = qs('#p-rel-mode', form);
  const relPreviewGrid = qs('#canvas-related-preview', form);

  function syncRelatedPreview() {
    if (!relPreviewGrid) return;
    const mode = relModeIn?.value || 'all_others';
    const cards = qsa('[data-rel-preview-slug]', relPreviewGrid);
    const checked = new Set(
      qsa('[data-rel-check]', form)
        .filter((c) => c.checked)
        .map((c) => c.getAttribute('data-rel-check') || '')
    );

    cards.forEach((card) => {
      const slug = card.getAttribute('data-rel-preview-slug') || '';
      card.hidden = mode === 'manual' && checked.size > 0 && !checked.has(slug);
      const noteInput = qs('[data-rel-note="' + CSS.escape(slug) + '"]', form);
      const noteEl = qs('.related-card-note', card);
      if (noteInput && noteEl && noteInput.value.trim() !== '') {
        noteEl.textContent = noteInput.value.trim();
      }
    });
  }

  relModeIn?.addEventListener('change', syncRelatedPreview);

  // ===== 7. Slug Suggest, SERP, Counters, SEO Checklist & Autofill =====
  let slugSuggestTimer = 0;
  async function requestSlugSuggestion(force) {
    if (slugLocked || !slugSuggestUrl || !titleIn || !slugIn) return;
    const title = titleIn.value.trim();
    if (!title || (!force && (slugEditedManually || slugIn.value.trim() !== ''))) return;
    try {
      const res = await fetch(slugSuggestUrl + '&title=' + encodeURIComponent(title), { credentials: 'same-origin' });
      const data = await res.json();
      if (data && data.ok && data.slug) {
        slugIn.value = data.slug;
        syncBreadcrumbAndSeoUi();
      }
    } catch {
      // Ignore transient lookup failures
    }
  }

  qs('#prod-suggest-slug-btn', form)?.addEventListener('click', () => {
    slugEditedManually = false;
    requestSlugSuggestion(true);
    markDirty(true);
  });

  slugIn?.addEventListener('input', () => {
    slugEditedManually = true;
    syncBreadcrumbAndSeoUi();
  });

  function updateCounters() {
    qsa('[data-p-counter-for]', form).forEach((badge) => {
      const id = badge.getAttribute('data-p-counter-for') || '';
      const inp = id ? qs('#' + CSS.escape(id), form) : null;
      if (!inp) return;
      const len = inp.value.trim().length;
      const min = Number(badge.getAttribute('data-ideal-min') || '0');
      const max = Number(badge.getAttribute('data-ideal-max') || '999');
      badge.textContent = E.toFaDigits(len) + ' / ' + E.toFaDigits(max) + ' کاراکتر';
      badge.classList.remove('char-counter--ok', 'char-counter--warn', 'char-counter--err');
      if (len === 0) return;
      if (len > max) badge.classList.add('char-counter--err');
      else if (len < min) badge.classList.add('char-counter--warn');
      else badge.classList.add('char-counter--ok');
    });
  }

  function syncBreadcrumbAndSeoUi() {
    const t = (titleIn?.value || '').trim();
    const l = (leadIn?.value || '').trim();
    const s = (slugIn?.value || '').trim();
    const cov = (coverImgIn?.value || '').trim();
    const covAlt = (coverAltIn?.value || '').trim();
    const ogImg = (ogImgIn?.value || '').trim();
    const mTitle = (seoTitleIn?.value || '').trim();
    const mDesc = (seoDescIn?.value || '').trim();

    if (breadcrumbTitle) breadcrumbTitle.textContent = t || 'محصول جدید';
    if (serpSlugEl) serpSlugEl.textContent = s || 'new-product';
    if (serpTitleEl) serpTitleEl.textContent = mTitle || ((t || 'محصول جدید') + ' | نوین درب تهران');
    if (serpDescEl) serpDescEl.textContent = mDesc || l;

    updateCounters();

    const validFaqs = qsa('[data-faq-row] input[name$="[question]"]', form).filter((i) => i.value.trim().length > 3).length;
    const effectiveTitleLen = (mTitle || t).length;
    const effectiveDescLen = (mDesc || l).length;

    const checks = {
      title: effectiveTitleLen > 0 && effectiveTitleLen <= 60,
      desc: effectiveDescLen >= 120 && effectiveDescLen <= 160,
      cover: cov.length > 0 || ogImg.length > 0,
      alt: covAlt.length >= 3,
      faqs: validFaqs >= 3,
    };

    const checklist = qs('#p-seo-checklist', form);
    if (checklist) {
      Object.entries(checks).forEach(([k, ok]) => {
        const li = qs('[data-p-seo="' + k + '"]', checklist);
        if (!li) return;
        li.classList.toggle('is-ok', ok);
        li.classList.toggle('is-warn', !ok);
      });
    }
  }

  qs('#prod-seo-autofill-btn', form)?.addEventListener('click', () => {
    const t = (titleIn?.value || '').trim();
    const l = (leadIn?.value || '').trim();
    const cov = (coverImgIn?.value || '').trim();
    const covAlt = (coverAltIn?.value || '').trim();

    if (t && seoTitleIn && !seoTitleIn.value.trim()) {
      seoTitleIn.value = t + ' | فروش، نصب و سرویس | نوین درب تهران';
    }
    if (l && seoDescIn && !seoDescIn.value.trim()) {
      seoDescIn.value = l.slice(0, 160);
    }
    const finalTitle = (seoTitleIn?.value || '').trim() || t;
    const finalDesc = (seoDescIn?.value || '').trim() || l;
    if (ogTitleIn && !ogTitleIn.value.trim()) ogTitleIn.value = finalTitle;
    if (ogDescIn && !ogDescIn.value.trim()) ogDescIn.value = finalDesc;
    if (twTitleIn && !twTitleIn.value.trim()) twTitleIn.value = finalTitle;
    if (twDescIn && !twDescIn.value.trim()) twDescIn.value = finalDesc;
    if (ogImgIn && !ogImgIn.value.trim() && cov) ogImgIn.value = cov;
    if (ogAltIn && !ogAltIn.value.trim() && (covAlt || t)) ogAltIn.value = covAlt || t;
    if (svcTypeIn && !svcTypeIn.value.trim() && t) svcTypeIn.value = 'فروش، نصب، تعمیر و سرویس ' + t;
    if (svcDescIn && !svcDescIn.value.trim() && finalDesc) svcDescIn.value = finalDesc;

    markDirty(true);
  });

  // ===== 8. Settings Drawer, Focus Mode & Textarea Autosize =====
  function setSettingsDrawerOpen(open) {
    if (!settingsDrawer) return;
    settingsDrawer.hidden = !open;
    if (toggleSettingsBtn) toggleSettingsBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  toggleSettingsBtn?.addEventListener('click', () => {
    setSettingsDrawerOpen(settingsDrawer ? settingsDrawer.hidden : true);
  });

  closeSettingsBtn?.addEventListener('click', () => {
    setSettingsDrawerOpen(false);
  });

  qsa('[data-open-prod-settings]', form).forEach((btn) => {
    btn.addEventListener('click', () => {
      const sec = btn.getAttribute('data-open-prod-settings') || '';
      setSettingsDrawerOpen(true);
      const det = sec ? qs('[data-prod-sec="' + sec + '"]', settingsDrawer) : null;
      if (det instanceof HTMLDetailsElement) {
        det.open = true;
        det.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  });

  qs('[data-toggle-focus-mode]', form)?.addEventListener('click', (e) => {
    const pressed = document.body.classList.toggle('editor-focus-mode');
    if (e.currentTarget instanceof HTMLElement) {
      e.currentTarget.setAttribute('aria-pressed', pressed ? 'true' : 'false');
    }
  });

  function autoResizeTextareas() {
    qsa('textarea.ndt-autosize', form).forEach((ta) => {
      if (!(ta instanceof HTMLTextAreaElement)) return;
      const lines = ta.value.split(/\r?\n/);
      const est = lines.reduce((acc, ln) => acc + Math.max(1, Math.ceil(ln.length / 58)), 0);
      ta.rows = Math.max(2, Math.min(12, est));
    });
  }

  // ===== 9. Input Listeners, Autosave, LocalStorage Backup & Submit =====
  function saveLocalBackup() {
    try {
      localStorage.setItem(lsKey, JSON.stringify({ ts: Date.now(), state: captureState() }));
    } catch {
      // Ignore storage quota issues
    }
  }

  async function runServerAutosave() {
    if (pid <= 0 || !autosaveUrl || submitting) return;
    const fd = new FormData(form);
    fd.set('action', 'autosave');
    if (statusBadgeEl) statusBadgeEl.textContent = 'در حال ذخیرهٔ خودکار...';

    try {
      const res = await fetch(autosaveUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (data && data.ok) {
        if (data.version && versionIn) versionIn.value = String(data.version);
        dirty = false;
        try {
          localStorage.removeItem(lsKey);
        } catch {
          // Ignore
        }
        if (dirtyBadgeEl) dirtyBadgeEl.textContent = 'ذخیره شده';
        if (statusBadgeEl) statusBadgeEl.textContent = 'ذخیرهٔ خودکار: ' + (data.saved_at || 'انجام شد');
      } else if (statusBadgeEl) {
        statusBadgeEl.textContent = 'هشدار ذخیرهٔ خودکار';
      }
    } catch {
      if (statusBadgeEl) statusBadgeEl.textContent = 'خطا در ذخیرهٔ خودکار';
    }
  }

  function scheduleServerAutosave() {
    if (pid <= 0) return;
    window.clearTimeout(autosaveTimer);
    autosaveTimer = window.setTimeout(runServerAutosave, 2600);
  }

  form.addEventListener('input', (e) => {
    const t = e.target;
    if (!(t instanceof Element)) return;

    if (t === titleIn) {
      const heroHidden = qs('#p-hero-title-hidden', form);
      const heroH1 = qs('#canvas-p-hero-h1', form);
      if (heroHidden && heroH1 && !heroHidden.value.trim()) {
        E.emMarkedToDom(heroH1, titleIn.value);
      }
      if (isNew && !slugEditedManually) {
        window.clearTimeout(slugSuggestTimer);
        slugSuggestTimer = window.setTimeout(() => requestSlugSuggestion(false), 550);
      }
    }

    if (t === leadIn && cardCustomChk && !cardCustomChk.checked) {
      syncCardSummaryToggle();
    }

    if (t === ctaPrimaryIn || t === ctaSecondaryIn) {
      syncCtaPreview();
    }

    if (t === coverImgIn || t === coverAltIn || t.matches('input[name$="[src]"]')) {
      const slideItem = t.closest('[data-slide-item]');
      if (slideItem) {
        syncThumbInItem(slideItem);
        selectSlideItem(slideItem);
      }
      if (t.matches('input[name$="[src]"]') && coverImgIn && !coverImgIn.value.trim()) {
        coverImgIn.value = t.value.trim();
      }
      syncGalleryPreviewFromSelection();
    }

    if (t.hasAttribute('data-rel-note')) {
      syncRelatedPreview();
    }

    if (t.classList.contains('ndt-autosize')) {
      autoResizeTextareas();
    }

    markDirty(false);
  });

  form.addEventListener('change', (e) => {
    const t = e.target;
    if (t instanceof Element && (t.hasAttribute('data-rel-check') || t === relModeIn)) {
      syncRelatedPreview();
    }
    if (t === coverImgIn || t === coverAltIn) {
      syncGalleryPreviewFromSelection();
    }
    markDirty(true);
  });

  // Undo / Redo buttons & Keyboard Shortcuts
  undoBtn?.addEventListener('click', () => {
    const prev = history.undo();
    if (prev) restoreState(prev);
  });
  redoBtn?.addEventListener('click', () => {
    const next = history.redo();
    if (next) restoreState(next);
  });

  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      if (typeof form.requestSubmit === 'function') {
        const saveBtn = qs('button[type="submit"][value="save"]', form);
        if (saveBtn) form.requestSubmit(saveBtn);
        else form.requestSubmit();
      }
      return;
    }

    const active = document.activeElement;
    const isRichEditable = active instanceof HTMLElement && active.hasAttribute('contenteditable');
    if (!isRichEditable && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
      if (e.shiftKey) {
        if (history.canRedo()) {
          e.preventDefault();
          restoreState(history.redo());
        }
      } else if (history.canUndo()) {
        e.preventDefault();
        restoreState(history.undo());
      }
      return;
    }

    if (e.key === 'Escape') {
      if (ctaPopover && !ctaPopover.hidden) ctaPopover.hidden = true;
      else if (settingsDrawer && !settingsDrawer.hidden) setSettingsDrawerOpen(false);
    }
  });

  // Ensure invalid fields inside closed drawer become visible
  form.addEventListener(
    'invalid',
    (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (target.closest('#product-settings-drawer')) {
        setSettingsDrawerOpen(true);
        const det = target.closest('details');
        if (det instanceof HTMLDetailsElement) det.open = true;
      }
      submitting = false;
    },
    true
  );

  function syncAllBeforeSubmit() {
    qsa('[data-ndt-em-only="1"]', form).forEach((el) => {
      const targetId = el.getAttribute('data-em-target') || '';
      const hiddenIn = targetId ? qs('#' + CSS.escape(targetId), form) : null;
      if (hiddenIn) hiddenIn.value = E.domToEmMarked(el);
    });
    qsa('[data-p-repeatable-list]', form).forEach(reindexRepeatableList);
    syncCardSummaryToggle();
  }

  form.addEventListener('ndt:sync-before-submit', syncAllBeforeSubmit);

  window.addEventListener('ndt:clear-dirty', () => {
    submitting = true;
    dirty = false;
    window.clearTimeout(autosaveTimer);
    try {
      localStorage.removeItem(lsKey);
    } catch {
      // Ignore
    }
  });

  form.addEventListener('submit', (e) => {
    syncAllBeforeSubmit();
    const isPreviewLive = e.submitter instanceof HTMLButtonElement && e.submitter.value === 'preview-live';
    if (isPreviewLive) {
      return;
    }
    submitting = true;
    dirty = false;
    window.clearTimeout(autosaveTimer);
  });

  window.addEventListener('beforeunload', (e) => {
    if (dirty && !submitting) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  // ===== 10. Initial Hydration =====
  syncVariantUi(variantSelect?.value || 'specs');
  syncCtaPreview();
  syncCardSummaryToggle();
  syncGalleryPreviewFromSelection();
  syncBreadcrumbAndSeoUi();
  syncRelatedPreview();
  autoResizeTextareas();

  if (saveConfirmed && !hasOldPost) {
    try {
      localStorage.removeItem(lsKey);
    } catch {
      // Ignore
    }
  } else if (!hasOldPost) {
    try {
      const saved = JSON.parse(localStorage.getItem(lsKey) || 'null');
      if (saved && saved.state && saved.ts && Date.now() - saved.ts < 86400000) {
        const shouldRestore = isNew
          ? !slugIn?.value.trim() && !titleIn?.value.trim()
          : JSON.stringify(saved.state) !== JSON.stringify(captureState());
        if (shouldRestore) {
          restoreState(saved.state);
          dirty = true;
          if (dirtyBadgeEl) dirtyBadgeEl.textContent = 'پیش‌نویس محلی بازیابی شد';
          if (statusBadgeEl) statusBadgeEl.textContent = 'پیش‌نویس ذخیره‌نشده بازیابی شد';
        }
      }
    } catch {
      // Ignore invalid localStorage payload
    }
  }

  history.reset(captureState());
  refreshUndoButtons();
})();
