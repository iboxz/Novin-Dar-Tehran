(function () {
  'use strict';

  if (window.parent === window) return;

  // 1. Suppress inline speculationrules injection by src/chrome.js inside CSP-restricted preview iframe
  function isSpeculationScript(node) {
    return Boolean(
      node &&
      node.nodeType === 1 &&
      node.tagName === 'SCRIPT' &&
      String(node.type || '').toLowerCase() === 'speculationrules'
    );
  }

  try {
    const headProto = window.HTMLHeadElement && window.HTMLHeadElement.prototype;
    if (headProto) {
      const origAppend = headProto.append;
      if (typeof origAppend === 'function') {
        headProto.append = function (...nodes) {
          const filtered = nodes.filter((n) => !isSpeculationScript(n));
          if (filtered.length > 0) return origAppend.apply(this, filtered);
          return undefined;
        };
      }

      const origAppendChild = headProto.appendChild;
      if (typeof origAppendChild === 'function') {
        headProto.appendChild = function (node) {
          if (isSpeculationScript(node)) return node;
          return origAppendChild.call(this, node);
        };
      }

      const origInsertBefore = headProto.insertBefore;
      if (typeof origInsertBefore === 'function') {
        headProto.insertBefore = function (node, ref) {
          if (isSpeculationScript(node)) return node;
          return origInsertBefore.call(this, node, ref);
        };
      }
    }
  } catch {
    // Ignore prototype guard failures in restricted realms
  }

  // 2. Force prefers-reduced-motion in visual preview so GSAP renders unpinned, non-overlapping sections
  try {
    const origMatchMedia = typeof window.matchMedia === 'function' ? window.matchMedia.bind(window) : null;
    if (origMatchMedia) {
      window.matchMedia = function (query) {
        const q = String(query || '');
        if (/prefers-reduced-motion\s*:\s*reduce/i.test(q)) {
          return {
            matches: true,
            media: q,
            onchange: null,
            addListener: function () {},
            removeListener: function () {},
            addEventListener: function () {},
            removeEventListener: function () {},
            dispatchEvent: function () { return false; },
          };
        }
        if (/prefers-reduced-motion\s*:\s*no-preference/i.test(q)) {
          return {
            matches: false,
            media: q,
            onchange: null,
            addListener: function () {},
            removeListener: function () {},
            addEventListener: function () {},
            removeEventListener: function () {},
            dispatchEvent: function () { return false; },
          };
        }
        return origMatchMedia(query);
      };
    }
  } catch {
    // Ignore matchMedia guard failures
  }

  function findInteractiveKind(t) {
    if (!t || !(t instanceof Element)) return null;
    if (t.closest('ndt-slot')) return 'slot';
    if (t.closest('ndt-locked, [data-ndt-locked]')) return 'locked';
    if (t.closest('.site-header, .site-footer, #door-menu, .door-menu, .mobile-dock, [data-door-menu]')) return 'chrome';
    if (t.closest('a[data-ndt-attr-href], img[data-ndt-attr-src], img[data-ndt-attr-alt], [data-ndt-attr-placeholder]')) return 'attr';
    if (t.closest('a, area')) return 'link';
    const btn = t.closest('button, summary');
    if (btn && btn.querySelector('ndt-slot, ndt-locked')) return 'slot-wrap';
    return null;
  }

  function dispatchParent(name, detail) {
    try {
      window.parent.dispatchEvent(new CustomEvent(name, { detail }));
    } catch {
      // Ignore cross-context dispatch failures
    }
  }

  document.addEventListener(
    'submit',
    (e) => {
      e.preventDefault();
      e.stopPropagation();
      e.stopImmediatePropagation();
    },
    true
  );

  document.addEventListener(
    'auxclick',
    (e) => {
      const t = e.target instanceof Element ? e.target : null;
      if (t && t.closest('a, area, button')) {
        e.preventDefault();
        e.stopPropagation();
      }
    },
    true
  );

  document.addEventListener(
    'mousedown',
    (e) => {
      const t = e.target instanceof Element ? e.target : null;
      if (!t) return;
      if (t.closest('input[data-ndt-attr-placeholder], textarea[data-ndt-attr-placeholder], a[data-ndt-attr-href]')) {
        e.preventDefault();
      }
    },
    true
  );

  document.addEventListener(
    'click',
    (e) => {
      const t = e.target instanceof Element ? e.target : null;
      if (!t) return;

      const kind = findInteractiveKind(t);
      if (kind !== null || t.closest('a, area')) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
      }

      if (t.closest('input[data-ndt-attr-placeholder], textarea[data-ndt-attr-placeholder]')) {
        try {
          t.blur();
        } catch {
          // ignore
        }
      }

      window.__ndtPendingTarget = t;
      dispatchParent('ndt:iframe-click', { target: t });
    },
    true
  );

  document.addEventListener(
    'keydown',
    (e) => {
      if (e.key === 'Enter') {
        const t = e.target instanceof Element ? e.target : null;
        if (t && t.closest('a, area, button')) {
          e.preventDefault();
        }
      }
    },
    true
  );

  window.addEventListener(
    'scroll',
    () => {
      dispatchParent('ndt:iframe-scroll', {});
    },
    { passive: true }
  );

  function notifyReady() {
    dispatchParent('ndt:iframe-ready', { doc: document, win: window });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', notifyReady, { once: true });
  } else {
    notifyReady();
  }
  window.addEventListener('load', notifyReady, { once: true });
  window.__ndtVisualBridgeActive = true;
})();
