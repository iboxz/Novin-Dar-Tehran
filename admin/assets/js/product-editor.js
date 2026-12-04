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
  const imgBase = form.getAttribute('data-img-base') || '../assets/projects-images/';
  const csrfToken = form.getAttribute('data-csrf') || '';

  const versionIn = qs('#product-version-input', form);
  const titleIn = qs('#p-title-fa', form);
  const heroHiddenIn = qs('#p-hero-title-hidden', form);
  const heroH1El = qs('#canvas-p-hero-h1', form);
  const breadcrumbTitle = qs('#canvas-breadcrumb-title', form);
  const leadIn = qs('#p-lead-fa', form);
  const slugIn = qs('#p-slug', form);
  const variantSelect = qs('#p-layout-variant', form);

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
  let titleEditedManually = !isNew && !!(titleIn && titleIn.value.trim());
  let lastAutoCover = (coverImgIn?.value || '').trim();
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
      if (el.closest('[data-p-repeatable], [data-custom-section]')) return;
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

    const csList = qs('#canvas-custom-sections-list', form);
    const customSections = csList
      ? qsa('[data-custom-section]', csList).map((sec) => {
          const kind = sec.getAttribute('data-custom-kind') || 'specs';
          const surface = qs('[data-cs-field="surface"]', sec)?.value === '1' ? '1' : '0';
          const heading = qs('[data-cs-heading-hidden]', sec)?.value || '';
          const items = qsa('[data-cs-item]', sec).map((item) => {
            const obj = {};
            qsa('[data-cs-item-field]', item).forEach((f) => {
              const fk = f.getAttribute('data-cs-item-field') || '';
              if (fk) obj[fk] = f.value;
            });
            return obj;
          });
          return { kind, surface, heading, items };
        })
      : [];

    return { simple, repeatables, customSections };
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

    const csList = qs('#canvas-custom-sections-list', form);
    if (csList && Array.isArray(snap.customSections)) {
      csList.replaceChildren();
      snap.customSections.forEach((secData) => {
        if (!secData || typeof secData !== 'object') return;
        const kind = ['specs', 'cards', 'prose'].includes(secData.kind) ? secData.kind : 'specs';
        const secTpl = qs('template[data-custom-section-template="' + kind + '"]', form);
        if (!secTpl || !secTpl.content.firstElementChild) return;
        const secClone = secTpl.content.firstElementChild.cloneNode(true);
        const isSurf = secData.surface === '1' || secData.surface === true;
        secClone.classList.toggle('detail-band--surface', isSurf);
        const surfIn = qs('[data-cs-field="surface"]', secClone);
        if (surfIn) surfIn.value = isSurf ? '1' : '0';
        const headIn = qs('[data-cs-heading-hidden]', secClone);
        if (headIn) headIn.value = String(secData.heading || '');

        const itemsList = qs('[data-cs-items-list]', secClone);
        const itemTpl = qs('template[data-cs-item-tpl]', secClone);
        if (itemsList && itemTpl && itemTpl.content.firstElementChild) {
          itemsList.replaceChildren();
          const rowArr = Array.isArray(secData.items) ? secData.items : [];
          rowArr.forEach((it) => {
            if (!it || typeof it !== 'object') return;
            const itemClone = itemTpl.content.firstElementChild.cloneNode(true);
            qsa('[data-cs-item-field]', itemClone).forEach((f) => {
              const fk = f.getAttribute('data-cs-item-field') || '';
              if (fk && Object.prototype.hasOwnProperty.call(it, fk)) {
                f.value = String(it[fk] ?? '');
              }
            });
            itemsList.appendChild(itemClone);
          });
        }
        csList.appendChild(secClone);
        qsa('[data-ndt-em-only="1"]', secClone).forEach(bindEmEditable);
      });
      reindexCustomSections();
    }

    qsa('input, textarea, select', form).forEach((el) => {
      const name = el.getAttribute('name') || '';
      if (!name || el.closest('[data-p-repeatable], [data-custom-section]')) return;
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

  function resolveEmHidden(el) {
    const targetId = el.getAttribute('data-em-target') || '';
    if (targetId) return qs('#' + CSS.escape(targetId), form);
    return el.parentElement ? el.parentElement.querySelector('[data-cs-heading-hidden]') : null;
  }

  function syncEmHeadingFromHidden(el) {
    const hiddenIn = resolveEmHidden(el);
    if (!hiddenIn) return;
    E.emMarkedToDom(el, hiddenIn.value || '');
  }

  function syncAllEmHeadingsFromHidden() {
    qsa('[data-ndt-em-only="1"]', form).forEach(syncEmHeadingFromHidden);
  }

  function bindEmEditable(el) {
    if (!el || el.dataset.emBound === '1') return;
    const hiddenIn = resolveEmHidden(el);
    if (!hiddenIn) return;
    el.dataset.emBound = '1';
    E.emMarkedToDom(el, hiddenIn.value || '');

    el.addEventListener('input', () => {
      const h = resolveEmHidden(el);
      if (h) h.value = E.domToEmMarked(el);
      markDirty(false);
    });

    el.addEventListener('paste', (e) => {
      e.preventDefault();
      const plain = e.clipboardData?.getData('text/plain') || '';
      E.insertFragmentAtSelection(E.sanitizePasteToFragment('', plain, true));
      const h = resolveEmHidden(el);
      if (h) h.value = E.domToEmMarked(el);
      markDirty(false);
    });
  }

  qsa('[data-ndt-em-only="1"]', form).forEach(bindEmEditable);

  // ===== 3. Custom Media Picker & Quick Upload =====
  const mediaModal = qs('#media-picker-modal');
  const mediaGrid = qs('#media-picker-grid');
  const mediaSearch = qs('#media-picker-search');
  let mediaCallback = null;

  function defaultAltForFile(rawAlt, file) {
    let alt = String(rawAlt || '').trim();
    if (!alt) alt = (titleIn?.value || '').trim();
    if (!alt && file?.name) alt = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim();
    if (!alt) alt = 'تصویر محصول';
    if (alt.length < 3) alt = alt + ' محصول';
    return alt;
  }

  function cleanFilename(raw) {
    return String(raw || '').trim().replace(/[?#].*$/, '').split(/[\\/]/).pop() || '';
  }

  function prependMediaGridItem(fn, alt) {
    if (!mediaGrid || !fn) return;
    const itemBtn = document.createElement('button');
    itemBtn.type = 'button';
    itemBtn.className = 'media-pick-item';
    itemBtn.setAttribute('data-pick-filename', fn);
    itemBtn.setAttribute('data-pick-alt', alt || fn);

    const imgEl = document.createElement('img');
    imgEl.src = imgBase + encodeURIComponent(fn);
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
    if (!opener || !form.contains(opener)) return;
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
    const alt = defaultAltForFile(altIn?.value || '', file);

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
  function syncCoverFromSlides() {
    if (has3d || !coverImgIn) return;
    const list = qs('#gallery-slides-list', form);
    const slides = list ? qsa('[data-slide-item]', list) : [];
    const files = slides
      .map((s) => cleanFilename(qs('input[name$="[src]"]', s)?.value || ''))
      .filter(Boolean);
    const firstFile = files[0] || '';
    const firstAlt = slides[0] ? (qs('input[name$="[alt]"]', slides[0])?.value || '').trim() : '';
    const curCover = cleanFilename(coverImgIn.value);

    if (!curCover || curCover === lastAutoCover || (files.length > 0 && !files.includes(curCover))) {
      coverImgIn.value = firstFile;
      lastAutoCover = firstFile;
      if (ogImgIn && (!ogImgIn.value.trim() || cleanFilename(ogImgIn.value) === curCover)) {
        ogImgIn.value = firstFile;
      }
    }
    if (coverAltIn && !coverAltIn.value.trim() && firstAlt) {
      coverAltIn.value = firstAlt;
    }
  }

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

    syncCoverFromSlides();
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
    const file = cleanFilename(srcInput?.value || '');
    if (file) {
      thumb.src = imgBase + encodeURIComponent(file);
      thumb.hidden = false;
    } else {
      thumb.removeAttribute('src');
      thumb.hidden = true;
    }
  }

  function syncGalleryPreviewFromSelection() {
    if (thumb3d) {
      const cov = cleanFilename(coverImgIn?.value || '');
      if (cov) {
        thumb3d.src = imgBase + encodeURIComponent(cov);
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
    const file = cleanFilename(slideSrc || coverImgIn?.value || '');
    if (file) {
      activeGalleryImg.src = imgBase + encodeURIComponent(file);
      activeGalleryImg.alt = coverAltIn?.value || titleIn?.value || '';
      activeGalleryImg.hidden = false;
      emptyGalleryBox.hidden = true;
    } else {
      activeGalleryImg.removeAttribute('src');
      activeGalleryImg.hidden = true;
      emptyGalleryBox.hidden = false;
    }
  }

  async function uploadDirectGalleryFiles(files) {
    const valid = Array.from(files || []).filter((f) => /^image\/(jpeg|png|webp)$/i.test(f.type) || /\.(jpe?g|png|webp)$/i.test(f.name || ''));
    if (!valid.length) return;
    if (statusBadgeEl) statusBadgeEl.textContent = 'در حال آپلود تصویر...';
    let uploadedCount = 0;
    let firstErr = '';
    for (const file of valid) {
      try {
        const alt = defaultAltForFile('', file);
        const res = await E.uploadImageFile(file, alt, uploadUrl, csrfToken, slugIn?.value || 'product');
        if (res && res.ok && res.filename) {
          prependMediaGridItem(res.filename, alt);
          addGallerySlide(res.filename, alt, titleIn?.value || '');
          uploadedCount++;
        } else if (!firstErr) {
          firstErr = (res && res.error) || 'آپلود تصویر ناموفق بود.';
        }
      } catch {
        if (!firstErr) firstErr = 'خطا در ارتباط با سرور هنگام آپلود.';
      }
    }
    if (statusBadgeEl) {
      statusBadgeEl.textContent = uploadedCount > 0 ? 'تصویر آپلود شد ✓' : (firstErr || 'آپلود ناموفق بود');
    }
  }

  qs('#gallery-direct-upload-input', form)?.addEventListener('change', async (e) => {
    const inputEl = e.currentTarget;
    if (!(inputEl instanceof HTMLInputElement) || !inputEl.files?.length) return;
    await uploadDirectGalleryFiles(inputEl.files);
    inputEl.value = '';
  });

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
      await uploadDirectGalleryFiles(e.dataTransfer?.files || []);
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

  // ===== 5B. Unlimited Custom Sections Builder =====
  function reindexCustomSections() {
    const csList = qs('#canvas-custom-sections-list', form);
    if (!csList) return;
    const sections = qsa('[data-custom-section]', csList);
    sections.forEach((sec, sIdx) => {
      const kindIn = qs('[data-cs-field="kind"]', sec);
      const surfIn = qs('[data-cs-field="surface"]', sec);
      const headIn = qs('[data-cs-heading-hidden]', sec);
      if (kindIn) kindIn.setAttribute('name', 'data[custom_sections][' + sIdx + '][kind]');
      if (surfIn) surfIn.setAttribute('name', 'data[custom_sections][' + sIdx + '][surface]');
      if (headIn) headIn.setAttribute('name', 'data[custom_sections][' + sIdx + '][heading]');

      const upSecBtn = qs('[data-cs-move="up"]', sec);
      const downSecBtn = qs('[data-cs-move="down"]', sec);
      if (upSecBtn) upSecBtn.disabled = sIdx === 0;
      if (downSecBtn) downSecBtn.disabled = sIdx === sections.length - 1;

      const items = qsa('[data-cs-item]', sec);
      items.forEach((item, iIdx) => {
        qsa('[data-cs-item-field]', item).forEach((f) => {
          const fk = f.getAttribute('data-cs-item-field') || '';
          if (fk) {
            f.setAttribute('name', 'data[custom_sections][' + sIdx + '][items][' + iIdx + '][' + fk + ']');
          }
        });
        const upItemBtn = qs('[data-cs-item-move="up"]', item);
        const downItemBtn = qs('[data-cs-item-move="down"]', item);
        if (upItemBtn) upItemBtn.disabled = iIdx === 0;
        if (downItemBtn) downItemBtn.disabled = iIdx === items.length - 1;
      });
    });
  }

  reindexCustomSections();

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
        qs('input, textarea', clone)?.focus({ preventScroll: true });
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
        syncCoverFromSlides();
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
        syncCoverFromSlides();
        syncGalleryPreviewFromSelection();
        markDirty(true);
      }
      return;
    }

    const addSecBtn = target.closest('[data-add-custom-section]');
    if (addSecBtn) {
      const kind = addSecBtn.getAttribute('data-add-custom-section') || 'specs';
      const csList = qs('#canvas-custom-sections-list', form);
      const tpl = qs('template[data-custom-section-template="' + kind + '"]', form);
      if (csList && tpl && tpl.content.firstElementChild) {
        const clone = tpl.content.firstElementChild.cloneNode(true);
        const count = qsa('[data-custom-section]', csList).length;
        const isSurf = count % 2 === 0;
        clone.classList.toggle('detail-band--surface', isSurf);
        const surfIn = qs('[data-cs-field="surface"]', clone);
        if (surfIn) surfIn.value = isSurf ? '1' : '0';
        csList.appendChild(clone);
        qsa('[data-ndt-em-only="1"]', clone).forEach(bindEmEditable);
        reindexCustomSections();
        autoResizeTextareas();
        markDirty(true);
        qs('[data-ndt-em-only="1"]', clone)?.focus({ preventScroll: true });
      }
      return;
    }

    const remSecBtn = target.closest('[data-cs-remove]');
    if (remSecBtn) {
      const sec = remSecBtn.closest('[data-custom-section]');
      if (sec) {
        sec.remove();
        reindexCustomSections();
        markDirty(true);
      }
      return;
    }

    const moveSecBtn = target.closest('[data-cs-move]');
    if (moveSecBtn) {
      const dir = moveSecBtn.getAttribute('data-cs-move');
      const sec = moveSecBtn.closest('[data-custom-section]');
      if (sec) {
        if (dir === 'up' && sec.previousElementSibling) {
          sec.previousElementSibling.before(sec);
        } else if (dir === 'down' && sec.nextElementSibling) {
          sec.nextElementSibling.after(sec);
        }
        reindexCustomSections();
        markDirty(true);
      }
      return;
    }

    const surfBtn = target.closest('[data-cs-toggle-surface]');
    if (surfBtn) {
      const sec = surfBtn.closest('[data-custom-section]');
      if (sec) {
        const isSurf = !sec.classList.contains('detail-band--surface');
        sec.classList.toggle('detail-band--surface', isSurf);
        const surfIn = qs('[data-cs-field="surface"]', sec);
        if (surfIn) surfIn.value = isSurf ? '1' : '0';
        markDirty(true);
      }
      return;
    }

    const csAddItemBtn = target.closest('[data-cs-add-item]');
    if (csAddItemBtn) {
      const sec = csAddItemBtn.closest('[data-custom-section]');
      const itemsList = sec ? qs('[data-cs-items-list]', sec) : null;
      const itemTpl = sec ? qs('template[data-cs-item-tpl]', sec) : null;
      if (itemsList && itemTpl && itemTpl.content.firstElementChild) {
        const itemClone = itemTpl.content.firstElementChild.cloneNode(true);
        itemsList.appendChild(itemClone);
        reindexCustomSections();
        autoResizeTextareas();
        markDirty(true);
        qs('input, textarea', itemClone)?.focus({ preventScroll: true });
      }
      return;
    }

    const csRemItemBtn = target.closest('[data-cs-item-remove]');
    if (csRemItemBtn) {
      const item = csRemItemBtn.closest('[data-cs-item]');
      if (item) {
        item.remove();
        reindexCustomSections();
        markDirty(true);
      }
      return;
    }

    const csMoveItemBtn = target.closest('[data-cs-item-move]');
    if (csMoveItemBtn) {
      const dir = csMoveItemBtn.getAttribute('data-cs-item-move');
      const item = csMoveItemBtn.closest('[data-cs-item]');
      if (item) {
        if (dir === 'up' && item.previousElementSibling) {
          item.previousElementSibling.before(item);
        } else if (dir === 'down' && item.nextElementSibling) {
          item.nextElementSibling.after(item);
        }
        reindexCustomSections();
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
    qsa('[data-variant-section]', form).forEach((sec) => {
      sec.hidden = sec.getAttribute('data-variant-section') !== v;
    });
    const scopeBand = qs('#canvas-scope-band', form);
    const faqBand = qs('#canvas-faq-band', form);
    if (scopeBand) scopeBand.classList.toggle('detail-band--surface', v === 'specs');
    if (faqBand) faqBand.classList.toggle('detail-band--surface', v === 'showcase');
  }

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
      titleEditedManually = titleIn.value.trim() !== '';
      if (heroHiddenIn && heroH1El && !heroHiddenIn.value.trim()) {
        E.emMarkedToDom(heroH1El, titleIn.value);
      }
      if (isNew && !slugEditedManually) {
        window.clearTimeout(slugSuggestTimer);
        slugSuggestTimer = window.setTimeout(() => requestSlugSuggestion(false), 550);
      }
    }

    if (t === heroH1El && titleIn && !titleEditedManually) {
      const plainHero = (heroH1El.textContent || '').trim();
      titleIn.value = plainHero;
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

    if (t === coverImgIn || t === coverAltIn || t.matches('input[name$="[src]"], input[name$="[alt]"]')) {
      const slideItem = t.closest('[data-slide-item]');
      if (slideItem) {
        syncThumbInItem(slideItem);
        selectSlideItem(slideItem);
      }
      syncCoverFromSlides();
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
    if (t === coverImgIn || t === coverAltIn || (t instanceof Element && t.matches('input[name$="[src]"]'))) {
      syncCoverFromSlides();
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
      const hiddenIn = resolveEmHidden(el);
      if (hiddenIn) hiddenIn.value = E.domToEmMarked(el);
    });
    if (titleIn && !titleIn.value.trim() && heroH1El) {
      const plainHero = (heroH1El.textContent || '').trim();
      if (plainHero) titleIn.value = plainHero;
    }
    qsa('[data-p-repeatable-list]', form).forEach(reindexRepeatableList);
    reindexCustomSections();
    syncCoverFromSlides();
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
