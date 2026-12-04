import { gsap, ScrollTrigger, ScrollSmoother } from "./motion.js";
import { MODEL_FACTORIES, createProductStage } from "./models.js";
import { initHeroScroll } from "./hero-arc.js";
import { GALLERY_IMAGES, GALLERY_IMAGES_EN } from "./gallery.js";
import { getPerfConfig, markReadyMilestone, startFrameBudgetMonitor } from "./perf.js";

gsap.registerPlugin(ScrollTrigger);
ScrollTrigger.config({ ignoreMobileResize: true });

export function initScroll() {
  const qs = (selector) => document.querySelector(selector);
  const qsa = (selector) => [...document.querySelectorAll(selector)];

  const isEn = document.documentElement.lang?.toLowerCase().startsWith("en");
  const galleryMap = isEn ? GALLERY_IMAGES_EN : GALLERY_IMAGES;

  const serviceItems = qsa(".svc-item");
  const catalogLinks = qsa(".catalog-nav a");

  const states = serviceItems.map(() => ({
    progress: 0,
    shown: 0,
    rotationY: 0,
    manual: null,
    stage: null,
    photoFallback: false,
  }));

  const activePool = [];
  const intersectingIndices = new Set();
  let manualReduced = false;
  let isReduced = false;

  const updateModelState = (index) => {
    const state = states[index];
    if (!state) return;
    state.shown = state.manual ?? (isReduced ? 0.4 : state.progress);
    state.stage?.update(state.shown);
    const toggleBtn = serviceItems[index]?.querySelector(".model-toggle");
    toggleBtn?.setAttribute("aria-pressed", String(state.shown > 0.5));
  };

  const applyPhotoFallback = (index) => {
    const item = serviceItems[index];
    const state = states[index];
    if (!item || !state) return;
    const key = item.dataset.service;
    const host = item.querySelector(".render-host");
    if (!host) return;

    if (state.stage) {
      state.rotationY = state.stage.getRotationY?.() ?? state.rotationY;
      state.stage.dispose?.();
      state.stage = null;
      const poolIdx = activePool.indexOf(index);
      if (poolIdx !== -1) activePool.splice(poolIdx, 1);
    }

    const firstImg = galleryMap[key]?.[0];
    if (firstImg && !host.querySelector(".model-photo-fallback")) {
      const wire = host.querySelector(".wire-fallback");
      if (wire) wire.style.display = "none";
      const img = document.createElement("img");
      img.className = "model-photo-fallback";
      img.src = new URL(`../assets/projects-images/${firstImg.src}`, import.meta.url).href;
      img.alt = firstImg.alt || firstImg.title || "";
      img.loading = index === 0 ? "eager" : "lazy";
      img.decoding = "async";
      img.draggable = false;
      host.append(img);
    }

    host.dataset.rendering = "photo";
    state.photoFallback = true;
    [".product-controls", ".model-toggle"].forEach((selector) => {
      const el = item.querySelector(selector);
      if (el) el.hidden = true;
    });

    if (index === 0) markReadyMilestone("firstStage");
  };

  const evictFarthestIdle = (keepIndex) => {
    let victimPos = -1;
    let maxDist = -1;
    for (let i = 0; i < activePool.length; i++) {
      const idx = activePool[i];
      if (idx === keepIndex || intersectingIndices.has(idx)) continue;
      const dist = keepIndex >= 0 ? Math.abs(idx - keepIndex) : 0;
      if (dist > maxDist) {
        maxDist = dist;
        victimPos = i;
      }
    }
    if (victimPos === -1) return false;
    const victimIndex = activePool.splice(victimPos, 1)[0];
    const victimState = states[victimIndex];
    if (victimState?.stage) {
      victimState.rotationY = victimState.stage.getRotationY?.() ?? victimState.rotationY;
      victimState.stage.dispose?.();
      victimState.stage = null;
    }
    return true;
  };

  const evictPoolIfNeeded = (keepIndex) => {
    const maxActive = Math.max(2, getPerfConfig().maxActiveModels || 3);
    while (activePool.length > maxActive) {
      // Never evict an intersecting/visible stage while on screen
      if (!evictFarthestIdle(keepIndex)) break;
    }
  };

  const ensureModelStage = (index) => {
    if (index < 0 || index >= serviceItems.length) return;
    const state = states[index];
    const item = serviceItems[index];
    const key = item.dataset.service;
    const host = item.querySelector(".render-host");
    if (!host) {
      if (index === 0) markReadyMilestone("firstStage");
      return;
    }

    const perfCfg = getPerfConfig();
    if (!perfCfg.enable3D) {
      applyPhotoFallback(index);
      return;
    }

    if (state.stage && state.stage.isLost?.()) {
      state.rotationY = state.stage.getRotationY?.() ?? state.rotationY;
      state.stage.dispose?.();
      state.stage = null;
      const poolPos = activePool.indexOf(index);
      if (poolPos !== -1) activePool.splice(poolPos, 1);
    }

    // If stage is already live, bump LRU recency and refresh dimensions/frame
    if (state.stage) {
      const poolPos = activePool.indexOf(index);
      if (poolPos !== -1) {
        activePool.splice(poolPos, 1);
        activePool.push(index);
      }
      state.stage.refresh?.();
      updateModelState(index);
      if (index === 0) markReadyMilestone("firstStage");
      return;
    }

    const factory = MODEL_FACTORIES[key];
    if (factory) {
      const wire = host.querySelector(".wire-fallback");
      if (wire) wire.style.display = "";
      host.querySelector(".model-photo-fallback")?.remove();
      state.photoFallback = false;

      const models = { [key]: factory() };
      let stage = createProductStage(host, models, {
        initialRotationY: state.rotationY,
        onContextLost: () => {
          state.stage = null;
          const pos = activePool.indexOf(index);
          if (pos !== -1) activePool.splice(pos, 1);
          if (intersectingIndices.has(index)) {
            applyPhotoFallback(index);
          }
        },
      });
      if (!stage && evictFarthestIdle(index)) {
        stage = createProductStage(host, { [key]: factory() }, {
          initialRotationY: state.rotationY,
          onContextLost: () => {
            state.stage = null;
            const pos = activePool.indexOf(index);
            if (pos !== -1) activePool.splice(pos, 1);
          },
        });
      }
      state.stage = stage;
      state.stage?.select(key);
    }

    if (!state.stage) {
      applyPhotoFallback(index);
      return;
    }

    activePool.push(index);
    evictPoolIfNeeded(index);

    if (host.dataset.galleryListener !== "1") {
      host.dataset.galleryListener = "1";
      host.addEventListener("gallery:activate", () => {
        ensureModelStage(index);
        state.stage?.refresh();
        updateModelState(index);
      });
    }

    [".product-controls", ".model-toggle"].forEach((selector) => {
      const el = item.querySelector(selector);
      if (el) el.hidden = !state.stage;
    });
    updateModelState(index);

    if (index === 0) markReadyMilestone("firstStage");
  };

  const lazyObserver = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        const idx = serviceItems.indexOf(entry.target);
        if (idx === -1) return;
        if (entry.isIntersecting) {
          intersectingIndices.add(idx);
          ensureModelStage(idx);
        } else {
          intersectingIndices.delete(idx);
        }
      });
    },
    { rootMargin: "420px 0px" }
  );

  serviceItems.forEach((item, index) => {
    lazyObserver.observe(item);
    item.querySelector(".model-toggle")?.addEventListener("click", () => {
      ensureModelStage(index);
      const state = states[index];
      const nextValue = state.shown > 0.5 ? 0 : 1;
      state.manual = state.shown;
      gsap.to(state, {
        manual: nextValue,
        duration: isReduced ? 0 : 0.8,
        ease: "power2.inOut",
        overwrite: "auto",
        onUpdate: () => updateModelState(index),
      });
    });
  });

  // React to runtime performance tier drops (e.g. if ultra-low fallback triggers)
  window.addEventListener("ndt:perftierchange", (e) => {
    const nextCfg = e.detail || getPerfConfig();
    if (!nextCfg.enable3D) {
      serviceItems.forEach((_, idx) => applyPhotoFallback(idx));
    } else {
      evictPoolIfNeeded(activePool[activePool.length - 1] ?? -1);
    }
  });

  // Prepare stage 0 (first visible catalog product or photo fallback) immediately for splash sync
  if (serviceItems.length) {
    ensureModelStage(0);
  } else {
    markReadyMilestone("firstStage");
  }

  qsa("[data-consult]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const select = qs("#service-type");
      if (!select) return;
      select.value = btn.dataset.consult;
      select.dispatchEvent(new Event("input", { bubbles: true }));
    });
  });

  const NAV_OFFSET = 104;

  // موقعیت واقعی اسکرول برای رسیدن به یک عنصر.
  // سکشن #services پین شده است؛ پس مختصات داخل آن بسته به فاز پین (قبل/حین/بعد) فرق می‌کند.
  // محصولات را نسبت به نقطهٔ «آزاد شدن پین» حساب می‌کنیم که همیشه ثابت است.
  const getTargetY = (el, offset = NAV_OFFSET) => {
    const services = qs("#services");
    const unpinY = window.__servicesUnpinY?.();
    if (services && unpinY != null && services.contains(el)) {
      const delta =
        el.getBoundingClientRect().top - services.getBoundingClientRect().top;
      return unpinY + delta - offset;
    }
    const activeSmoother = ScrollSmoother.get();
    if (activeSmoother) return activeSmoother.offset(el, `top ${offset}px`);
    return el.getBoundingClientRect().top + window.scrollY - offset;
  };

  window.__onServicesAnchor = () => ensureModelStage(0);
  window.__resolveHomeAnchorY = (target, _link, offset = NAV_OFFSET) => () =>
    getTargetY(target, offset);

  const catalogNav = qs(".catalog-nav");
  const setActiveCatalogItem = (activeIndex) => {
    catalogNav?.style.setProperty("--i", String(activeIndex));
    catalogNav?.style.setProperty("--n", String(catalogLinks.length));
    catalogLinks.forEach((link, idx) => {
      link.setAttribute("aria-current", String(idx === activeIndex));
      link.toggleAttribute("data-passed", idx < activeIndex);
    });
  };

  const mm = gsap.matchMedia();

  const buildScrollTriggers = () => {
    mm.revert();
    states.forEach((state) => {
      gsap.killTweensOf(state);
      state.manual = null;
    });

    mm.add(
      {
        desktop: "(min-width:64em)",
        mobile: "(max-width:63.99em)",
        reduced: "(prefers-reduced-motion:reduce)",
      },
      (context) => {
        isReduced = context.conditions.reduced;
        document.documentElement.classList.toggle("motion-paused", isReduced);
        const isSmootherActive = Boolean(ScrollSmoother.get());

        const heroCleanup = initHeroScroll(gsap, ScrollTrigger, isReduced, {
          desktop: context.conditions.desktop,
          smootherActive: isSmootherActive,
          anticipatePin: isSmootherActive ? 0 : 1,
          firstItemPinVh: 0.5, // Give the first-item scroll animation half a viewport on every device.
          onApproachServices: () => ensureModelStage(0),
          onFirstItemProgress: (p) => {
            ensureModelStage(0);
            gsap.to(states[0], {
              progress: p,
              duration: context.conditions.desktop ? 0.35 : 0.12,
              ease: "power1.out",
              overwrite: "auto",
              onUpdate: () => updateModelState(0),
            });
          },
        });

        let activeIndex = 0;
        const isDesktop = context.conditions.desktop;
        const pinnedContainer = !isReduced ? "#services" : undefined;

        serviceItems.forEach((item, idx) => {
          const trigger = ScrollTrigger.create({
            trigger: item,
            pinnedContainer,
            start: "top 48%",
            end: "bottom 48%",
            onToggle(self) {
              if (self.isActive) {
                setActiveCatalogItem(idx);
                ensureModelStage(idx);
              } else {
                states[idx].manual = null;
              }
            },
          });

          if (trigger.isActive || trigger.progress === 1) {
            activeIndex = idx;
          }

          if (!isReduced && idx !== 0) {
            // آیتم اول (جک) در بازهٔ پین سکشن خدمات انیمیت می‌شود، نه با اسکرول عادی
            gsap.fromTo(
              states[idx],
              { progress: 0 },
              {
                progress: 1,
                ease: "none",
                scrollTrigger: {
                  trigger: item,
                  pinnedContainer,
                  start: isDesktop ? "top 80%" : "top 85%",
                  end: isDesktop ? "bottom 35%" : "bottom 25%",
                  scrub: 0.65,
                  onEnter: () => ensureModelStage(idx),
                  onEnterBack: () => ensureModelStage(idx),
                  onUpdate: () => {
                    if (!states[idx].stage && !states[idx].photoFallback) {
                      ensureModelStage(idx);
                    }
                  },
                },
                onUpdate: () => updateModelState(idx),
              }
            );

            gsap.fromTo(
              item.querySelector(".product-stage"),
              {
                y: isDesktop ? 65 : 34,
                rotationX: isDesktop ? -6 : -4,
                opacity: 0.5,
              },
              {
                y: 0,
                rotationX: 0,
                opacity: 1,
                ease: "none",
                scrollTrigger: {
                  trigger: item,
                  pinnedContainer,
                  start: "top bottom",
                  end: isDesktop ? "top 38%" : "top 45%",
                  scrub: 0.7,
                  onEnter: () => ensureModelStage(idx),
                  onEnterBack: () => ensureModelStage(idx),
                },
              }
            );
          }

          updateModelState(idx);
        });

        setActiveCatalogItem(activeIndex);

        if (!isReduced) {
          qsa(
            "#about .section-head, #contact .section-head, #credentials .section-head, .card, .stat"
          ).forEach((el) => {
            gsap.from(el, {
              y: isDesktop ? 15 : 12,
              opacity: 0,
              duration: 0.4,
              scrollTrigger: { trigger: el, start: "top 94%", once: true },
              clearProps: "transform,opacity",
            });
          });
        }

        return () => {
          heroCleanup?.();
        };
      }
    );

    ScrollTrigger.sort();
    ScrollTrigger.refresh();
  };

  document.documentElement.classList.add("gsap-ready");
  buildScrollTriggers();

  document.fonts.ready.then(() => ScrollTrigger.refresh());
  window.addEventListener("load", () => ScrollTrigger.refresh(), { once: true });

  const catalogPages = qs(".catalog-pages");
  const contactEl = qs("#contact");
  const quoteForm = qs("#quote-form");
  const observedSizes = new WeakMap();
  let refreshTimer = 0;
  const scheduleRefresh = (entries) => {
    let changed = false;
    for (const entry of entries) {
      const h = Math.round(entry.contentRect.height);
      const w = Math.round(entry.contentRect.width);
      const prev = observedSizes.get(entry.target);
      if (!prev || Math.abs(prev.h - h) > 1 || Math.abs(prev.w - w) > 1) {
        observedSizes.set(entry.target, { w, h });
        changed = true;
      }
    }
    if (!changed) return;
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => ScrollTrigger.refresh(), 140);
  };
  if (catalogPages || contactEl || quoteForm) {
    const ro = new ResizeObserver(scheduleRefresh);
    [catalogPages, contactEl, quoteForm].forEach((el) => {
      if (el) {
        observedSizes.set(el, { w: el.clientWidth, h: el.clientHeight });
        ro.observe(el);
      }
    });
  }

  startFrameBudgetMonitor();
}
