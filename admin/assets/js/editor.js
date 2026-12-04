(function () {
  'use strict';

  const E = window.NdtInlineEngine;
  if (!E) return;

  const qs = (sel, root = document) => root.querySelector(sel);
  const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const form = qs('#article-editor-form');
  const root = qs('#block-editor-root');
  const canvas = qs('#blocks-canvas');
  const hiddenBlocksInput = qs('#article-blocks-json');
  if (!form || !root || !canvas || !hiddenBlocksInput) return;

  let blockSchemas = [];
  let internalTargets = [];
  let productsMeta = [];
  let articlesMeta = [];
  try {
    blockSchemas = JSON.parse(root.getAttribute('data-block-schemas') || '[]');
    internalTargets = JSON.parse(root.getAttribute('data-internal-targets') || '[]');
    productsMeta = JSON.parse(root.getAttribute('data-products-meta') || '[]');
    articlesMeta = JSON.parse(root.getAttribute('data-articles-meta') || '[]');
  } catch {
    blockSchemas = [];
  }

  const schemaByType = new Map();
  blockSchemas.forEach((s) => {
    if (s && s.type) schemaByType.set(s.type, s);
  });

  let blocks = [];
  try {
    blocks = JSON.parse(hiddenBlocksInput.value || '[]');
    if (!Array.isArray(blocks)) blocks = [];
  } catch {
    blocks = [];
  }

  // Upgrade any legacy list blocks in memory cleanly
  blocks = blocks.map((b, i) => {
    if (!b || typeof b !== 'object') return { id: 'b-' + (i + 1), type: 'paragraph', text: '', runs: [] };
    if (b.type === 'list') {
      const targetType = b.style === 'ordered' ? 'ordered_list' : 'bullet_list';
      const items = (Array.isArray(b.items) ? b.items : []).map((it) =>
        typeof it === 'object' && it
          ? it
          : { text: String(it || ''), runs: E.markdownToRuns(String(it || '')) }
      );
      return { id: b.id || 'b-' + (i + 1), type: targetType, items: items.length ? items : [{ text: '', runs: [] }], props: b.props || undefined };
    }
    return b;
  });

  let selectedBlockIdx = -1;
  let dirty = false;
  let submitting = false;
  let autosaveTimer = 0;
  let activeMenuIdx = -1;

  const history = E.createHistory(45);
  const undoBtn = qs('#editor-undo-btn');
  const redoBtn = qs('#editor-redo-btn');

  // Key form inputs
  const titleIn = qs('#art-title');
  const heroHiddenIn = qs('#art-hero-title-hidden');
  const heroH1 = qs('#canvas-hero-h1');
  const leadHiddenIn = qs('#art-lead');
  const leadP = qs('#canvas-lead-p');
  const coverImgIn = qs('#art-cover-img');
  const coverAltIn = qs('#art-cover-alt');
  const coverCapIn = qs('#art-cover-caption');
  const coverPreviewImg = qs('#canvas-cover-img');
  const coverEmptyEl = qs('#canvas-cover-empty');
  const coverCaptionPreview = qs('#canvas-cover-caption-preview');
  const slugIn = qs('#art-slug');
  const catIn = qs('#art-category');
  const audIn = qs('#art-audience');
  const authorIn = qs('#art-author');
  const dateIn = qs('#art-pub-date');
  const autoNumIn = qs('#art-auto-num-h2');
  const summaryCustomIn = qs('#art-summary-custom');
  const excerptIn = qs('#art-excerpt');
  const seoTitleIn = qs('#art-seo-title');
  const seoDescIn = qs('#art-seo-desc');

  function makeId() {
    return 'b-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 6);
  }

  function cloneBlockDefaults(type) {
    const schema = schemaByType.get(type);
    const defs = schema && schema.defaults ? JSON.parse(JSON.stringify(schema.defaults)) : { text: '', runs: [] };
    return Object.assign({ id: makeId(), type }, defs);
  }

  function getDocSnapshot() {
    return {
      title: titleIn?.value || '',
      hero: heroHiddenIn?.value || '',
      lead: leadHiddenIn?.value || '',
      blocks: JSON.parse(JSON.stringify(blocks)),
    };
  }

  function refreshUndoButtons() {
    if (undoBtn) undoBtn.disabled = !history.canUndo();
    if (redoBtn) redoBtn.disabled = !history.canRedo();
  }

  function syncBlocksInput() {
    hiddenBlocksInput.value = JSON.stringify(blocks);
  }

  const articleId = Number(form.getAttribute('data-article-id') || 0);
  const saveConfirmed = form.getAttribute('data-save-confirmed') === '1';
  const hasOldPost = form.getAttribute('data-has-old-post') === '1';
  const lsKey = 'ndt_article_canvas_draft_' + (articleId > 0 ? articleId : 'new');
  let slugEditedManually = articleId > 0;
  let slugSuggestTimer = 0;

  function saveLocalBackup() {
    try {
      localStorage.setItem(
        lsKey,
        JSON.stringify({
          ts: Date.now(),
          snap: getDocSnapshot(),
          meta: {
            slug: slugIn?.value || '',
            seoTitle: seoTitleIn?.value || '',
            seoDesc: seoDescIn?.value || '',
            cover: coverImgIn?.value || '',
            coverAlt: coverAltIn?.value || '',
          },
        })
      );
    } catch {
      // Ignore storage quota issues
    }
  }

  function markDirty(skipHistoryPush) {
    syncBlocksInput();
    dirty = true;
    const ind = qs('[data-dirty-indicator]');
    if (ind) ind.textContent = 'تغییرات ذخیره‌نشده';
    if (!skipHistoryPush) {
      history.push(getDocSnapshot());
      refreshUndoButtons();
    }
    saveLocalBackup();
    updateLiveMetricsAndUi();
    window.clearTimeout(autosaveTimer);
    if (articleId > 0) {
      autosaveTimer = window.setTimeout(runAutosave, 2600);
    }
  }

  function restoreSnapshot(snap) {
    if (!snap) return;
    if (titleIn) titleIn.value = snap.title || '';
    if (heroHiddenIn) heroHiddenIn.value = snap.hero || '';
    if (heroH1) E.emMarkedToDom(heroH1, snap.hero || '');
    if (leadHiddenIn) leadHiddenIn.value = snap.lead || '';
    if (leadP) E.runsToDom(leadP, E.markdownToRuns(snap.lead || ''), snap.lead || '');
    blocks = Array.isArray(snap.blocks) ? snap.blocks : [];
    syncBlocksInput();
    renderCanvas();
    renderInspector();
    updateLiveMetricsAndUi();
    refreshUndoButtons();
  }

  // ===== Inline Link Modal & Floating Toolbar =====
  function getDocumentAnchors() {
    const out = [];
    let secNum = 1;
    blocks.forEach((b) => {
      if (!b || b.type !== 'h2' || (b.props && b.props.hidden)) return;
      const plain = (b.runs && b.runs.length ? E.runsToPlainText(b.runs) : String(b.text || '')).trim();
      if (!plain) return;
      const numStr = String(secNum++).padStart(2, '0');
      out.push({ id: 'sec-' + numStr, title: E.toFaDigits(numStr) + '. ' + plain.replace(/^[۰-۹0-9]+\s*[\.:\-–—]\s*/u, '') });
    });
    return out;
  }

  const linkModal = E.initLinkModal(qs('#ndt-link-modal'), {
    getAnchors: getDocumentAnchors,
  });

  E.initFloatingToolbar(qs('#ndt-floating-toolbar'), {
    onRequestLink(req) {
      linkModal?.open(req);
    },
    onFormat() {
      // Sync triggered via input event cleanly
    },
  });

  // ===== Header Inline Sync (Title, Hero H1, Lead, Cover) =====
  if (heroH1 && heroHiddenIn) {
    E.emMarkedToDom(heroH1, heroHiddenIn.value || titleIn?.value || '');
    heroH1.addEventListener('input', () => {
      heroHiddenIn.value = E.domToEmMarked(heroH1);
      markDirty(false);
    });
    heroH1.addEventListener('paste', (e) => {
      e.preventDefault();
      const plain = e.clipboardData?.getData('text/plain') || '';
      E.insertFragmentAtSelection(E.sanitizePasteToFragment('', plain, true));
      heroHiddenIn.value = E.domToEmMarked(heroH1);
      markDirty(false);
    });
  }

  if (titleIn) {
    titleIn.addEventListener('input', () => {
      if (heroH1 && heroHiddenIn && !heroHiddenIn.value.trim()) {
        E.emMarkedToDom(heroH1, titleIn.value);
      }
      if (articleId === 0 && !slugEditedManually && slugIn) {
        window.clearTimeout(slugSuggestTimer);
        slugSuggestTimer = window.setTimeout(async () => {
          const url = form.getAttribute('data-slug-suggest-url') || '';
          const t = titleIn.value.trim();
          if (!t || !url || slugEditedManually) return;
          try {
            const res = await fetch(url + '&title=' + encodeURIComponent(t), { credentials: 'same-origin' });
            const data = await res.json();
            if (data && data.ok && data.slug && !slugEditedManually) {
              slugIn.value = data.slug;
              updateLiveMetricsAndUi();
            }
          } catch {
            // Ignore transient lookup failures
          }
        }, 550);
      }
      markDirty(false);
    });
  }

  slugIn?.addEventListener('input', () => {
    slugEditedManually = true;
    updateLiveMetricsAndUi();
  });

  if (leadP && leadHiddenIn) {
    leadP.addEventListener('input', () => {
      leadHiddenIn.value = (leadP.textContent || '').trim();
      if (summaryCustomIn && !summaryCustomIn.checked && excerptIn) {
        excerptIn.value = leadHiddenIn.value.slice(0, 180);
      }
      markDirty(false);
    });
    leadP.addEventListener('paste', (e) => {
      e.preventDefault();
      const plain = e.clipboardData?.getData('text/plain') || '';
      E.insertFragmentAtSelection(E.sanitizePasteToFragment('', plain, true));
      leadHiddenIn.value = (leadP.textContent || '').trim();
      markDirty(false);
    });
  }

  function syncCoverPreview() {
    const src = (coverImgIn?.value || '').trim();
    if (coverPreviewImg && coverEmptyEl) {
      if (src) {
        const cleanFile = src.replace(/[?#].*$/, '').split('/').pop() || '';
        coverPreviewImg.src = '../assets/projects-images/' + encodeURIComponent(cleanFile);
        coverPreviewImg.alt = coverAltIn?.value || titleIn?.value || '';
        coverPreviewImg.hidden = false;
        coverEmptyEl.hidden = true;
      } else {
        coverPreviewImg.hidden = true;
        coverEmptyEl.hidden = false;
      }
    }
    if (coverCaptionPreview) {
      const cap = (coverCapIn?.value || '').trim();
      coverCaptionPreview.textContent = cap;
      coverCaptionPreview.hidden = !cap;
    }
  }

  [coverImgIn, coverAltIn, coverCapIn].forEach((el) => {
    el?.addEventListener('input', () => {
      syncCoverPreview();
      markDirty(true);
    });
    el?.addEventListener('change', () => {
      syncCoverPreview();
      markDirty(true);
    });
  });

  const coverPopover = qs('#cover-meta-popover');
  qs('#toggle-cover-popover-btn')?.addEventListener('click', () => {
    if (coverPopover) coverPopover.hidden = !coverPopover.hidden;
  });
  qs('#close-cover-popover-btn')?.addEventListener('click', () => {
    if (coverPopover) coverPopover.hidden = true;
  });

  // ===== Media Picker & Quick Upload =====
  const mediaModal = qs('#media-picker-modal');
  const mediaGrid = qs('#media-picker-grid');
  const mediaSearch = qs('#media-picker-search');
  let mediaCallback = null;

  function openMediaPickerForInput(targetInputId, altInputId) {
    mediaCallback = (fn, alt) => {
      const inp = qs('#' + CSS.escape(targetInputId));
      if (inp) {
        inp.value = fn;
        inp.dispatchEvent(new Event('input', { bubbles: true }));
        inp.dispatchEvent(new Event('change', { bubbles: true }));
      }
      if (altInputId && alt) {
        const altInp = qs('#' + CSS.escape(altInputId));
        if (altInp && !altInp.value.trim()) {
          altInp.value = alt;
          altInp.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }
    };
    if (mediaSearch) mediaSearch.value = '';
    qsa('.media-pick-item', mediaGrid).forEach((b) => (b.hidden = false));
    mediaModal?.showModal();
  }

  function openMediaPickerCallback(cb) {
    mediaCallback = cb;
    if (mediaSearch) mediaSearch.value = '';
    qsa('.media-pick-item', mediaGrid).forEach((b) => (b.hidden = false));
    mediaModal?.showModal();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target instanceof Element ? e.target.closest('[data-open-media-picker]') : null;
    if (!btn) return;
    openMediaPickerForInput(
      btn.getAttribute('data-open-media-picker') || '',
      btn.getAttribute('data-alt-target') || ''
    );
  });

  qs('[data-close-media-picker]', mediaModal)?.addEventListener('click', () => mediaModal?.close());

  mediaSearch?.addEventListener('input', () => {
    const q = mediaSearch.value.trim().toLowerCase();
    qsa('.media-pick-item', mediaGrid).forEach((b) => {
      const fn = (b.getAttribute('data-pick-filename') || '').toLowerCase();
      const alt = (b.getAttribute('data-pick-alt') || '').toLowerCase();
      b.hidden = !!q && !fn.includes(q) && !alt.includes(q);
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

  function prependMediaGridItem(fn, alt) {
    if (!mediaGrid || !fn) return;
    const clean = String(fn).replace(/[?#].*$/, '').split(/[\\/]/).pop() || '';
    if (!clean) return;
    if (mediaGrid.querySelector('[data-pick-filename="' + CSS.escape(clean) + '"]')) return;
    const item = document.createElement('button');
    item.type = 'button';
    item.className = 'media-pick-item';
    item.setAttribute('data-pick-filename', clean);
    item.setAttribute('data-pick-alt', alt || '');
    const img = document.createElement('img');
    img.src = '../assets/projects-images/' + encodeURIComponent(clean);
    img.alt = alt || '';
    const sp = document.createElement('span');
    sp.className = 'mono';
    sp.textContent = clean;
    item.append(img, sp);
    mediaGrid.prepend(item);
  }

  const quickUploadBtn = qs('#quick-upload-btn');
  quickUploadBtn?.addEventListener('click', async () => {
    const fileIn = qs('#quick-upload-file');
    const altIn = qs('#quick-upload-alt');
    const errEl = qs('#quick-upload-err');
    if (errEl) errEl.hidden = true;
    const file = fileIn?.files?.[0];
    if (!file) {
      if (errEl) {
        errEl.textContent = 'لطفاً فایل تصویر را انتخاب کنید.';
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
      return;
    }
    quickUploadBtn.disabled = true;
    try {
      const res = await E.uploadImageFile(
        file,
        alt,
        quickUploadBtn.getAttribute('data-upload-url') || form.getAttribute('data-upload-url') || '?p=articles',
        quickUploadBtn.getAttribute('data-csrf') || form.getAttribute('data-csrf') || '',
        slugIn?.value || 'article'
      );
      if (res && res.ok && res.filename) {
        prependMediaGridItem(res.filename, alt);
        if (typeof mediaCallback === 'function') mediaCallback(res.filename, alt);
        mediaModal?.close();
      } else if (errEl) {
        errEl.textContent = (res && res.error) || 'آپلود ناموفق بود.';
        errEl.hidden = false;
      }
    } catch {
      if (errEl) {
        errEl.textContent = 'خطا در ارتباط با سرور.';
        errEl.hidden = false;
      }
    } finally {
      quickUploadBtn.disabled = false;
    }
  });

  // ===== Rich Editable Helper for Block Nodes =====
  function bindRichEl(el, getRunsFn, getTextFn, setRunsAndTextFn, options) {
    const opts = options || {};
    el.contentEditable = 'true';
    el.setAttribute('data-ndt-rich', '1');
    if (opts.placeholder) el.setAttribute('data-placeholder', opts.placeholder);
    E.runsToDom(el, getRunsFn(), getTextFn());

    el.addEventListener('input', () => {
      const rawPlain = el.textContent || '';
      if (typeof opts.onMarkdownCheck === 'function' && opts.onMarkdownCheck(rawPlain, el)) {
        return;
      }
      if (typeof opts.onSlashCheck === 'function' && opts.onSlashCheck(rawPlain, el)) {
        return;
      }
      const runs = E.domToRuns(el);
      const text = E.runsToPlainText(runs);
      setRunsAndTextFn(runs, text);
      markDirty(false);
    });

    el.addEventListener('paste', (e) => {
      e.preventDefault();
      const html = e.clipboardData?.getData('text/html') || '';
      const plain = e.clipboardData?.getData('text/plain') || '';
      E.insertFragmentAtSelection(E.sanitizePasteToFragment(html, plain, false));
      const runs = E.domToRuns(el);
      setRunsAndTextFn(runs, E.runsToPlainText(runs));
      markDirty(false);
    });

    if (typeof opts.onKeyDown === 'function') {
      el.addEventListener('keydown', (e) => opts.onKeyDown(e, el));
    }
  }

  // ===== Markdown & Slash Triggers =====
  function handleMarkdownShortcut(idx, rawText) {
    const shortcuts = [
      { prefix: '## ', type: 'h2' },
      { prefix: '### ', type: 'h3' },
      { prefix: '#### ', type: 'h4' },
      { prefix: '- ', type: 'bullet_list' },
      { prefix: '* ', type: 'bullet_list' },
      { prefix: '1. ', type: 'ordered_list' },
      { prefix: '[] ', type: 'checklist' },
      { prefix: '[ ] ', type: 'checklist' },
      { prefix: '> ', type: 'quote' },
    ];
    for (const sc of shortcuts) {
      if (rawText.startsWith(sc.prefix)) {
        const rest = rawText.slice(sc.prefix.length).trim();
        convertBlockType(idx, sc.type, rest);
        return true;
      }
    }
    if (rawText.trim() === '---') {
      convertBlockType(idx, 'divider', '');
      return true;
    }
    return false;
  }

  function convertBlockType(idx, newType, overrideText) {
    const old = blocks[idx];
    if (!old) return;
    const oldPlain =
      overrideText !== undefined
        ? overrideText
        : (old.runs && old.runs.length ? E.runsToPlainText(old.runs) : String(old.text || ''));
    const next = cloneBlockDefaults(newType);
    next.id = old.id || next.id;
    if (old.props) next.props = old.props;

    if (['paragraph', 'lead_intro', 'h2', 'h3', 'h4', 'quote'].includes(newType)) {
      next.text = oldPlain;
      next.runs = oldPlain ? [{ v: oldPlain }] : [];
    } else if (newType === 'bullet_list' || newType === 'ordered_list') {
      next.items = [{ text: oldPlain, runs: oldPlain ? [{ v: oldPlain }] : [] }];
    } else if (newType === 'checklist') {
      next.items = [{ text: oldPlain, runs: oldPlain ? [{ v: oldPlain }] : [], checked: false }];
    } else if (newType === 'callout') {
      next.text = oldPlain;
      next.runs = oldPlain ? [{ v: oldPlain }] : [];
    }
    blocks[idx] = next;
    selectedBlockIdx = idx;
    renderCanvas(idx);
    renderInspector();
    markDirty(false);
  }

  // ===== Slash Command Menu =====
  const slashMenu = qs('#slash-command-menu');
  const slashSearch = qs('#slash-search-input');
  const slashList = qs('#slash-items-list');
  let slashInsertIdx = -1;
  let slashReplaceMode = false;
  let slashActivePos = 0;

  function populateSlashItems(filterStr) {
    if (!slashList) return;
    const q = (filterStr || '').trim().toLowerCase();
    const filtered = blockSchemas.filter((s) => {
      if (!q) return true;
      const hay = [s.label, s.type, s.category, s.description, ...(s.keywords || [])].join(' ').toLowerCase();
      return hay.includes(q);
    });
    slashList.replaceChildren();
    if (!filtered.length) {
      const empty = document.createElement('div');
      empty.className = 'text-sm text-muted p-sm';
      empty.textContent = 'بلوکی یافت نشد';
      slashList.appendChild(empty);
      return;
    }

    let lastCat = '';
    let itemIdx = 0;
    filtered.forEach((s) => {
      if (s.category && s.category !== lastCat) {
        lastCat = s.category;
        const hd = document.createElement('div');
        hd.className = 'ndt-slash-cat';
        hd.textContent = lastCat;
        slashList.appendChild(hd);
      }
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ndt-slash-opt' + (itemIdx === slashActivePos ? ' is-focused' : '');
      btn.setAttribute('data-slash-type', s.type);

      const title = document.createElement('strong');
      title.textContent = s.label;
      const desc = document.createElement('span');
      desc.className = 'text-sm text-muted';
      desc.textContent = s.description || '';
      btn.append(title, desc);
      slashList.appendChild(btn);
      itemIdx++;
    });
  }

  function openSlashMenu(anchorEl, targetIdx, replaceCurrent) {
    if (!slashMenu) return;
    slashInsertIdx = targetIdx;
    slashReplaceMode = !!replaceCurrent;
    slashActivePos = 0;
    if (slashSearch) slashSearch.value = '';
    populateSlashItems('');
    slashMenu.hidden = false;

    const rect = anchorEl ? anchorEl.getBoundingClientRect() : { bottom: 180, left: window.innerWidth / 2 };
    const w = 310;
    const top = Math.min(window.innerHeight - 360, Math.max(56, rect.bottom + 6));
    const left = Math.min(window.innerWidth - w - 12, Math.max(12, rect.left));
    slashMenu.style.top = Math.round(top) + 'px';
    slashMenu.style.left = Math.round(left) + 'px';
    slashSearch?.focus({ preventScroll: true });
  }

  function closeSlashMenu() {
    if (slashMenu) slashMenu.hidden = true;
  }

  function pickSlashType(type) {
    closeSlashMenu();
    if (slashReplaceMode && slashInsertIdx >= 0 && slashInsertIdx < blocks.length) {
      convertBlockType(slashInsertIdx, type, '');
    } else {
      const insertAt = slashInsertIdx >= 0 ? slashInsertIdx : blocks.length;
      const nb = cloneBlockDefaults(type);
      blocks.splice(insertAt, 0, nb);
      selectedBlockIdx = insertAt;
      renderCanvas(insertAt);
      renderInspector();
      markDirty(false);
    }
  }

  slashSearch?.addEventListener('input', () => {
    slashActivePos = 0;
    populateSlashItems(slashSearch.value);
  });

  slashSearch?.addEventListener('keydown', (e) => {
    const opts = qsa('[data-slash-type]', slashList);
    if (!opts.length) {
      if (e.key === 'Escape') closeSlashMenu();
      return;
    }
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      slashActivePos = (slashActivePos + 1) % opts.length;
      opts.forEach((o, i) => o.classList.toggle('is-focused', i === slashActivePos));
      opts[slashActivePos]?.scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      slashActivePos = (slashActivePos - 1 + opts.length) % opts.length;
      opts.forEach((o, i) => o.classList.toggle('is-focused', i === slashActivePos));
      opts[slashActivePos]?.scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const chosen = opts[slashActivePos] || opts[0];
      if (chosen) pickSlashType(chosen.getAttribute('data-slash-type'));
    } else if (e.key === 'Escape') {
      closeSlashMenu();
    }
  });

  slashList?.addEventListener('click', (e) => {
    const btn = e.target instanceof Element ? e.target.closest('[data-slash-type]') : null;
    if (!btn) return;
    pickSlashType(btn.getAttribute('data-slash-type'));
  });

  qs('#canvas-open-slash-btn')?.addEventListener('click', (e) => {
    openSlashMenu(e.currentTarget, blocks.length, false);
  });

  document.addEventListener('click', (e) => {
    if (slashMenu && !slashMenu.hidden) {
      const inside = slashMenu.contains(e.target) || (e.target instanceof Element && e.target.closest('#canvas-open-slash-btn, [data-blk-add]'));
      if (!inside) closeSlashMenu();
    }
    if (activeMenuIdx !== -1 && !(e.target instanceof Element && e.target.closest('.ndt-blk-kebab-wrap'))) {
      activeMenuIdx = -1;
      qsa('.ndt-blk-menu').forEach((m) => (m.hidden = true));
    }
  });

  // ===== Block Renderer on Visual Canvas =====
  function renderBlockBody(b, idx, secNumberForH2) {
    const wrap = document.createElement('div');
    wrap.className = 'ndt-blk-content';
    const type = b.type || 'paragraph';

    if (type === 'paragraph' || type === 'lead_intro') {
      const p = document.createElement('p');
      if (type === 'lead_intro' || b.lead_intro) p.className = 'article-prose-intro';
      bindRichEl(
        p,
        () => b.runs || [],
        () => b.text || '',
        (runs, text) => {
          b.runs = runs;
          b.text = text;
        },
        {
          placeholder: type === 'lead_intro' ? 'پاراگراف آغازین درشت...' : 'اینجا بنویسید (برای لیست بلوک‌ها / بزنید)...',
          onMarkdownCheck: (raw) => handleMarkdownShortcut(idx, raw),
          onSlashCheck: (raw, el) => {
            if (raw === '/') {
              b.text = '';
              b.runs = [];
              el.textContent = '';
              openSlashMenu(el, idx, true);
              return true;
            }
            return false;
          },
          onKeyDown: (e, el) => {
            if (e.key === 'Enter' && !e.shiftKey) {
              e.preventDefault();
              const nb = cloneBlockDefaults('paragraph');
              blocks.splice(idx + 1, 0, nb);
              selectedBlockIdx = idx + 1;
              renderCanvas(idx + 1);
              markDirty(false);
            } else if (e.key === 'Backspace' && !(el.textContent || '').trim() && blocks.length > 1) {
              e.preventDefault();
              blocks.splice(idx, 1);
              selectedBlockIdx = Math.max(0, idx - 1);
              renderCanvas(selectedBlockIdx);
              markDirty(false);
            }
          },
        }
      );
      wrap.appendChild(p);
      return wrap;
    }

    if (type === 'h2' || type === 'h3' || type === 'h4') {
      const h = document.createElement(type);
      if (type === 'h4') h.className = 'article-h4';
      if (type === 'h2' && (!autoNumIn || autoNumIn.checked)) {
        const prefix = document.createElement('span');
        prefix.className = 'ndt-h2-num-badge';
        prefix.textContent = E.toFaDigits(String(secNumberForH2).padStart(2, '0')) + '.';
        wrap.classList.add('ndt-blk-h2-row');
        wrap.appendChild(prefix);
      }
      bindRichEl(
        h,
        () => b.runs || [],
        () => b.text || '',
        (runs, text) => {
          b.runs = runs;
          b.text = text;
        },
        {
          placeholder: type === 'h2' ? 'عنوان بخش اصلی (H2)...' : type === 'h3' ? 'زیرتیتر (H3)...' : 'تیتر فرعی (H4)...',
          onKeyDown: (e, el) => {
            if (e.key === 'Enter' && !e.shiftKey) {
              e.preventDefault();
              const nb = cloneBlockDefaults('paragraph');
              blocks.splice(idx + 1, 0, nb);
              selectedBlockIdx = idx + 1;
              renderCanvas(idx + 1);
              markDirty(false);
            } else if (e.key === 'Backspace' && !(el.textContent || '').trim() && blocks.length > 1) {
              e.preventDefault();
              blocks.splice(idx, 1);
              selectedBlockIdx = Math.max(0, idx - 1);
              renderCanvas(selectedBlockIdx);
              markDirty(false);
            }
          },
        }
      );
      wrap.appendChild(h);
      return wrap;
    }

    if (type === 'bullet_list' || type === 'ordered_list' || type === 'checklist') {
      if (!Array.isArray(b.items) || !b.items.length) {
        b.items = [type === 'checklist' ? { text: '', runs: [], checked: true } : { text: '', runs: [] }];
      }
      const listEl = document.createElement(type === 'ordered_list' ? 'ol' : 'ul');
      listEl.className =
        type === 'checklist'
          ? 'article-checklist'
          : type === 'ordered_list'
            ? 'article-list article-list--ordered'
            : 'article-list article-list--bullet';

      b.items.forEach((it, itemIdx) => {
        const obj = typeof it === 'object' && it ? it : { text: String(it || ''), runs: E.markdownToRuns(String(it || '')) };
        b.items[itemIdx] = obj;
        const li = document.createElement('li');
        if (type === 'checklist') {
          li.className = 'article-checklist-item' + (obj.checked ? ' is-checked' : '');
          const chk = document.createElement('input');
          chk.type = 'checkbox';
          chk.checked = !!obj.checked;
          chk.className = 'ndt-check-toggle';
          chk.addEventListener('change', () => {
            obj.checked = chk.checked;
            li.classList.toggle('is-checked', chk.checked);
            markDirty(false);
          });
          li.appendChild(chk);
        }
        const span = document.createElement('span');
        span.className = 'ndt-list-item-editable';
        bindRichEl(
          span,
          () => obj.runs || [],
          () => obj.text || '',
          (runs, text) => {
            obj.runs = runs;
            obj.text = text;
          },
          {
            placeholder: 'مورد جدید...',
            onKeyDown: (e, el) => {
              if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                const fresh = type === 'checklist' ? { text: '', runs: [], checked: true } : { text: '', runs: [] };
                b.items.splice(itemIdx + 1, 0, fresh);
                renderCanvas();
                const nextLis = qsa('.ndt-list-item-editable', canvas.children[idx]);
                nextLis[itemIdx + 1]?.focus();
                markDirty(false);
              } else if (e.key === 'Backspace' && !(el.textContent || '').trim() && b.items.length > 1) {
                e.preventDefault();
                b.items.splice(itemIdx, 1);
                renderCanvas();
                const prevLis = qsa('.ndt-list-item-editable', canvas.children[idx]);
                prevLis[Math.max(0, itemIdx - 1)]?.focus();
                markDirty(false);
              }
            },
          }
        );
        li.appendChild(span);
        listEl.appendChild(li);
      });
      wrap.appendChild(listEl);
      return wrap;
    }

    if (type === 'quote') {
      const bq = document.createElement('blockquote');
      bq.className = 'article-quote';
      const p = document.createElement('p');
      bindRichEl(
        p,
        () => b.runs || [],
        () => b.text || '',
        (runs, text) => {
          b.runs = runs;
          b.text = text;
        },
        { placeholder: 'متن نقل‌قول تخصصی...' }
      );
      const cite = document.createElement('input');
      cite.type = 'text';
      cite.className = 'ndt-inline-subtle-input';
      cite.value = b.cite || '';
      cite.placeholder = '— نام منبع یا کارشناس (اختیاری)';
      cite.addEventListener('input', () => {
        b.cite = cite.value;
        markDirty(true);
      });
      bq.append(p, cite);
      wrap.appendChild(bq);
      return wrap;
    }

    if (type === 'callout') {
      const tone = b.tone || 'info';
      const box = document.createElement('aside');
      box.className = 'article-aside-note article-callout--' + tone;
      const tIn = document.createElement('input');
      tIn.type = 'text';
      tIn.className = 'ndt-inline-heading-input';
      tIn.value = b.title || '';
      tIn.placeholder = 'عنوان باکس نکته / هشدار...';
      tIn.addEventListener('input', () => {
        b.title = tIn.value;
        markDirty(true);
      });
      const p = document.createElement('p');
      bindRichEl(
        p,
        () => b.runs || [],
        () => b.text || '',
        (runs, text) => {
          b.runs = runs;
          b.text = text;
        },
        { placeholder: 'توضیح کادر نکته یا هشدار...' }
      );
      box.append(tIn, p);
      wrap.appendChild(box);
      return wrap;
    }

    if (type === 'image') {
      const fig = document.createElement('figure');
      fig.className = 'article-inline-figure';
      const frame = document.createElement('div');
      frame.className = 'article-inline-figure-frame ndt-cover-frame-wrap';
      if (b.src) {
        const cleanSrc = String(b.src).replace(/[?#].*$/, '').split('/').pop() || '';
        const img = document.createElement('img');
        img.src = '../assets/projects-images/' + encodeURIComponent(cleanSrc);
        img.alt = b.alt || '';
        frame.appendChild(img);
      } else {
        const empty = document.createElement('div');
        empty.className = 'ndt-cover-empty';
        empty.textContent = 'برای انتخاب یا آپلود تصویر کلیک کنید';
        frame.appendChild(empty);
      }
      const actions = document.createElement('div');
      actions.className = 'ndt-cover-overlay-actions';
      const pickBtn = document.createElement('button');
      pickBtn.type = 'button';
      pickBtn.className = 'btn btn--sm btn--secondary';
      pickBtn.textContent = b.src ? 'تغییر تصویر' : 'انتخاب / آپلود تصویر';
      pickBtn.addEventListener('click', () => {
        openMediaPickerCallback((fn, alt) => {
          b.src = fn;
          if (!b.alt && alt) b.alt = alt;
          renderCanvas();
          markDirty(false);
        });
      });
      actions.appendChild(pickBtn);
      frame.appendChild(actions);

      const metaGrid = document.createElement('div');
      metaGrid.className = 'ndt-block-inline-fields';
      const altIn = document.createElement('input');
      altIn.type = 'text';
      altIn.className = 'input';
      altIn.value = b.alt || '';
      altIn.placeholder = 'متن جایگزین (Alt) تصویر برای سئو *';
      altIn.addEventListener('input', () => {
        b.alt = altIn.value;
        markDirty(true);
      });
      const capEl = document.createElement('figcaption');
      capEl.className = 'article-figcaption ndt-inline-editable';
      bindRichEl(
        capEl,
        () => b.caption_runs || [],
        () => b.caption || '',
        (runs, text) => {
          b.caption_runs = runs;
          b.caption = text;
        },
        { placeholder: 'زیرنویس تصویر (اختیاری)...' }
      );
      metaGrid.append(altIn);
      fig.append(frame, capEl, metaGrid);
      wrap.appendChild(fig);
      return wrap;
    }

    if (type === 'gallery') {
      const items = Array.isArray(b.items) ? b.items : [];
      b.items = items;
      const cols = Number(b.columns || 2) === 3 ? 3 : 2;
      const gal = document.createElement('div');
      gal.className = 'article-gallery article-gallery--' + cols;
      items.forEach((it, gi) => {
        const card = document.createElement('div');
        card.className = 'ndt-gallery-edit-item';
        if (it.src) {
          const cleanItemSrc = String(it.src).replace(/[?#].*$/, '').split('/').pop() || '';
          const img = document.createElement('img');
          img.src = '../assets/projects-images/' + encodeURIComponent(cleanItemSrc);
          img.alt = it.alt || '';
          card.appendChild(img);
        }
        const alt = document.createElement('input');
        alt.type = 'text';
        alt.className = 'input';
        alt.value = it.alt || '';
        alt.placeholder = 'متن Alt';
        alt.addEventListener('input', () => {
          it.alt = alt.value;
          markDirty(true);
        });
        const cap = document.createElement('input');
        cap.type = 'text';
        cap.className = 'input';
        cap.value = it.caption || '';
        cap.placeholder = 'توضیح کوتاه';
        cap.addEventListener('input', () => {
          it.caption = cap.value;
          markDirty(true);
        });
        const del = document.createElement('button');
        del.type = 'button';
        del.className = 'btn btn--sm btn--danger';
        del.textContent = 'حذف';
        del.addEventListener('click', () => {
          items.splice(gi, 1);
          renderCanvas();
          markDirty(false);
        });
        card.append(alt, cap, del);
        gal.appendChild(card);
      });
      const addBtn = document.createElement('button');
      addBtn.type = 'button';
      addBtn.className = 'btn btn--sm btn--secondary';
      addBtn.textContent = '+ افزودن تصویر به گالری';
      addBtn.addEventListener('click', () => {
        openMediaPickerCallback((fn, alt) => {
          items.push({ src: fn, alt: alt || '', caption: '' });
          renderCanvas();
          markDirty(false);
        });
      });
      wrap.append(gal, addBtn);
      return wrap;
    }

    if (type === 'video') {
      const box = document.createElement('div');
      box.className = 'ndt-structured-card';
      const uIn = document.createElement('input');
      uIn.type = 'url';
      uIn.dir = 'ltr';
      uIn.className = 'input mono';
      uIn.value = b.url || '';
      uIn.placeholder = 'نشانی صفحهٔ ویدیو در آپارات یا یوتیوب...';
      uIn.addEventListener('input', () => {
        b.url = uIn.value;
        markDirty(true);
      });
      const capIn = document.createElement('input');
      capIn.type = 'text';
      capIn.className = 'input';
      capIn.value = b.caption || '';
      capIn.placeholder = 'عنوان یا توضیح ویدیو';
      capIn.addEventListener('input', () => {
        b.caption = capIn.value;
        markDirty(true);
      });
      box.append(uIn, capIn);
      wrap.appendChild(box);
      return wrap;
    }

    if (type === 'table') {
      if (!Array.isArray(b.headers) || !b.headers.length) b.headers = ['ستون ۱', 'ستون ۲'];
      if (!Array.isArray(b.rows) || !b.rows.length) b.rows = [['', '']];
      const tblWrap = document.createElement('div');
      tblWrap.className = 'article-table-wrap';
      const tbl = document.createElement('table');
      tbl.className = 'article-table' + (b.striped !== false ? ' article-table--striped' : '') + (b.compact ? ' article-table--compact' : '');
      const thead = document.createElement('thead');
      const htr = document.createElement('tr');
      b.headers.forEach((hVal, ci) => {
        const th = document.createElement('th');
        const inp = document.createElement('input');
        inp.type = 'text';
        inp.className = 'ndt-table-cell-input';
        inp.value = hVal || '';
        inp.placeholder = 'سربرگ...';
        inp.addEventListener('input', () => {
          b.headers[ci] = inp.value;
          markDirty(true);
        });
        th.appendChild(inp);
        htr.appendChild(th);
      });
      thead.appendChild(htr);

      const tbody = document.createElement('tbody');
      b.rows.forEach((r, ri) => {
        const tr = document.createElement('tr');
        for (let ci = 0; ci < b.headers.length; ci++) {
          const td = document.createElement(ci === 0 ? 'th' : 'td');
          const inp = document.createElement('input');
          inp.type = 'text';
          inp.className = 'ndt-table-cell-input';
          inp.value = r[ci] || '';
          inp.placeholder = 'مقدار...';
          inp.addEventListener('input', () => {
            r[ci] = inp.value;
            markDirty(true);
          });
          td.appendChild(inp);
          tr.appendChild(td);
        }
        const actTd = document.createElement('td');
        const rmRow = document.createElement('button');
        rmRow.type = 'button';
        rmRow.className = 'btn btn--sm btn--danger';
        rmRow.textContent = '×';
        rmRow.addEventListener('click', () => {
          if (b.rows.length > 1) {
            b.rows.splice(ri, 1);
            renderCanvas();
            markDirty(false);
          }
        });
        actTd.appendChild(rmRow);
        tr.appendChild(actTd);
        tbody.appendChild(tr);
      });
      tbl.append(thead, tbody);
      tblWrap.appendChild(tbl);

      const controls = document.createElement('div');
      controls.className = 'row-actions mt-xs';
      const addRowBtn = document.createElement('button');
      addRowBtn.type = 'button';
      addRowBtn.className = 'btn btn--sm btn--secondary';
      addRowBtn.textContent = '+ سطر';
      addRowBtn.addEventListener('click', () => {
        b.rows.push(b.headers.map(() => ''));
        renderCanvas();
        markDirty(false);
      });
      const addColBtn = document.createElement('button');
      addColBtn.type = 'button';
      addColBtn.className = 'btn btn--sm btn--secondary';
      addColBtn.textContent = '+ ستون';
      addColBtn.addEventListener('click', () => {
        b.headers.push('ستون جدید');
        b.rows.forEach((r) => r.push(''));
        renderCanvas();
        markDirty(false);
      });
      const rmColBtn = document.createElement('button');
      rmColBtn.type = 'button';
      rmColBtn.className = 'btn btn--sm btn--secondary';
      rmColBtn.textContent = '- ستون';
      rmColBtn.addEventListener('click', () => {
        if (b.headers.length > 1) {
          b.headers.pop();
          b.rows.forEach((r) => r.pop());
          renderCanvas();
          markDirty(false);
        }
      });
      controls.append(addRowBtn, addColBtn, rmColBtn);
      wrap.append(tblWrap, controls);
      return wrap;
    }

    if (type === 'faq') {
      if (!Array.isArray(b.items) || !b.items.length) b.items = [{ q: '', a: '', a_runs: [] }];
      const box = document.createElement('div');
      box.className = 'article-faq';
      b.items.forEach((it, fi) => {
        const card = document.createElement('div');
        card.className = 'article-faq-item ndt-faq-edit-item';
        const qIn = document.createElement('input');
        qIn.type = 'text';
        qIn.className = 'ndt-inline-heading-input';
        qIn.value = it.q || '';
        qIn.placeholder = 'سوال متداول...';
        qIn.addEventListener('input', () => {
          it.q = qIn.value;
          markDirty(true);
        });
        const aP = document.createElement('p');
        aP.className = 'ndt-inline-editable';
        bindRichEl(
          aP,
          () => it.a_runs || [],
          () => it.a || '',
          (runs, text) => {
            it.a_runs = runs;
            it.a = text;
          },
          { placeholder: 'پاسخ دقیق و شفاف به سوال...' }
        );
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn--sm btn--danger';
        delBtn.textContent = 'حذف سوال';
        delBtn.addEventListener('click', () => {
          if (b.items.length > 1) {
            b.items.splice(fi, 1);
            renderCanvas();
            markDirty(false);
          }
        });
        card.append(qIn, aP, delBtn);
        box.appendChild(card);
      });
      const addFaq = document.createElement('button');
      addFaq.type = 'button';
      addFaq.className = 'btn btn--sm btn--secondary';
      addFaq.textContent = '+ افزودن پرسش جدید';
      addFaq.addEventListener('click', () => {
        b.items.push({ q: '', a: '', a_runs: [] });
        renderCanvas();
        markDirty(false);
      });
      wrap.append(box, addFaq);
      return wrap;
    }

    if (type === 'steps') {
      if (!Array.isArray(b.items) || !b.items.length) b.items = [{ title: '', text: '', runs: [] }];
      const ol = document.createElement('ol');
      ol.className = 'article-steps';
      b.items.forEach((it, si) => {
        const li = document.createElement('li');
        li.className = 'article-step-item';
        const num = document.createElement('span');
        num.className = 'article-step-num';
        num.textContent = E.toFaDigits(String(si + 1).padStart(2, '0'));
        const body = document.createElement('div');
        body.className = 'article-step-body';
        const tIn = document.createElement('input');
        tIn.type = 'text';
        tIn.className = 'ndt-inline-heading-input';
        tIn.value = it.title || '';
        tIn.placeholder = 'عنوان گام...';
        tIn.addEventListener('input', () => {
          it.title = tIn.value;
          markDirty(true);
        });
        const p = document.createElement('p');
        bindRichEl(
          p,
          () => it.runs || [],
          () => it.text || '',
          (runs, text) => {
            it.runs = runs;
            it.text = text;
          },
          { placeholder: 'توضیح این مرحله...' }
        );
        body.append(tIn, p);
        if (b.items.length > 1) {
          const rm = document.createElement('button');
          rm.type = 'button';
          rm.className = 'btn btn--sm btn--secondary';
          rm.textContent = '×';
          rm.addEventListener('click', () => {
            b.items.splice(si, 1);
            renderCanvas();
            markDirty(false);
          });
          body.appendChild(rm);
        }
        li.append(num, body);
        ol.appendChild(li);
      });
      const addStep = document.createElement('button');
      addStep.type = 'button';
      addStep.className = 'btn btn--sm btn--secondary';
      addStep.textContent = '+ افزودن مرحله';
      addStep.addEventListener('click', () => {
        b.items.push({ title: '', text: '', runs: [] });
        renderCanvas();
        markDirty(false);
      });
      wrap.append(ol, addStep);
      return wrap;
    }

    if (type === 'pros_cons') {
      if (!Array.isArray(b.pros) || !b.pros.length) b.pros = [''];
      if (!Array.isArray(b.cons) || !b.cons.length) b.cons = [''];
      const grid = document.createElement('div');
      grid.className = 'article-pros-cons';
      [
        { key: 'pros', titleKey: 'pros_title', defTitle: 'نقاط قوت و مزایا', cls: 'article-pc-col--pros' },
        { key: 'cons', titleKey: 'cons_title', defTitle: 'محدودیت‌ها و نکات احتیاطی', cls: 'article-pc-col--cons' },
      ].forEach((side) => {
        const col = document.createElement('div');
        col.className = 'article-pc-col ' + side.cls;
        const tIn = document.createElement('input');
        tIn.type = 'text';
        tIn.className = 'ndt-inline-heading-input';
        tIn.value = b[side.titleKey] || side.defTitle;
        tIn.addEventListener('input', () => {
          b[side.titleKey] = tIn.value;
          markDirty(true);
        });
        col.appendChild(tIn);
        b[side.key].forEach((itemStr, pi) => {
          const row = document.createElement('div');
          row.className = 'media-input-row mb-xs';
          const inp = document.createElement('input');
          inp.type = 'text';
          inp.className = 'input';
          inp.value = itemStr || '';
          inp.placeholder = 'نکته...';
          inp.addEventListener('input', () => {
            b[side.key][pi] = inp.value;
            markDirty(true);
          });
          row.appendChild(inp);
          if (b[side.key].length > 1) {
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn btn--sm btn--secondary';
            rm.textContent = '×';
            rm.addEventListener('click', () => {
              b[side.key].splice(pi, 1);
              renderCanvas();
              markDirty(false);
            });
            row.appendChild(rm);
          }
          col.appendChild(row);
        });
        const addBtn = document.createElement('button');
        addBtn.type = 'button';
        addBtn.className = 'btn btn--sm btn--secondary';
        addBtn.textContent = '+ افزودن مورد';
        addBtn.addEventListener('click', () => {
          b[side.key].push('');
          renderCanvas();
          markDirty(false);
        });
        col.appendChild(addBtn);
        grid.appendChild(col);
      });
      wrap.appendChild(grid);
      return wrap;
    }

    if (type === 'stats') {
      if (!Array.isArray(b.items) || !b.items.length) b.items = [{ value: '', label: '', note: '' }];
      const row = document.createElement('div');
      row.className = 'article-stats';
      b.items.forEach((it, si) => {
        const card = document.createElement('div');
        card.className = 'article-stat-card';
        const val = document.createElement('input');
        val.type = 'text';
        val.className = 'input';
        val.value = it.value || '';
        val.placeholder = 'عدد / شاخص (مثلاً ۲۴ ولت)';
        val.addEventListener('input', () => {
          it.value = val.value;
          markDirty(true);
        });
        const lbl = document.createElement('input');
        lbl.type = 'text';
        lbl.className = 'input';
        lbl.value = it.label || '';
        lbl.placeholder = 'برچسب (مثلاً ولتاژ کاری)';
        lbl.addEventListener('input', () => {
          it.label = lbl.value;
          markDirty(true);
        });
        const note = document.createElement('input');
        note.type = 'text';
        note.className = 'input';
        note.value = it.note || '';
        note.placeholder = 'توضیح کوتاه (اختیاری)';
        note.addEventListener('input', () => {
          it.note = note.value;
          markDirty(true);
        });
        card.append(val, lbl, note);
        if (b.items.length > 1) {
          const rm = document.createElement('button');
          rm.type = 'button';
          rm.className = 'btn btn--sm btn--danger';
          rm.textContent = 'حذف';
          rm.addEventListener('click', () => {
            b.items.splice(si, 1);
            renderCanvas();
            markDirty(false);
          });
          card.appendChild(rm);
        }
        row.appendChild(card);
      });
      const addStat = document.createElement('button');
      addStat.type = 'button';
      addStat.className = 'btn btn--sm btn--secondary mt-xs';
      addStat.textContent = '+ افزودن کارت شاخص';
      addStat.addEventListener('click', () => {
        b.items.push({ value: '', label: '', note: '' });
        renderCanvas();
        markDirty(false);
      });
      wrap.append(row, addStat);
      return wrap;
    }

    if (type === 'cta') {
      if (!Array.isArray(b.buttons)) b.buttons = [{ label: 'درخواست مشاوره', href: '/contact', variant: 'primary' }];
      const box = document.createElement('div');
      box.className = 'article-inline-cta';
      const tIn = document.createElement('input');
      tIn.type = 'text';
      tIn.className = 'ndt-inline-heading-input';
      tIn.value = b.title || '';
      tIn.placeholder = 'تیتر باکس فراخوان (CTA)...';
      tIn.addEventListener('input', () => {
        b.title = tIn.value;
        markDirty(true);
      });
      const p = document.createElement('p');
      bindRichEl(
        p,
        () => b.runs || [],
        () => b.text || '',
        (runs, text) => {
          b.runs = runs;
          b.text = text;
        },
        { placeholder: 'توضیح کوتاه برای تشویق مخاطب...' }
      );
      const btnsList = document.createElement('div');
      btnsList.className = 'stack-xs mt-xs';
      b.buttons.forEach((btnObj, bi) => {
        const r = document.createElement('div');
        r.className = 'ndt-cta-btn-row';
        const lIn = document.createElement('input');
        lIn.type = 'text';
        lIn.className = 'input';
        lIn.value = btnObj.label || '';
        lIn.placeholder = 'متن دکمه';
        lIn.addEventListener('input', () => {
          btnObj.label = lIn.value;
          markDirty(true);
        });
        const hIn = document.createElement('input');
        hIn.type = 'text';
        hIn.dir = 'ltr';
        hIn.className = 'input mono';
        hIn.value = btnObj.href || '';
        hIn.placeholder = '/contact';
        hIn.addEventListener('input', () => {
          btnObj.href = hIn.value;
          markDirty(true);
        });
        const pickLinkBtn = document.createElement('button');
        pickLinkBtn.type = 'button';
        pickLinkBtn.className = 'btn btn--sm btn--secondary';
        pickLinkBtn.textContent = 'انتخاب لینک';
        pickLinkBtn.addEventListener('click', () => {
          linkModal?.open({
            text: btnObj.label || '',
            href: btnObj.href || '',
            target: btnObj.target || '',
            nofollow: !!btnObj.nofollow,
            apply(res) {
              if (res && res.href) {
                btnObj.href = res.href;
                if (res.label) btnObj.label = res.label;
                btnObj.target = res.target || '';
                btnObj.nofollow = !!res.nofollow;
                renderCanvas();
                markDirty(false);
              }
            },
          });
        });
        const vSel = document.createElement('select');
        vSel.className = 'select';
        [['primary', 'دکمه اصلی'], ['secondary', 'دکمه فرعی']].forEach(([val, lbl]) => {
          const o = document.createElement('option');
          o.value = val;
          o.textContent = lbl;
          if ((btnObj.variant || 'primary') === val) o.selected = true;
          vSel.appendChild(o);
        });
        vSel.addEventListener('change', () => {
          btnObj.variant = vSel.value;
          markDirty(false);
        });
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'btn btn--sm btn--danger';
        rm.textContent = '×';
        rm.addEventListener('click', () => {
          b.buttons.splice(bi, 1);
          renderCanvas();
          markDirty(false);
        });
        r.append(lIn, hIn, pickLinkBtn, vSel, rm);
        btnsList.appendChild(r);
      });
      const addB = document.createElement('button');
      addB.type = 'button';
      addB.className = 'btn btn--sm btn--secondary mt-xs';
      addB.textContent = '+ افزودن دکمه';
      addB.addEventListener('click', () => {
        b.buttons.push({ label: 'تماس با ما', href: '/contact', variant: 'secondary' });
        renderCanvas();
        markDirty(false);
      });
      box.append(tIn, p, btnsList, addB);
      wrap.appendChild(box);
      return wrap;
    }

    if (type === 'product_card') {
      const card = document.createElement('aside');
      card.className = 'article-product-card ndt-structured-card';
      const sel = document.createElement('select');
      sel.className = 'select';
      const emptyOpt = document.createElement('option');
      emptyOpt.value = '';
      emptyOpt.textContent = '— یک محصول را برای نمایش انتخاب کنید —';
      sel.appendChild(emptyOpt);
      productsMeta.forEach((pm) => {
        const o = document.createElement('option');
        o.value = pm.slug;
        o.textContent = pm.title;
        if (b.product_slug === pm.slug) o.selected = true;
        sel.appendChild(o);
      });
      sel.addEventListener('change', () => {
        b.product_slug = sel.value;
        renderCanvas();
        markDirty(false);
      });
      const noteIn = document.createElement('input');
      noteIn.type = 'text';
      noteIn.className = 'input';
      noteIn.value = b.custom_note || '';
      noteIn.placeholder = 'توضیح سفارشی روی کارت محصول (اختیاری)...';
      noteIn.addEventListener('input', () => {
        b.custom_note = noteIn.value;
        markDirty(true);
      });
      card.append(sel, noteIn);
      wrap.appendChild(card);
      return wrap;
    }

    if (type === 'related_articles') {
      if (!Array.isArray(b.slugs)) b.slugs = [];
      const box = document.createElement('aside');
      box.className = 'article-inline-related';
      const hIn = document.createElement('input');
      hIn.type = 'text';
      hIn.className = 'ndt-inline-heading-input';
      hIn.value = b.heading || 'همچنین بخوانید';
      hIn.addEventListener('input', () => {
        b.heading = hIn.value;
        markDirty(true);
      });
      const list = document.createElement('div');
      list.className = 'ndt-rel-check-grid';
      articlesMeta.forEach((am) => {
        const lbl = document.createElement('label');
        lbl.className = 'checkbox-row';
        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = b.slugs.includes(am.slug);
        cb.addEventListener('change', () => {
          if (cb.checked) {
            if (b.slugs.length < 3 && !b.slugs.includes(am.slug)) b.slugs.push(am.slug);
            else cb.checked = false;
          } else {
            b.slugs = b.slugs.filter((s) => s !== am.slug);
          }
          markDirty(false);
        });
        const sp = document.createElement('span');
        sp.textContent = am.title;
        lbl.append(cb, sp);
        list.appendChild(lbl);
      });
      box.append(hIn, list);
      wrap.appendChild(box);
      return wrap;
    }

    if (type === 'divider') {
      const hr = document.createElement('hr');
      hr.className = 'article-divider article-divider--' + (b.style || 'solid');
      wrap.appendChild(hr);
      return wrap;
    }

    if (type === 'spacer') {
      const sp = document.createElement('div');
      sp.className = 'ndt-spacer-preview article-spacer--' + (b.height || 'md');
      sp.textContent = 'فاصلهٔ عمودی (' + (b.height === 'sm' ? 'کوچک' : b.height === 'lg' ? 'بزرگ' : 'متوسط') + ')';
      wrap.appendChild(sp);
      return wrap;
    }

    if (type === 'columns') {
      const grid = document.createElement('div');
      grid.className = 'article-columns article-columns--' + (b.ratio || '50-50');
      [
        { tKey: 'left_title', txtKey: 'left_text', rKey: 'left_runs', lbl: 'ستون اول' },
        { tKey: 'right_title', txtKey: 'right_text', rKey: 'right_runs', lbl: 'ستون دوم' },
      ].forEach((side) => {
        const col = document.createElement('div');
        col.className = 'article-column-box';
        const tIn = document.createElement('input');
        tIn.type = 'text';
        tIn.className = 'ndt-inline-heading-input';
        tIn.value = b[side.tKey] || '';
        tIn.placeholder = 'عنوان ' + side.lbl;
        tIn.addEventListener('input', () => {
          b[side.tKey] = tIn.value;
          markDirty(true);
        });
        const p = document.createElement('p');
        bindRichEl(
          p,
          () => b[side.rKey] || [],
          () => b[side.txtKey] || '',
          (runs, text) => {
            b[side.rKey] = runs;
            b[side.txtKey] = text;
          },
          { placeholder: 'متن ' + side.lbl + '...' }
        );
        col.append(tIn, p);
        grid.appendChild(col);
      });
      wrap.appendChild(grid);
      return wrap;
    }

    if (type === 'download') {
      const box = document.createElement('div');
      box.className = 'article-download ndt-structured-card';
      const title = document.createElement('input');
      title.type = 'text';
      title.className = 'input';
      title.value = b.title || '';
      title.placeholder = 'عنوان فایل قابل دانلود (مثلاً کاتالوگ PDF)';
      title.addEventListener('input', () => {
        b.title = title.value;
        markDirty(true);
      });
      const url = document.createElement('input');
      url.type = 'text';
      url.dir = 'ltr';
      url.className = 'input mono';
      url.value = b.url || '';
      url.placeholder = '/assets/... یا https://...';
      url.addEventListener('input', () => {
        b.url = url.value;
        markDirty(true);
      });
      const meta = document.createElement('input');
      meta.type = 'text';
      meta.className = 'input';
      meta.value = b.meta || '';
      meta.placeholder = 'جزئیات (مثلاً PDF · ۱.۴ مگابایت)';
      meta.addEventListener('input', () => {
        b.meta = meta.value;
        markDirty(true);
      });
      box.append(title, url, meta);
      wrap.appendChild(box);
      return wrap;
    }

    if (type === 'toc') {
      const nav = document.createElement('nav');
      nav.className = 'article-inline-toc';
      const tIn = document.createElement('input');
      tIn.type = 'text';
      tIn.className = 'ndt-inline-heading-input';
      tIn.value = b.title || 'در این راهنما می‌خوانید';
      tIn.addEventListener('input', () => {
        b.title = tIn.value;
        markDirty(true);
      });
      const info = document.createElement('div');
      info.className = 'text-sm text-muted';
      info.textContent = 'فهرست مطالب خودکار از روی تیترهای H2 مقاله تولید می‌شود.';
      nav.append(tIn, info);
      wrap.appendChild(nav);
      return wrap;
    }

    if (type === 'raw_locked') {
      const locked = document.createElement('div');
      locked.className = 'alert alert--info';
      locked.textContent = 'بلوک کد قدیمی محافظت‌شده (برای حفظ سازگاری صفحه حفظ می‌شود).';
      wrap.appendChild(locked);
      return wrap;
    }

    return wrap;
  }

  let dragStartIdx = -1;

  function renderCanvas(focusIdx) {
    canvas.replaceChildren();
    let h2Num = 1;

    blocks.forEach((b, idx) => {
      const card = document.createElement('div');
      card.className = 'ndt-block-card' + (idx === selectedBlockIdx ? ' is-selected' : '');
      if (b.props && b.props.hidden) card.classList.add('is-hidden-block');
      if (b.props) {
        if (b.props.align) card.classList.add('ndt-blk-align-' + b.props.align);
        if (b.props.bg) card.classList.add('ndt-blk-bg-' + b.props.bg);
        if (b.props.py) card.classList.add('ndt-blk-py-' + b.props.py);
      }
      card.setAttribute('role', 'listitem');
      card.setAttribute('data-block-idx', String(idx));
      card.draggable = false;

      card.addEventListener('mousedown', () => {
        if (selectedBlockIdx !== idx) {
          selectedBlockIdx = idx;
          qsa('.ndt-block-card', canvas).forEach((el, i) => el.classList.toggle('is-selected', i === idx));
          renderInspector();
        }
      });

      // Side hover chrome (+ insert, ⋮⋮ drag, ⋯ actions)
      const chrome = document.createElement('div');
      chrome.className = 'ndt-blk-chrome';

      const addBtn = document.createElement('button');
      addBtn.type = 'button';
      addBtn.className = 'ndt-blk-btn';
      addBtn.setAttribute('data-blk-add', String(idx));
      addBtn.title = 'درج بلوک زیر این مورد';
      addBtn.textContent = '+';
      addBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        openSlashMenu(addBtn, idx + 1, false);
      });

      const dragBtn = document.createElement('button');
      dragBtn.type = 'button';
      dragBtn.className = 'ndt-blk-btn ndt-blk-drag';
      dragBtn.title = 'بکشید و جابه‌جا کنید';
      dragBtn.textContent = '⋮⋮';
      dragBtn.draggable = true;
      dragBtn.setAttribute('aria-label', 'جابجایی بلوک');

      const kebabWrap = document.createElement('div');
      kebabWrap.className = 'ndt-blk-kebab-wrap';
      const kebabBtn = document.createElement('button');
      kebabBtn.type = 'button';
      kebabBtn.className = 'ndt-blk-btn';
      kebabBtn.title = 'عملیات بلوک';
      kebabBtn.textContent = '⋯';

      const menu = document.createElement('div');
      menu.className = 'ndt-blk-menu kebab-dropdown';
      menu.hidden = true;
      [
        { label: 'تنظیمات بلوک (Inspector)', fn: () => openInspectorForBlock(idx) },
        { label: 'انتقال به بالا', fn: () => moveBlock(idx, idx - 1), disabled: idx === 0 },
        { label: 'انتقال به پایین', fn: () => moveBlock(idx, idx + 1), disabled: idx === blocks.length - 1 },
        { label: 'تکثیر بلوک', fn: () => duplicateBlock(idx) },
        { label: 'حذف بلوک', fn: () => removeBlock(idx), danger: true },
      ].forEach((act) => {
        const mBtn = document.createElement('button');
        mBtn.type = 'button';
        mBtn.className = 'kebab-item' + (act.danger ? ' kebab-item--danger' : '');
        mBtn.textContent = act.label;
        if (act.disabled) mBtn.disabled = true;
        mBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          menu.hidden = true;
          activeMenuIdx = -1;
          act.fn();
        });
        menu.appendChild(mBtn);
      });

      kebabBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const willOpen = menu.hidden;
        qsa('.ndt-blk-menu').forEach((m) => (m.hidden = true));
        menu.hidden = !willOpen;
        activeMenuIdx = willOpen ? idx : -1;
      });
      kebabWrap.append(kebabBtn, menu);
      chrome.append(addBtn, dragBtn, kebabWrap);

      card.addEventListener('dragstart', (e) => {
        dragStartIdx = idx;
        card.classList.add('is-dragging');
        if (e.dataTransfer) {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', String(idx));
        }
      });
      card.addEventListener('dragend', () => {
        card.classList.remove('is-dragging');
        dragStartIdx = -1;
        qsa('.ndt-block-card', canvas).forEach((el) => el.classList.remove('is-drop-target'));
      });
      card.addEventListener('dragover', (e) => {
        if (dragStartIdx !== -1 && dragStartIdx !== idx) {
          e.preventDefault();
          if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
          card.classList.add('is-drop-target');
        }
      });
      card.addEventListener('dragleave', () => card.classList.remove('is-drop-target'));
      card.addEventListener('drop', (e) => {
        e.preventDefault();
        card.classList.remove('is-drop-target');
        if (dragStartIdx !== -1 && dragStartIdx !== idx) {
          moveBlock(dragStartIdx, idx);
        }
        dragStartIdx = -1;
      });

      const curH2Num = b.type === 'h2' && !(b.props && b.props.hidden) ? h2Num++ : 0;
      const bodyNode = renderBlockBody(b, idx, curH2Num);
      card.append(chrome, bodyNode);
      canvas.appendChild(card);
    });

    if (typeof focusIdx === 'number' && focusIdx >= 0 && focusIdx < canvas.children.length) {
      const targetCard = canvas.children[focusIdx];
      const ed = qs('[contenteditable="true"], input', targetCard);
      if (ed) ed.focus({ preventScroll: true });
    }
  }

  function moveBlock(from, to) {
    if (to < 0 || to >= blocks.length || from === to) return;
    const [moved] = blocks.splice(from, 1);
    blocks.splice(to, 0, moved);
    selectedBlockIdx = to;
    renderCanvas();
    renderInspector();
    markDirty(false);
  }

  function duplicateBlock(idx) {
    const copy = JSON.parse(JSON.stringify(blocks[idx]));
    copy.id = makeId();
    blocks.splice(idx + 1, 0, copy);
    selectedBlockIdx = idx + 1;
    renderCanvas();
    renderInspector();
    markDirty(false);
  }

  function removeBlock(idx) {
    blocks.splice(idx, 1);
    if (!blocks.length) blocks.push(cloneBlockDefaults('paragraph'));
    selectedBlockIdx = Math.min(idx, blocks.length - 1);
    renderCanvas();
    renderInspector();
    markDirty(false);
  }

  // ===== Contextual Block Inspector Drawer =====
  const inspectorDrawer = qs('#block-inspector-drawer');
  const inspectorTitle = qs('#inspector-block-title');
  const inspectorBody = qs('#inspector-drawer-body');
  const toggleInspectorBtn = qs('#toggle-inspector-btn');

  function openInspectorForBlock(idx) {
    selectedBlockIdx = idx;
    if (inspectorDrawer) inspectorDrawer.hidden = false;
    toggleInspectorBtn?.setAttribute('aria-expanded', 'true');
    renderInspector();
  }

  toggleInspectorBtn?.addEventListener('click', () => {
    if (!inspectorDrawer) return;
    inspectorDrawer.hidden = !inspectorDrawer.hidden;
    toggleInspectorBtn.setAttribute('aria-expanded', String(!inspectorDrawer.hidden));
    if (!inspectorDrawer.hidden) renderInspector();
  });

  qs('#close-inspector-btn')?.addEventListener('click', () => {
    if (inspectorDrawer) inspectorDrawer.hidden = true;
    toggleInspectorBtn?.setAttribute('aria-expanded', 'false');
  });

  function renderInspector() {
    if (!inspectorBody) return;
    if (selectedBlockIdx < 0 || selectedBlockIdx >= blocks.length) {
      if (inspectorTitle) inspectorTitle.textContent = 'تنظیمات بلوک';
      inspectorBody.replaceChildren();
      const p = document.createElement('p');
      p.className = 'text-sm text-muted';
      p.textContent = 'روی هر بلوک کلیک کنید تا گزینه‌های تخصصی آن را اینجا ببینید.';
      inspectorBody.appendChild(p);
      return;
    }

    const b = blocks[selectedBlockIdx];
    const schema = schemaByType.get(b.type);
    if (inspectorTitle) inspectorTitle.textContent = schema ? schema.label : b.type;
    inspectorBody.replaceChildren();

    const stack = document.createElement('div');
    stack.className = 'stack-sm';

    // Convert type selector (for non-locked)
    if (b.type !== 'raw_locked') {
      const fConv = document.createElement('div');
      fConv.className = 'field';
      const lbl = document.createElement('label');
      lbl.textContent = 'نوع بلوک';
      const sel = document.createElement('select');
      sel.className = 'select';
      blockSchemas.forEach((s) => {
        const o = document.createElement('option');
        o.value = s.type;
        o.textContent = s.label;
        if (s.type === b.type) o.selected = true;
        sel.appendChild(o);
      });
      sel.addEventListener('change', () => convertBlockType(selectedBlockIdx, sel.value));
      fConv.append(lbl, sel);
      stack.appendChild(fConv);
    }

    // Schema-defined block-specific inspector fields
    if (schema && Array.isArray(schema.inspector)) {
      schema.inspector.forEach((fieldDef) => {
        if (fieldDef.type === 'checkbox') {
          const row = document.createElement('label');
          row.className = 'checkbox-row';
          const cb = document.createElement('input');
          cb.type = 'checkbox';
          cb.checked = !!b[fieldDef.key];
          cb.addEventListener('change', () => {
            b[fieldDef.key] = cb.checked;
            renderCanvas();
            markDirty(false);
          });
          const sp = document.createElement('span');
          sp.textContent = fieldDef.label || fieldDef.key;
          row.append(cb, sp);
          stack.appendChild(row);
        } else if (fieldDef.type === 'select') {
          const f = document.createElement('div');
          f.className = 'field';
          const lbl = document.createElement('label');
          lbl.textContent = fieldDef.label || fieldDef.key;
          const sel = document.createElement('select');
          sel.className = 'select';
          Object.entries(fieldDef.options || {}).forEach(([val, text]) => {
            const o = document.createElement('option');
            o.value = val;
            o.textContent = text;
            if (String(b[fieldDef.key] ?? '') === String(val)) o.selected = true;
            sel.appendChild(o);
          });
          sel.addEventListener('change', () => {
            b[fieldDef.key] = sel.value;
            renderCanvas();
            markDirty(false);
          });
          f.append(lbl, sel);
          stack.appendChild(f);
        }
      });
    }

    // Shared wrapper appearance props (`align`, `width`, `bg`, `py`, `anchor`, `hidden`)
    if (b.type !== 'h2' && b.type !== 'raw_locked') {
      const hr = document.createElement('div');
      hr.className = 'kebab-sep';
      stack.appendChild(hr);

      const props = (b.props = b.props && typeof b.props === 'object' ? b.props : {});
      [
        { key: 'align', label: 'تراز متن / بلوک', options: { '': 'پیش‌فرض (راست)', start: 'راست‌چین', center: 'وسط‌چین', end: 'چپ‌چین' } },
        { key: 'bg', label: 'پس‌زمینهٔ بلوک', options: { '': 'شفاف', surface: 'کارت سفید', tint: 'پس‌زمینه ملایم', accent: 'کادر سبز ملایم' } },
        { key: 'py', label: 'فاصلهٔ عمودی', options: { '': 'عادی', sm: 'کم', md: 'متوسط', lg: 'زیاد' } },
      ].forEach((pDef) => {
        const f = document.createElement('div');
        f.className = 'field';
        const lbl = document.createElement('label');
        lbl.textContent = pDef.label;
        const sel = document.createElement('select');
        sel.className = 'select';
        Object.entries(pDef.options).forEach(([val, txt]) => {
          const o = document.createElement('option');
          o.value = val;
          o.textContent = txt;
          if (String(props[pDef.key] || '') === val) o.selected = true;
          sel.appendChild(o);
        });
        sel.addEventListener('change', () => {
          if (sel.value) props[pDef.key] = sel.value;
          else delete props[pDef.key];
          renderCanvas();
          markDirty(false);
        });
        f.append(lbl, sel);
        stack.appendChild(f);
      });

      const ancField = document.createElement('div');
      ancField.className = 'field';
      const ancLbl = document.createElement('label');
      ancLbl.textContent = 'شناسهٔ پرش اختیاری (Anchor ID)';
      const ancIn = document.createElement('input');
      ancIn.type = 'text';
      ancIn.dir = 'ltr';
      ancIn.className = 'input mono';
      ancIn.value = props.anchor || '';
      ancIn.placeholder = 'مثلاً: price-table';
      ancIn.addEventListener('input', () => {
        const clean = ancIn.value.replace(/[^a-zA-Z0-9_-]/g, '');
        if (clean) props.anchor = clean;
        else delete props.anchor;
        markDirty(true);
      });
      ancField.append(ancLbl, ancIn);
      stack.appendChild(ancField);
    }

    const props = (b.props = b.props && typeof b.props === 'object' ? b.props : {});
    const hideRow = document.createElement('label');
    hideRow.className = 'checkbox-row';
    const hideCb = document.createElement('input');
    hideCb.type = 'checkbox';
    hideCb.checked = !!props.hidden;
    hideCb.addEventListener('change', () => {
      if (hideCb.checked) props.hidden = true;
      else delete props.hidden;
      renderCanvas();
      markDirty(false);
    });
    const hideSp = document.createElement('span');
    hideSp.textContent = 'مخفی کردن موقت این بلوک در خروجی سایت';
    hideRow.append(hideCb, hideSp);
    stack.appendChild(hideRow);

    inspectorBody.appendChild(stack);
  }

  // ===== Drag & Drop + Clipboard Image Upload onto Canvas =====
  async function handleImageUploadDrop(file, insertAtIdx) {
    if (!file || !/^image\/(jpeg|png|webp)$/i.test(file.type)) return;
    let alt = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim();
    if (alt.length < 3) alt = 'تصویر مقاله';
    const badge = qs('[data-autosave-status]');
    if (badge) badge.textContent = 'در حال آپلود تصویر...';
    try {
      const res = await E.uploadImageFile(
        file,
        alt,
        form.getAttribute('data-upload-url') || '?p=articles',
        form.getAttribute('data-csrf') || '',
        slugIn?.value || 'article'
      );
      if (res && res.ok && res.filename) {
        prependMediaGridItem(res.filename, alt);
        const nb = cloneBlockDefaults('image');
        nb.src = res.filename;
        nb.alt = alt;
        nb.width = Number(res.width) || 1200;
        nb.height = Number(res.height) || 896;
        blocks.splice(insertAtIdx, 0, nb);
        selectedBlockIdx = insertAtIdx;
        renderCanvas();
        renderInspector();
        markDirty(false);
        if (badge) badge.textContent = 'تصویر آپلود و اضافه شد';
      } else if (badge) {
        badge.textContent = (res && res.error) || 'خطا در آپلود تصویر';
      }
    } catch {
      if (badge) badge.textContent = 'خطا در آپلود تصویر';
    }
  }

  canvas.addEventListener('dragover', (e) => {
    if (e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files')) {
      e.preventDefault();
      canvas.classList.add('is-file-dragover');
    }
  });
  canvas.addEventListener('dragleave', () => canvas.classList.remove('is-file-dragover'));
  canvas.addEventListener('drop', (e) => {
    canvas.classList.remove('is-file-dragover');
    const files = e.dataTransfer?.files;
    if (!files || !files.length) return;
    const imgFile = Array.from(files).find((f) => /^image\/(jpeg|png|webp)$/i.test(f.type));
    if (imgFile) {
      e.preventDefault();
      handleImageUploadDrop(imgFile, selectedBlockIdx >= 0 ? selectedBlockIdx + 1 : blocks.length);
    }
  });
  canvas.addEventListener('paste', (e) => {
    const items = e.clipboardData?.items;
    if (!items) return;
    for (const item of items) {
      if (item.kind === 'file' && /^image\/(jpeg|png|webp)$/i.test(item.type)) {
        const f = item.getAsFile();
        if (f) {
          e.preventDefault();
          handleImageUploadDrop(f, selectedBlockIdx >= 0 ? selectedBlockIdx + 1 : blocks.length);
          break;
        }
      }
    }
  });

  // ===== Live Metrics, TOC, Checklist & SERP =====
  function updateLiveMetricsAndUi() {
    const anchors = getDocumentAnchors();
    const tocList = qs('#canvas-live-toc');
    if (tocList) {
      tocList.replaceChildren();
      if (!anchors.length) {
        const li = document.createElement('li');
        li.className = 'text-sm text-muted';
        li.textContent = 'با افزودن تیتر بخش (H2)، فهرست خودکار ساخته می‌شود.';
        tocList.appendChild(li);
      } else {
        anchors.forEach((a) => {
          const li = document.createElement('li');
          const link = document.createElement('a');
          link.href = '#' + a.id;
          const spTitle = document.createElement('span');
          spTitle.textContent = a.title;
          link.appendChild(spTitle);
          li.appendChild(link);
          tocList.appendChild(li);
        });
      }
    }

    const parts = [titleIn?.value || '', leadHiddenIn?.value || ''];
    blocks.forEach((b) => {
      if (!b || (b.props && b.props.hidden)) return;
      if (b.runs && b.runs.length) parts.push(E.runsToPlainText(b.runs));
      else if (b.text) parts.push(String(b.text));
      if (Array.isArray(b.items)) {
        b.items.forEach((it) => {
          if (typeof it === 'string') parts.push(it);
          else if (it) {
            if (it.title) parts.push(it.title);
            if (it.q) parts.push(it.q);
            if (it.a) parts.push(it.a);
            if (it.text) parts.push(it.text);
          }
        });
      }
    });
    const joined = parts.join(' ').trim();
    const words = joined ? joined.split(/\s+/).filter(Boolean).length : 0;
    const mins = Math.max(1, Math.ceil(words / 200));

    const wordBadge = qs('#editor-word-badge');
    if (wordBadge) wordBadge.textContent = E.toFaDigits(words) + ' کلمه · ' + E.toFaDigits(mins) + ' دقیقه';
    const statW = qs('#stat-word-count');
    if (statW) statW.textContent = E.toFaDigits(words);
    const statR = qs('#stat-read-min');
    if (statR) statR.textContent = E.toFaDigits(mins) + ' دقیقه';
    const statH = qs('#stat-h2-count');
    if (statH) statH.textContent = E.toFaDigits(anchors.length);
    const metaRead = qs('#canvas-meta-read');
    if (metaRead) metaRead.textContent = E.toFaDigits(mins) + ' دقیقه مطالعه';
    const specRead = qs('#aside-spec-read');
    if (specRead) specRead.textContent = E.toFaDigits(mins) + ' دقیقه';

    // Checklist state
    const hasTitle = (titleIn?.value || '').trim().length >= 3;
    const hasSeoDesc = (seoDescIn?.value || '').trim().length >= 20 || (leadHiddenIn?.value || '').trim().length >= 20;
    const hasCover = (coverImgIn?.value || '').trim() !== '' && (coverAltIn?.value || '').trim().length >= 3;
    const hasPh = /\[متن جایگزین|PLACEHOLDER_|TODO:|نمونه:/.test(JSON.stringify(blocks));

    const checks = {
      h2: anchors.length >= 3,
      title: hasTitle && hasSeoDesc,
      cover: hasCover,
      placeholders: !hasPh,
    };
    Object.entries(checks).forEach(([k, ok]) => {
      const li = qs('[data-art-seo="' + k + '"]');
      if (li) li.classList.toggle('is-pass', !!ok);
    });

    // Live SERP update
    const serpTitle = qs('#serp-live-title');
    if (serpTitle) serpTitle.textContent = (seoTitleIn?.value || '').trim() || ((titleIn?.value || '').trim() + ' | نوین درب تهران');
    const serpDesc = qs('#serp-live-desc');
    if (serpDesc) serpDesc.textContent = (seoDescIn?.value || '').trim() || (leadHiddenIn?.value || '').trim();
    const serpSlug = qs('#serp-live-slug');
    if (serpSlug) serpSlug.textContent = (slugIn?.value || '').trim() || 'new-article';
  }

  // ===== Settings Drawer Controls, Char Counters, Jalali Calendar & Revisions =====
  const settingsDrawer = qs('#article-settings-drawer');
  const toggleSettingsBtn = qs('#toggle-settings-drawer-btn');

  function openSettingsDrawer(secKey) {
    if (!settingsDrawer) return;
    settingsDrawer.hidden = false;
    toggleSettingsBtn?.setAttribute('aria-expanded', 'true');
    if (secKey) {
      const target = qs('[data-settings-sec="' + CSS.escape(secKey) + '"]', settingsDrawer);
      if (target) {
        target.open = true;
        target.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    }
  }

  toggleSettingsBtn?.addEventListener('click', () => {
    if (!settingsDrawer) return;
    settingsDrawer.hidden = !settingsDrawer.hidden;
    toggleSettingsBtn.setAttribute('aria-expanded', String(!settingsDrawer.hidden));
  });

  qs('#close-settings-drawer-btn')?.addEventListener('click', () => {
    if (settingsDrawer) settingsDrawer.hidden = true;
    toggleSettingsBtn?.setAttribute('aria-expanded', 'false');
  });

  document.addEventListener('click', (e) => {
    const trigger = e.target instanceof Element ? e.target.closest('[data-open-settings-sec]') : null;
    if (trigger) {
      openSettingsDrawer(trigger.getAttribute('data-open-settings-sec') || 'meta');
    }
  });

  // Sync sidebar meta & aside previews from drawer inputs
  catIn?.addEventListener('change', () => {
    const label = catIn.value === ''
      ? 'بدون دسته‌بندی'
      : (catIn.options[catIn.selectedIndex]?.textContent?.trim() || 'بدون دسته‌بندی');
    const mCat = qs('#canvas-meta-cat');
    const sCat = qs('#aside-spec-cat');
    if (mCat) mCat.textContent = label;
    if (sCat) sCat.textContent = label;
    markDirty(true);
  });

  // Inline quick category creator inside Settings drawer
  const quickCatToggleBtn = qs('#quick-cat-toggle-btn');
  const quickCatPanel = qs('#quick-cat-panel');
  const quickCatTitleIn = qs('#quick-cat-title');
  const quickCatSaveBtn = qs('#quick-cat-save-btn');
  const quickCatCancelBtn = qs('#quick-cat-cancel-btn');
  const quickCatStatus = qs('#quick-cat-status');

  quickCatToggleBtn?.addEventListener('click', () => {
    if (!quickCatPanel) return;
    quickCatPanel.hidden = !quickCatPanel.hidden;
    if (!quickCatPanel.hidden) {
      if (quickCatStatus) quickCatStatus.hidden = true;
      quickCatTitleIn?.focus();
    }
  });

  quickCatCancelBtn?.addEventListener('click', () => {
    if (quickCatPanel) quickCatPanel.hidden = true;
    if (quickCatTitleIn) quickCatTitleIn.value = '';
    if (quickCatStatus) quickCatStatus.hidden = true;
  });

  async function submitQuickCategory() {
    const title = (quickCatTitleIn?.value || '').trim();
    if (!title) {
      if (quickCatStatus) {
        quickCatStatus.textContent = 'نام دسته‌بندی را وارد کنید.';
        quickCatStatus.hidden = false;
      }
      quickCatTitleIn?.focus();
      return;
    }
    const url = form.getAttribute('data-autosave-url') || form.action;
    const csrf = form.getAttribute('data-csrf') || '';
    if (quickCatSaveBtn) quickCatSaveBtn.disabled = true;
    if (quickCatStatus) {
      quickCatStatus.textContent = 'در حال ثبت...';
      quickCatStatus.hidden = false;
    }
    try {
      const fd = new FormData();
      fd.set('csrf_token', csrf);
      fd.set('action', 'cat-save');
      fd.set('ajax', '1');
      fd.set('title_fa', title);
      const res = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' });
      const data = await res.json();
      if (!data || !data.ok || !data.key) {
        if (quickCatStatus) {
          quickCatStatus.textContent = (data && data.error) ? data.error : 'خطا در ساخت دسته‌بندی.';
          quickCatStatus.hidden = false;
        }
        return;
      }
      if (catIn) {
        let opt = Array.from(catIn.options).find((o) => o.value === data.key);
        if (!opt) {
          opt = document.createElement('option');
          opt.value = data.key;
          catIn.appendChild(opt);
        }
        opt.textContent = data.title_fa || title;
        catIn.value = data.key;
        catIn.dispatchEvent(new Event('change', { bubbles: true }));
      }
      if (quickCatTitleIn) quickCatTitleIn.value = '';
      if (quickCatPanel) quickCatPanel.hidden = true;
      if (quickCatStatus) quickCatStatus.hidden = true;
    } catch {
      if (quickCatStatus) {
        quickCatStatus.textContent = 'خطا در ارتباط با سرور.';
        quickCatStatus.hidden = false;
      }
    } finally {
      if (quickCatSaveBtn) quickCatSaveBtn.disabled = false;
    }
  }

  quickCatSaveBtn?.addEventListener('click', submitQuickCategory);
  quickCatTitleIn?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      submitQuickCategory();
    }
  });
  audIn?.addEventListener('input', () => {
    const sAud = qs('#aside-spec-aud');
    if (sAud) sAud.textContent = audIn.value;
    markDirty(true);
  });
  authorIn?.addEventListener('input', () => {
    const mAuth = qs('#canvas-meta-author');
    if (mAuth) mAuth.textContent = authorIn.value;
    markDirty(true);
  });
  dateIn?.addEventListener('input', () => {
    const mDate = qs('#canvas-meta-date');
    if (mDate) mDate.textContent = E.toFaDigits(dateIn.value);
    markDirty(true);
  });
  autoNumIn?.addEventListener('change', () => {
    renderCanvas();
    markDirty(false);
  });

  summaryCustomIn?.addEventListener('change', () => {
    if (excerptIn) {
      excerptIn.readOnly = !summaryCustomIn.checked;
      if (!summaryCustomIn.checked) {
        excerptIn.value = (leadHiddenIn?.value || '').trim().slice(0, 180);
      }
    }
    markDirty(true);
  });

  const relModeSel = qs('#art-rel-mode');
  const manualRelBox = qs('#manual-related-box');
  relModeSel?.addEventListener('change', () => {
    if (manualRelBox) manualRelBox.hidden = relModeSel.value !== 'manual';
    markDirty(true);
  });

  qs('#seo-autofill-btn')?.addEventListener('click', () => {
    const t = (titleIn?.value || '').trim();
    const l = (leadHiddenIn?.value || '').trim();
    if (seoTitleIn && t) {
      seoTitleIn.value = t + ' | نوین درب تهران';
      seoTitleIn.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (seoDescIn && l) {
      seoDescIn.value = l.slice(0, 160);
      seoDescIn.dispatchEvent(new Event('input', { bubbles: true }));
    }
    markDirty(true);
  });

  qs('#suggest-slug-btn')?.addEventListener('click', async () => {
    const t = (titleIn?.value || '').trim();
    const url = form.getAttribute('data-slug-suggest-url') || '';
    if (!t || !url || !slugIn) return;
    try {
      const res = await fetch(url + '&title=' + encodeURIComponent(t), { credentials: 'same-origin' });
      const data = await res.json();
      if (data && data.ok && data.slug) {
        slugIn.value = data.slug;
        slugIn.dispatchEvent(new Event('input', { bubbles: true }));
        updateLiveMetricsAndUi();
      }
    } catch {
      // Ignore network hiccup
    }
  });

  // Char Counters
  qsa('[data-counter-for]').forEach((counter) => {
    const id = counter.getAttribute('data-counter-for');
    const inp = id ? qs('#' + CSS.escape(id)) : null;
    if (!inp) return;
    const min = Number(counter.getAttribute('data-ideal-min') || 0);
    const max = Number(counter.getAttribute('data-ideal-max') || 999);
    const update = () => {
      const len = inp.value.trim().length;
      counter.textContent = E.toFaDigits(len) + ' کاراکتر';
      counter.classList.toggle('is-good', len >= min && len <= max);
      counter.classList.toggle('is-warn', len > max);
      updateLiveMetricsAndUi();
    };
    inp.addEventListener('input', update);
    update();
  });

  // Simple Jalali Calendar Popover
  const calPop = qs('#jalali-calendar-pop');
  const calBtn = qs('#toggle-jalali-cal-btn');
  const JALALI_MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

  function renderJalaliPopover(year, month) {
    if (!calPop) return;
    calPop.replaceChildren();
    const head = document.createElement('div');
    head.className = 'ndt-jalali-head';
    const prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'btn btn--sm btn--secondary';
    prevBtn.textContent = '‹';
    prevBtn.addEventListener('click', () => {
      const m = month === 1 ? 12 : month - 1;
      const y = month === 1 ? year - 1 : year;
      renderJalaliPopover(y, m);
    });
    const title = document.createElement('strong');
    title.textContent = JALALI_MONTHS[month - 1] + ' ' + E.toFaDigits(year);
    const nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'btn btn--sm btn--secondary';
    nextBtn.textContent = '›';
    nextBtn.addEventListener('click', () => {
      const m = month === 12 ? 1 : month + 1;
      const y = month === 12 ? year + 1 : year;
      renderJalaliPopover(y, m);
    });
    head.append(prevBtn, title, nextBtn);

    const grid = document.createElement('div');
    grid.className = 'ndt-jalali-grid';
    const daysCount = month <= 6 ? 31 : month <= 11 ? 30 : 29;
    for (let d = 1; d <= daysCount; d++) {
      const dBtn = document.createElement('button');
      dBtn.type = 'button';
      dBtn.className = 'ndt-jalali-day';
      dBtn.textContent = E.toFaDigits(d);
      dBtn.addEventListener('click', () => {
        if (dateIn) {
          dateIn.value = year + '/' + String(month).padStart(2, '0') + '/' + String(d).padStart(2, '0');
          dateIn.dispatchEvent(new Event('input', { bubbles: true }));
        }
        calPop.hidden = true;
      });
      grid.appendChild(dBtn);
    }
    calPop.append(head, grid);
  }

  calBtn?.addEventListener('click', () => {
    if (!calPop) return;
    calPop.hidden = !calPop.hidden;
    if (!calPop.hidden) {
      const parts = E.toAsciiDigits(dateIn?.value || '1405/01/01').split(/[/-]/);
      const y = parseInt(parts[0], 10) || 1405;
      const m = Math.min(12, Math.max(1, parseInt(parts[1], 10) || 1));
      renderJalaliPopover(y, m);
    }
  });

  // ===== Revisions Modal & Diff =====
  const revModal = qs('#revisions-modal');
  qsa('[data-open-revisions-modal]').forEach((btn) => btn.addEventListener('click', () => revModal?.showModal()));
  qs('[data-close-revisions-modal]', revModal)?.addEventListener('click', () => revModal?.close());

  qsa('[data-view-rev-diff]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const url = btn.getAttribute('data-diff-url') || '';
      const panel = qs('#revision-diff-panel');
      const viewer = qs('#revision-diff-viewer');
      const diffTitle = qs('#revision-diff-title');
      if (!url || !panel || !viewer) return;
      try {
        const res = await fetch(url, { credentials: 'same-origin' });
        const data = await res.json();
        if (data && data.ok) {
          if (diffTitle) diffTitle.textContent = 'مقایسهٔ نسخهٔ v' + E.toFaDigits(data.revision?.version || '') + ' با پیش‌نویس فعلی';
          viewer.replaceChildren();
          (data.diff || []).forEach((dl) => {
            const row = document.createElement('div');
            row.className = 'diff-line diff-line--' + (dl.type || 'ctx');
            const s = document.createElement('span');
            s.textContent = (dl.type === 'add' ? '+ ' : dl.type === 'del' ? '- ' : '  ') + (dl.text || '');
            row.appendChild(s);
            viewer.appendChild(row);
          });
          panel.hidden = false;
        }
      } catch {
        // ignore
      }
    });
  });

  // ===== Autosave & Submit =====
  async function runAutosave() {
    const url = form.getAttribute('data-autosave-url') || '';
    if (!url || submitting) return;
    syncBlocksInput();
    const fd = new FormData(form);
    fd.set('action', 'autosave');
    const badge = qs('[data-autosave-status]');
    if (badge) badge.textContent = 'در حال ذخیرهٔ خودکار...';
    try {
      const res = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' });
      const data = await res.json();
      if (data && data.ok) {
        dirty = false;
        try {
          localStorage.removeItem(lsKey);
        } catch {
          // Ignore
        }
        const ver = qs('#article-version-input');
        if (ver && data.version) ver.value = String(data.version);
        if (badge) badge.textContent = 'ذخیرهٔ خودکار: ' + (data.saved_at || 'انجام شد');
        const ind = qs('[data-dirty-indicator]');
        if (ind) ind.textContent = 'ذخیره شده';
      } else if (badge) {
        badge.textContent = (data && data.error) || 'خطا در ذخیرهٔ خودکار';
      }
    } catch {
      if (badge) badge.textContent = 'عدم ارتباط با سرور';
    }
  }

  form.addEventListener(
    'invalid',
    (e) => {
      const target = e.target;
      if (!(target instanceof HTMLElement)) return;
      if (target.closest('#article-settings-drawer')) {
        openSettingsDrawer();
        const det = target.closest('details');
        if (det instanceof HTMLDetailsElement) det.open = true;
      }
      submitting = false;
    },
    true
  );

  function syncAllBeforeSubmit() {
    if (heroH1 && heroHiddenIn) {
      heroHiddenIn.value = E.domToEmMarked(heroH1);
    }
    if (leadP && leadHiddenIn) {
      leadHiddenIn.value = (leadP.textContent || '').trim();
    }
    syncBlocksInput();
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

  undoBtn?.addEventListener('click', () => restoreSnapshot(history.undo()));
  redoBtn?.addEventListener('click', () => restoreSnapshot(history.redo()));

  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      syncBlocksInput();
      const saveBtn = qs('button[type="submit"][value="save"]', form);
      if (form.requestSubmit) {
        if (saveBtn) form.requestSubmit(saveBtn);
        else form.requestSubmit();
      } else {
        form.submit();
      }
    } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey) {
      if (document.activeElement?.closest('.ndt-article-canvas')) {
        e.preventDefault();
        restoreSnapshot(history.undo());
      }
    } else if ((e.ctrlKey || e.metaKey) && ((e.key.toLowerCase() === 'z' && e.shiftKey) || e.key.toLowerCase() === 'y')) {
      if (document.activeElement?.closest('.ndt-article-canvas')) {
        e.preventDefault();
        restoreSnapshot(history.redo());
      }
    }
  });

  window.addEventListener('beforeunload', (e) => {
    if (dirty && !submitting) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  // Boot!
  if (!blocks.length) blocks.push(cloneBlockDefaults('paragraph'));
  syncCoverPreview();
  renderCanvas();

  if (saveConfirmed && !hasOldPost) {
    try {
      localStorage.removeItem(lsKey);
    } catch {
      // Ignore
    }
  } else if (!hasOldPost) {
    try {
      const saved = JSON.parse(localStorage.getItem(lsKey) || 'null');
      if (saved && saved.snap && saved.ts && Date.now() - saved.ts < 86400000) {
        const shouldRestore = articleId === 0
          ? !(titleIn?.value || '').trim() && !(slugIn?.value || '').trim()
          : JSON.stringify(saved.snap) !== JSON.stringify(getDocSnapshot());
        if (shouldRestore) {
          if (saved.meta) {
            if (slugIn && saved.meta.slug && !slugIn.value.trim()) slugIn.value = saved.meta.slug;
            if (seoTitleIn && saved.meta.seoTitle) seoTitleIn.value = saved.meta.seoTitle;
            if (seoDescIn && saved.meta.seoDesc) seoDescIn.value = saved.meta.seoDesc;
            if (coverImgIn && saved.meta.cover) coverImgIn.value = saved.meta.cover;
            if (coverAltIn && saved.meta.coverAlt) coverAltIn.value = saved.meta.coverAlt;
            syncCoverPreview();
          }
          restoreSnapshot(saved.snap);
          dirty = true;
          const ind = qs('[data-dirty-indicator]');
          if (ind) ind.textContent = 'پیش‌نویس محلی بازیابی شد';
        }
      }
    } catch {
      // Ignore invalid localStorage payload
    }
  }

  history.reset(getDocSnapshot());
  refreshUndoButtons();
  updateLiveMetricsAndUi();
})();
