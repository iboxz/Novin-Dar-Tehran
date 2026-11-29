(function () {
  'use strict';

  const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
  const ALLOWED_INKS = new Set(['accent', 'muted', 'ok', 'warn', 'err']);

  function toFaDigits(val) {
    return String(val ?? '').replace(/[0-9]/g, (d) => FA_DIGITS[Number(d)] || d);
  }

  function toAsciiDigits(val) {
    return String(val ?? '')
      .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
      .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
  }

  function normalizePersian(val) {
    return String(val ?? '')
      .replace(/ي/g, 'ی')
      .replace(/ك/g, 'ک')
      .replace(/ة/g, 'ه')
      .replace(/ـ{2,}/g, 'ـ');
  }

  function isSafeHref(href) {
    const t = String(href || '').trim();
    if (!t) return false;
    if (/^(javascript|data|vbscript|file):/i.test(t)) return false;
    if (/^tel:[0-9+()\-\s]{3,24}$/i.test(t)) return true;
    if (
      t.startsWith('/') ||
      t.startsWith('./') ||
      t.startsWith('../') ||
      t.startsWith('#') ||
      t.startsWith('?')
    ) {
      return true;
    }
    return /^https?:\/\/.+/i.test(t);
  }

  function markdownToRuns(text) {
    const src = String(text ?? '').replace(/\0/g, '');
    if (!src) return [];
    const runs = [];
    const re = /(\[([^\[\]\r\n]+)\]\(([^()\s\r\n]+)\)|\*\*([^*\r\n]+)\*\*|\*([^*\r\n]+)\*)/g;
    let last = 0;
    let m;
    while ((m = re.exec(src)) !== null) {
      if (m.index > last) {
        runs.push({ v: src.slice(last, m.index) });
      }
      const linkLabel = m[2];
      const linkUrl = m[3];
      const boldText = m[4];
      const emText = m[5];
      if (linkLabel && linkUrl) {
        if (isSafeHref(linkUrl)) {
          const isExt = /^https?:\/\//i.test(linkUrl);
          const run = { v: linkLabel, href: linkUrl };
          if (isExt) {
            run.target = '_blank';
            run.nofollow = true;
          }
          runs.push(run);
        } else {
          runs.push({ v: linkLabel });
        }
      } else if (boldText) {
        runs.push({ v: boldText, bold: true });
      } else if (emText) {
        runs.push({ v: emText, em: true });
      } else {
        runs.push({ v: m[0] });
      }
      last = re.lastIndex;
    }
    if (last < src.length) {
      runs.push({ v: src.slice(last) });
    }
    return mergeAdjacentRuns(runs);
  }

  function runsToPlainText(runs) {
    if (!Array.isArray(runs)) return '';
    return runs.map((r) => (r && typeof r.v === 'string' ? r.v : '')).join('');
  }

  function runSignature(r) {
    return JSON.stringify([
      !!r.bold,
      !!r.em,
      !!r.u,
      !!r.s,
      !!r.mark,
      !!r.code,
      !!r.sup,
      !!r.sub,
      !!r.ltr,
      r.ink || '',
      r.href || '',
      r.target || '',
      !!r.nofollow,
    ]);
  }

  function mergeAdjacentRuns(runs) {
    const out = [];
    for (const r of runs) {
      if (!r || typeof r.v !== 'string' || r.v === '') continue;
      const clean = { v: r.v };
      for (const flag of ['bold', 'em', 'u', 's', 'mark', 'code', 'sup', 'sub', 'ltr']) {
        if (r[flag]) clean[flag] = true;
      }
      if (r.ink && ALLOWED_INKS.has(r.ink)) clean.ink = r.ink;
      if (r.href && isSafeHref(r.href)) {
        clean.href = String(r.href).trim();
        if (r.target === '_blank') clean.target = '_blank';
        if (r.nofollow) clean.nofollow = true;
      }
      if (out.length && runSignature(out[out.length - 1]) === runSignature(clean)) {
        out[out.length - 1].v += clean.v;
      } else {
        out.push(clean);
      }
    }
    return out;
  }

  function runsToDom(el, runs, fallbackText, options) {
    if (!el) return;
    const list =
      Array.isArray(runs) && runs.length
        ? runs
        : fallbackText
          ? markdownToRuns(fallbackText)
          : [];
    const frag = document.createDocumentFragment();
    const emOnly = !!(options && options.emOnly);

    list.forEach((run) => {
      if (!run || typeof run.v !== 'string' || !run.v) return;
      let node = document.createTextNode(run.v);
      if (emOnly) {
        if (run.em) {
          const em = document.createElement('em');
          em.appendChild(node);
          node = em;
        }
        frag.appendChild(node);
        return;
      }
      if (run.code) {
        const w = document.createElement('code');
        w.appendChild(node);
        node = w;
      }
      if (run.sup) {
        const w = document.createElement('sup');
        w.appendChild(node);
        node = w;
      } else if (run.sub) {
        const w = document.createElement('sub');
        w.appendChild(node);
        node = w;
      }
      if (run.bold) {
        const w = document.createElement('strong');
        w.appendChild(node);
        node = w;
      }
      if (run.em) {
        const w = document.createElement('em');
        w.appendChild(node);
        node = w;
      }
      if (run.u) {
        const w = document.createElement('u');
        w.appendChild(node);
        node = w;
      }
      if (run.s) {
        const w = document.createElement('s');
        w.appendChild(node);
        node = w;
      }
      if (run.mark) {
        const w = document.createElement('mark');
        w.className = 'ndt-mark-soft';
        w.appendChild(node);
        node = w;
      }
      if (run.ink && ALLOWED_INKS.has(run.ink)) {
        const w = document.createElement('span');
        w.className = 'ndt-ink-' + run.ink;
        w.appendChild(node);
        node = w;
      }
      if (run.ltr) {
        const w = document.createElement('bdi');
        w.setAttribute('dir', 'ltr');
        w.appendChild(node);
        node = w;
      }
      if (run.href && isSafeHref(run.href)) {
        const a = document.createElement('a');
        a.setAttribute('href', run.href);
        if (run.target === '_blank') {
          a.setAttribute('target', '_blank');
        }
        if (run.nofollow) {
          a.setAttribute('rel', 'noopener noreferrer nofollow');
        }
        a.appendChild(node);
        node = a;
      }
      frag.appendChild(node);
    });

    el.replaceChildren(frag);
  }

  function domToRuns(el, options) {
    if (!el) return [];
    const emOnly = !!(options && options.emOnly);
    const out = [];

    function walk(node, state) {
      if (node.nodeType === Node.TEXT_NODE) {
        const txt = node.nodeValue || '';
        if (txt) {
          out.push(Object.assign({ v: txt }, state));
        }
        return;
      }
      if (node.nodeType !== Node.ELEMENT_NODE) return;
      const tag = node.tagName.toLowerCase();
      if (tag === 'br') {
        return;
      }
      const next = Object.assign({}, state);
      if (tag === 'em' || tag === 'i') next.em = true;
      if (!emOnly) {
        if (tag === 'strong' || tag === 'b') next.bold = true;
        if (tag === 'u') next.u = true;
        if (tag === 's' || tag === 'del' || tag === 'strike') next.s = true;
        if (tag === 'mark') next.mark = true;
        if (tag === 'code') next.code = true;
        if (tag === 'sup') next.sup = true;
        if (tag === 'sub') next.sub = true;
        if (tag === 'bdi' && node.getAttribute('dir') === 'ltr') next.ltr = true;
        if (tag === 'span') {
          for (const cls of node.classList) {
            if (cls.startsWith('ndt-ink-')) {
              const ink = cls.slice('ndt-ink-'.length);
              if (ALLOWED_INKS.has(ink)) next.ink = ink;
            }
          }
        }
        if (tag === 'a') {
          const href = (node.getAttribute('href') || '').trim();
          if (isSafeHref(href)) {
            next.href = href;
            if (node.getAttribute('target') === '_blank') {
              next.target = '_blank';
            }
            const rel = (node.getAttribute('rel') || '').toLowerCase();
            if (rel.includes('nofollow')) {
              next.nofollow = true;
            }
          }
        }
      }
      for (const child of node.childNodes) {
        walk(child, next);
      }
    }

    walk(el, {});
    return mergeAdjacentRuns(out);
  }

  function emMarkedToDom(el, markedStr) {
    const src = String(markedStr ?? '');
    const runs = [];
    const re = /\*([^*\r\n]+)\*/g;
    let last = 0;
    let m;
    while ((m = re.exec(src)) !== null) {
      if (m.index > last) {
        runs.push({ v: src.slice(last, m.index) });
      }
      runs.push({ v: m[1], em: true });
      last = re.lastIndex;
    }
    if (last < src.length) {
      runs.push({ v: src.slice(last) });
    }
    runsToDom(el, runs, '', { emOnly: true });
  }

  function domToEmMarked(el) {
    const runs = domToRuns(el, { emOnly: true });
    return runs
      .map((r) => (r.em ? '*' + r.v.replace(/\*/g, '') + '*' : r.v.replace(/\*/g, '')))
      .join('')
      .trim();
  }

  function sanitizePasteToFragment(html, plainText, emOnly) {
    const frag = document.createDocumentFragment();
    if (!html || emOnly) {
      const cleanPlain = String(plainText || '').replace(/\r?\n+/g, ' ');
      if (cleanPlain) frag.appendChild(document.createTextNode(cleanPlain));
      return frag;
    }
    try {
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const allowed = new Set(['strong', 'b', 'em', 'i', 'u', 's', 'mark', 'code', 'sup', 'sub', 'bdi', 'a']);
      function cloneClean(node, parentFrag) {
        if (node.nodeType === Node.TEXT_NODE) {
          parentFrag.appendChild(document.createTextNode(node.nodeValue || ''));
          return;
        }
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        const tag = node.tagName.toLowerCase();
        if (tag === 'script' || tag === 'style' || tag === 'meta' || tag === 'link') return;
        if (tag === 'br') {
          parentFrag.appendChild(document.createTextNode(' '));
          return;
        }
        if (allowed.has(tag)) {
          const outTag = tag === 'b' ? 'strong' : tag === 'i' ? 'em' : tag;
          const el = document.createElement(outTag);
          if (outTag === 'mark') el.className = 'ndt-mark-soft';
          if (outTag === 'bdi') el.setAttribute('dir', 'ltr');
          if (outTag === 'a') {
            const href = (node.getAttribute('href') || '').trim();
            if (!isSafeHref(href)) {
              for (const c of node.childNodes) cloneClean(c, parentFrag);
              return;
            }
            el.setAttribute('href', href);
            if (/^https?:\/\//i.test(href)) {
              el.setAttribute('target', '_blank');
              el.setAttribute('rel', 'noopener noreferrer nofollow');
            }
          }
          for (const c of node.childNodes) cloneClean(c, el);
          if (el.textContent) parentFrag.appendChild(el);
          return;
        }
        const isBlock = /^(p|div|li|h[1-6]|tr)$/i.test(tag);
        for (const c of node.childNodes) cloneClean(c, parentFrag);
        if (isBlock && parentFrag.lastChild && parentFrag.lastChild.nodeValue !== ' ') {
          parentFrag.appendChild(document.createTextNode(' '));
        }
      }
      for (const c of doc.body.childNodes) {
        cloneClean(c, frag);
      }
      if (!frag.textContent && plainText) {
        frag.appendChild(document.createTextNode(String(plainText).replace(/\r?\n+/g, ' ')));
      }
    } catch {
      if (plainText) frag.appendChild(document.createTextNode(String(plainText).replace(/\r?\n+/g, ' ')));
    }
    return frag;
  }

  function insertFragmentAtSelection(frag) {
    const sel = window.getSelection();
    if (!sel || !sel.rangeCount) return;
    const range = sel.getRangeAt(0);
    range.deleteContents();
    const lastNode = frag.lastChild;
    range.insertNode(frag);
    if (lastNode) {
      const nextRange = document.createRange();
      nextRange.setStartAfter(lastNode);
      nextRange.collapse(true);
      sel.removeAllRanges();
      sel.addRange(nextRange);
    }
  }

  function createHistory(limit) {
    const max = typeof limit === 'number' && limit > 4 ? limit : 40;
    const stack = [];
    let cursor = -1;

    return {
      reset(initialSnapshot) {
        stack.length = 0;
        stack.push(JSON.stringify(initialSnapshot));
        cursor = 0;
      },
      push(snapshot) {
        const serialized = JSON.stringify(snapshot);
        if (cursor >= 0 && stack[cursor] === serialized) return false;
        if (cursor < stack.length - 1) {
          stack.splice(cursor + 1);
        }
        stack.push(serialized);
        if (stack.length > max) {
          stack.shift();
        }
        cursor = stack.length - 1;
        return true;
      },
      canUndo() {
        return cursor > 0;
      },
      canRedo() {
        return cursor >= 0 && cursor < stack.length - 1;
      },
      undo() {
        if (!this.canUndo()) return null;
        cursor--;
        return JSON.parse(stack[cursor]);
      },
      redo() {
        if (!this.canRedo()) return null;
        cursor++;
        return JSON.parse(stack[cursor]);
      },
    };
  }

  function findAncestorTag(node, root, tagNames) {
    let cur = node && node.nodeType === Node.TEXT_NODE ? node.parentElement : node;
    while (cur && cur !== root && root.contains(cur)) {
      if (tagNames.includes(cur.tagName.toLowerCase())) {
        return cur;
      }
      cur = cur.parentElement;
    }
    return null;
  }

  function unwrapElement(el) {
    const parent = el.parentNode;
    if (!parent) return;
    while (el.firstChild) {
      parent.insertBefore(el.firstChild, el);
    }
    parent.removeChild(el);
    parent.normalize();
  }

  function wrapSelectionInElement(root, createElFn) {
    const sel = window.getSelection();
    if (!sel || !sel.rangeCount) return null;
    const range = sel.getRangeAt(0);
    if (!root.contains(range.commonAncestorContainer) || range.collapsed) return null;

    const wrapper = createElFn();
    try {
      const contents = range.extractContents();
      wrapper.appendChild(contents);
      range.insertNode(wrapper);
      const next = document.createRange();
      next.selectNodeContents(wrapper);
      sel.removeAllRanges();
      sel.addRange(next);
      return wrapper;
    } catch {
      return null;
    }
  }

  function initFloatingToolbar(toolbarEl, options) {
    if (!toolbarEl) return null;
    const opts = options || {};
    let activeRoot = null;
    let savedRange = null;

    const richOnlyBtns = Array.from(toolbarEl.querySelectorAll('[data-fmt]:not([data-fmt="em"]):not([data-fmt="clear"])'));
    const inkWrap = toolbarEl.querySelector('[data-ink-menu]');

    function saveCurrentRange() {
      const sel = window.getSelection();
      if (sel && sel.rangeCount > 0) {
        savedRange = sel.getRangeAt(0).cloneRange();
      }
    }

    function restoreSavedRange() {
      if (!savedRange) return;
      const sel = window.getSelection();
      if (!sel) return;
      sel.removeAllRanges();
      sel.addRange(savedRange);
    }

    function updatePositionAndVisibility() {
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount || sel.isCollapsed) {
        toolbarEl.hidden = true;
        return;
      }
      const range = sel.getRangeAt(0);
      const anchor = range.commonAncestorContainer;
      const el = anchor.nodeType === Node.TEXT_NODE ? anchor.parentElement : anchor;
      const richRoot = el ? el.closest('[data-ndt-rich], [data-ndt-em-only]') : null;
      if (!richRoot) {
        toolbarEl.hidden = true;
        return;
      }
      activeRoot = richRoot;
      savedRange = range.cloneRange();

      const emOnly = richRoot.hasAttribute('data-ndt-em-only');
      richOnlyBtns.forEach((b) => {
        b.hidden = emOnly;
      });
      if (inkWrap) inkWrap.hidden = emOnly;

      const rect = range.getBoundingClientRect();
      if (!rect || (rect.width === 0 && rect.height === 0)) {
        toolbarEl.hidden = true;
        return;
      }

      toolbarEl.hidden = false;
      const tbRect = toolbarEl.getBoundingClientRect();
      const top = Math.max(8, rect.top - tbRect.height - 10);
      const left = Math.min(
        window.innerWidth - tbRect.width - 12,
        Math.max(12, rect.left + rect.width / 2 - tbRect.width / 2)
      );
      toolbarEl.style.top = Math.round(top) + 'px';
      toolbarEl.style.left = Math.round(left) + 'px';

      // Active highlight state
      const tagMap = {
        bold: ['strong', 'b'],
        em: ['em', 'i'],
        u: ['u'],
        s: ['s', 'del'],
        mark: ['mark'],
        code: ['code'],
        sup: ['sup'],
        sub: ['sub'],
        ltr: ['bdi'],
        link: ['a'],
      };
      Object.entries(tagMap).forEach(([fmt, tags]) => {
        const btn = toolbarEl.querySelector('[data-fmt="' + fmt + '"]');
        if (btn) {
          btn.classList.toggle('is-active', !!findAncestorTag(range.startContainer, richRoot, tags));
        }
      });
    }

    document.addEventListener('mouseup', () => window.setTimeout(updatePositionAndVisibility, 10));
    document.addEventListener('keyup', () => window.setTimeout(updatePositionAndVisibility, 10));
    document.addEventListener('selectionchange', () => {
      const sel = window.getSelection();
      if (!sel || sel.isCollapsed) {
        window.setTimeout(() => {
          const cur = window.getSelection();
          if (!cur || cur.isCollapsed) toolbarEl.hidden = true;
        }, 120);
      }
    });

    toolbarEl.addEventListener('mousedown', (e) => {
      e.preventDefault();
    });

    toolbarEl.addEventListener('click', (e) => {
      const btn = e.target instanceof Element ? e.target.closest('[data-fmt], [data-ink-pick]') : null;
      if (!btn || !activeRoot) return;
      restoreSavedRange();

      const inkVal = btn.getAttribute('data-ink-pick');
      if (inkVal !== null) {
        const sel = window.getSelection();
        if (sel && sel.rangeCount) {
          const existing = findAncestorTag(sel.getRangeAt(0).startContainer, activeRoot, ['span']);
          if (existing && Array.from(existing.classList).some((c) => c.startsWith('ndt-ink-'))) {
            unwrapElement(existing);
          }
          if (inkVal && ALLOWED_INKS.has(inkVal)) {
            wrapSelectionInElement(activeRoot, () => {
              const sp = document.createElement('span');
              sp.className = 'ndt-ink-' + inkVal;
              return sp;
            });
          }
          activeRoot.dispatchEvent(new Event('input', { bubbles: true }));
          if (typeof opts.onFormat === 'function') opts.onFormat(activeRoot);
        }
        return;
      }

      const fmt = btn.getAttribute('data-fmt') || '';
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount) return;
      const range = sel.getRangeAt(0);

      if (fmt === 'link') {
        saveCurrentRange();
        const existingA = findAncestorTag(range.startContainer, activeRoot, ['a']);
        if (typeof opts.onRequestLink === 'function') {
          opts.onRequestLink({
            root: activeRoot,
            text: existingA ? existingA.textContent || '' : sel.toString(),
            href: existingA ? existingA.getAttribute('href') || '' : '',
            target: existingA ? existingA.getAttribute('target') || '' : '',
            nofollow: existingA ? (existingA.getAttribute('rel') || '').includes('nofollow') : false,
            existingEl: existingA,
            apply(result) {
              if (!activeRoot) return;
              restoreSavedRange();
              if (result && result.remove && existingA) {
                unwrapElement(existingA);
              } else if (result && result.href && isSafeHref(result.href)) {
                if (existingA) {
                  existingA.setAttribute('href', result.href);
                  if (result.label) existingA.textContent = result.label;
                  if (result.target === '_blank') existingA.setAttribute('target', '_blank');
                  else existingA.removeAttribute('target');
                  if (result.nofollow) existingA.setAttribute('rel', 'noopener noreferrer nofollow');
                  else existingA.removeAttribute('rel');
                } else {
                  const a = document.createElement('a');
                  a.setAttribute('href', result.href);
                  if (result.target === '_blank') a.setAttribute('target', '_blank');
                  if (result.nofollow) a.setAttribute('rel', 'noopener noreferrer nofollow');
                  const s2 = window.getSelection();
                  if (s2 && s2.rangeCount && !s2.isCollapsed) {
                    const r2 = s2.getRangeAt(0);
                    const frag = r2.extractContents();
                    if (result.label && result.label.trim() !== '' && result.label.trim() !== (frag.textContent || '').trim()) {
                      a.textContent = result.label.trim();
                    } else {
                      a.appendChild(frag);
                    }
                    r2.insertNode(a);
                  } else {
                    a.textContent = result.label || result.href;
                    insertFragmentAtSelection(a);
                  }
                }
              }
              activeRoot.dispatchEvent(new Event('input', { bubbles: true }));
              if (typeof opts.onFormat === 'function') opts.onFormat(activeRoot);
            },
          });
        }
        return;
      }

      if (fmt === 'unlink') {
        const a = findAncestorTag(range.startContainer, activeRoot, ['a']);
        if (a) {
          unwrapElement(a);
          activeRoot.dispatchEvent(new Event('input', { bubbles: true }));
        }
        return;
      }

      if (fmt === 'clear') {
        const plain = sel.toString();
        if (plain) {
          range.deleteContents();
          range.insertNode(document.createTextNode(plain));
          activeRoot.dispatchEvent(new Event('input', { bubbles: true }));
          if (typeof opts.onFormat === 'function') opts.onFormat(activeRoot);
        }
        return;
      }

      const fmtMap = {
        bold: { tags: ['strong', 'b'], make: () => document.createElement('strong') },
        em: { tags: ['em', 'i'], make: () => document.createElement('em') },
        u: { tags: ['u'], make: () => document.createElement('u') },
        s: { tags: ['s', 'del'], make: () => document.createElement('s') },
        mark: {
          tags: ['mark'],
          make: () => {
            const m = document.createElement('mark');
            m.className = 'ndt-mark-soft';
            return m;
          },
        },
        code: { tags: ['code'], make: () => document.createElement('code') },
        sup: { tags: ['sup'], make: () => document.createElement('sup') },
        sub: { tags: ['sub'], make: () => document.createElement('sub') },
        ltr: {
          tags: ['bdi'],
          make: () => {
            const b = document.createElement('bdi');
            b.setAttribute('dir', 'ltr');
            return b;
          },
        },
      };

      const spec = fmtMap[fmt];
      if (!spec) return;
      const existing = findAncestorTag(range.startContainer, activeRoot, spec.tags);
      if (existing) {
        unwrapElement(existing);
      } else {
        wrapSelectionInElement(activeRoot, spec.make);
      }
      activeRoot.dispatchEvent(new Event('input', { bubbles: true }));
      if (typeof opts.onFormat === 'function') opts.onFormat(activeRoot);
      updatePositionAndVisibility();
    });

    return {
      hide() {
        toolbarEl.hidden = true;
      },
      refresh: updatePositionAndVisibility,
    };
  }

  function initLinkModal(modalEl, options) {
    if (!modalEl) return null;
    const opts = options || {};
    const tabBtns = Array.from(modalEl.querySelectorAll('[data-link-tab]'));
    const panels = Array.from(modalEl.querySelectorAll('[data-link-panel]'));
    const labelIn = modalEl.querySelector('#ndt-link-label');
    const searchIn = modalEl.querySelector('#ndt-link-internal-search');
    const internalList = modalEl.querySelector('#ndt-link-internal-list');
    const anchorsBox = modalEl.querySelector('#ndt-link-anchors-list');
    const extUrlIn = modalEl.querySelector('#ndt-link-ext-url');
    const extTargetIn = modalEl.querySelector('#ndt-link-ext-blank');
    const extNofollowIn = modalEl.querySelector('#ndt-link-ext-nofollow');
    const phoneModeIn = modalEl.querySelector('#ndt-link-phone-mode');
    const phoneValIn = modalEl.querySelector('#ndt-link-phone-number');
    const errBox = modalEl.querySelector('#ndt-link-err');
    const applyBtn = modalEl.querySelector('#ndt-link-apply-btn');
    const removeBtn = modalEl.querySelector('#ndt-link-remove-btn');
    const closeBtn = modalEl.querySelector('[data-close-ndt-link]');

    let activeTab = 'internal';
    let currentCallback = null;
    let selectedInternalHref = '';
    let selectedInternalLabel = '';

    function showTab(tab) {
      activeTab = tab;
      tabBtns.forEach((b) => b.classList.toggle('is-active', b.getAttribute('data-link-tab') === tab));
      panels.forEach((p) => {
        p.hidden = p.getAttribute('data-link-panel') !== tab;
      });
      if (errBox) errBox.hidden = true;
    }

    tabBtns.forEach((b) => {
      b.addEventListener('click', () => showTab(b.getAttribute('data-link-tab') || 'internal'));
    });

    if (searchIn && internalList) {
      searchIn.addEventListener('input', () => {
        const q = searchIn.value.trim().toLowerCase();
        internalList.querySelectorAll('[data-pick-href]').forEach((item) => {
          const txt = (item.textContent || '').toLowerCase();
          item.hidden = !!q && !txt.includes(q);
        });
      });
    }

    internalList?.addEventListener('click', (e) => {
      const btn = e.target instanceof Element ? e.target.closest('[data-pick-href]') : null;
      if (!btn) return;
      selectedInternalHref = btn.getAttribute('data-pick-href') || '';
      selectedInternalLabel = btn.getAttribute('data-pick-label') || '';
      if (labelIn && !labelIn.value.trim()) {
        labelIn.value = selectedInternalLabel;
      }
      if (typeof currentCallback === 'function') {
        currentCallback({
          href: selectedInternalHref,
          label: (labelIn?.value || '').trim() || selectedInternalLabel,
          target: '',
          nofollow: false,
        });
      }
      modalEl.close();
    });

    anchorsBox?.addEventListener('click', (e) => {
      const btn = e.target instanceof Element ? e.target.closest('[data-pick-anchor]') : null;
      if (!btn) return;
      const href = btn.getAttribute('data-pick-anchor') || '';
      const lbl = btn.getAttribute('data-pick-label') || '';
      if (typeof currentCallback === 'function') {
        currentCallback({
          href,
          label: (labelIn?.value || '').trim() || lbl,
          target: '',
          nofollow: false,
        });
      }
      modalEl.close();
    });

    applyBtn?.addEventListener('click', () => {
      if (errBox) errBox.hidden = true;
      const lbl = (labelIn?.value || '').trim();
      if (activeTab === 'external') {
        const url = (extUrlIn?.value || '').trim();
        if (!/^https?:\/\/.+/i.test(url)) {
          if (errBox) {
            errBox.textContent = 'نشانی کامل باید با https:// یا http:// شروع شود.';
            errBox.hidden = false;
          }
          return;
        }
        if (typeof currentCallback === 'function') {
          currentCallback({
            href: url,
            label: lbl || url,
            target: extTargetIn?.checked ? '_blank' : '',
            nofollow: !!extNofollowIn?.checked,
          });
        }
        modalEl.close();
      } else if (activeTab === 'phone') {
        const rawNum = toAsciiDigits((phoneValIn?.value || '').trim()).replace(/[^\d+]/g, '');
        if (rawNum.length < 5) {
          if (errBox) {
            errBox.textContent = 'شماره تلفن یا واتساپ معتبر نیست.';
            errBox.hidden = false;
          }
          return;
        }
        const mode = phoneModeIn?.value || 'tel';
        let finalHref = '';
        if (mode === 'wa') {
          let waNum = rawNum.replace(/^\+/, '');
          if (waNum.startsWith('09') && waNum.length === 11) {
            waNum = '98' + waNum.slice(1);
          }
          finalHref = 'https://wa.me/' + waNum;
        } else {
          finalHref = 'tel:' + rawNum;
        }
        if (typeof currentCallback === 'function') {
          currentCallback({
            href: finalHref,
            label: lbl || toFaDigits(rawNum),
            target: mode === 'wa' ? '_blank' : '',
            nofollow: mode === 'wa',
          });
        }
        modalEl.close();
      } else if (selectedInternalHref) {
        if (typeof currentCallback === 'function') {
          currentCallback({
            href: selectedInternalHref,
            label: lbl || selectedInternalLabel,
            target: '',
            nofollow: false,
          });
        }
        modalEl.close();
      }
    });

    removeBtn?.addEventListener('click', () => {
      if (typeof currentCallback === 'function') {
        currentCallback({ remove: true });
      }
      modalEl.close();
    });

    closeBtn?.addEventListener('click', () => modalEl.close());

    return {
      open(req) {
        currentCallback = req && typeof req.apply === 'function' ? req.apply : null;
        selectedInternalHref = '';
        selectedInternalLabel = '';
        if (labelIn) labelIn.value = (req && req.text) || '';
        if (searchIn) searchIn.value = '';
        internalList?.querySelectorAll('[data-pick-href]').forEach((it) => {
          it.hidden = false;
        });

        // Populate section anchors if provided
        if (anchorsBox) {
          anchorsBox.replaceChildren();
          const anchors = typeof opts.getAnchors === 'function' ? opts.getAnchors() : [];
          if (anchors.length) {
            anchors.forEach((a) => {
              const btn = document.createElement('button');
              btn.type = 'button';
              btn.className = 'internal-link-opt';
              btn.setAttribute('data-pick-anchor', '#' + a.id);
              btn.setAttribute('data-pick-label', a.title);
              const badge = document.createElement('span');
              badge.className = 'badge badge--neutral';
              badge.textContent = '#' + a.id;
              const strong = document.createElement('strong');
              strong.textContent = a.title;
              btn.append(badge, strong);
              anchorsBox.appendChild(btn);
            });
          } else {
            const p = document.createElement('p');
            p.className = 'text-sm text-muted m-0';
            p.textContent = 'هنوز هیچ تیتر بخش (H2) در مقاله ثبت نشده است.';
            anchorsBox.appendChild(p);
          }
        }

        const curHref = (req && req.href) || '';
        if (removeBtn) removeBtn.hidden = !(req && req.existingEl);

        if (/^https?:\/\//i.test(curHref) && !curHref.includes('wa.me/')) {
          if (extUrlIn) extUrlIn.value = curHref;
          if (extTargetIn) extTargetIn.checked = (req && req.target) !== '_self';
          if (extNofollowIn) extNofollowIn.checked = req && req.nofollow !== false;
          showTab('external');
        } else if (curHref.startsWith('tel:') || curHref.includes('wa.me/')) {
          if (phoneModeIn) phoneModeIn.value = curHref.includes('wa.me/') ? 'wa' : 'tel';
          if (phoneValIn) phoneValIn.value = curHref.replace(/^tel:/i, '').replace(/^https?:\/\/wa\.me\//i, '');
          showTab('phone');
        } else {
          if (extUrlIn) extUrlIn.value = '';
          if (extTargetIn) extTargetIn.checked = true;
          if (extNofollowIn) extNofollowIn.checked = true;
          if (phoneValIn) phoneValIn.value = '';
          showTab('internal');
        }

        modalEl.showModal();
      },
    };
  }

  async function uploadImageFile(file, altText, uploadUrl, csrfToken, slugHint) {
    const fd = new FormData();
    fd.set('_csrf', csrfToken || '');
    fd.set('action', 'media-upload');
    fd.set('ajax', '1');
    fd.set('alt', altText || file.name.replace(/\.[^.]+$/, ''));
    fd.set('slug_hint', slugHint || 'article');
    fd.set('image', file);
    const res = await fetch(uploadUrl, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
    });
    return res.json();
  }

  function attachTextSlotBridge(formEl) {
    if (!formEl) return;
    formEl.addEventListener('paste', (e) => {
      const target = e.target;
      if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement)) return;
      if (!target.closest('[data-slot-card]')) return;
      const plain = e.clipboardData ? e.clipboardData.getData('text/plain') : '';
      if (!plain) return;
      if (target.tagName === 'INPUT') {
        e.preventDefault();
        const clean = plain.replace(/[\r\n]+/g, ' ');
        const s = target.selectionStart ?? target.value.length;
        const end = target.selectionEnd ?? s;
        target.value = target.value.slice(0, s) + clean + target.value.slice(end);
        target.setSelectionRange(s + clean.length, s + clean.length);
        target.dispatchEvent(new Event('input', { bubbles: true }));
      }
    });

    formEl.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === '2') {
        const target = e.target;
        if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement)) return;
        e.preventDefault();
        const s = target.selectionStart ?? target.value.length;
        const end = target.selectionEnd ?? s;
        target.value = target.value.slice(0, s) + '\u200c' + target.value.slice(end);
        target.setSelectionRange(s + 1, s + 1);
        target.dispatchEvent(new Event('input', { bubbles: true }));
      }
    });
  }

  window.NdtInlineEngine = {
    toFaDigits,
    toAsciiDigits,
    normalizePersian,
    isSafeHref,
    markdownToRuns,
    runsToPlainText,
    mergeAdjacentRuns,
    runsToDom,
    domToRuns,
    emMarkedToDom,
    domToEmMarked,
    sanitizePasteToFragment,
    insertFragmentAtSelection,
    createHistory,
    initFloatingToolbar,
    initLinkModal,
    uploadImageFile,
    attachTextSlotBridge,
  };
})();
