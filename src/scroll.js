import { gsap, ScrollTrigger, ScrollSmoother } from "./motion.js";
import { MODEL_FACTORIES, createProductStage } from "./models.js";
import { initHeroScroll } from "./hero-arc.js";

gsap.registerPlugin(ScrollTrigger, ScrollSmoother);
ScrollTrigger.config({ ignoreMobileResize: true });

export function initScroll() {
  const qs = (selector) => document.querySelector(selector);
  const qsa = (selector) => [...document.querySelectorAll(selector)];

  const serviceItems = qsa(".svc-item");
  const catalogLinks = qsa(".catalog-nav a");

  const states = serviceItems.map(() => ({
    progress: 0,
    shown: 0,
    manual: null,
    stage: null,
    attempted: false,
  }));

  let manualReduced = false;
  let isReduced = false;

  const updateModelState = (index) => {
    const state = states[index];
    state.shown = state.manual ?? (isReduced ? 0.4 : state.progress);
    state.stage?.update(state.shown);
    const toggleBtn = serviceItems[index]?.querySelector(".model-toggle");
    toggleBtn?.setAttribute("aria-pressed", String(state.shown > 0.5));
  };

  const ensureModelStage = (index) => {
    const state = states[index];
    if (state.attempted) return;
    state.attempted = true;

    const item = serviceItems[index];
    const key = item.dataset.service;
    const factory = MODEL_FACTORIES[key];
    const host = item.querySelector(".render-host");
    if (factory && host) {
      const models = { [key]: factory() };
      state.stage = createProductStage(host, models);
      state.stage?.select(key);
    } else {
      state.stage = null;
    }

    host?.addEventListener("gallery:activate", () => {
      state.stage?.refresh();
      updateModelState(index);
    });

    [".product-controls", ".model-toggle"].forEach((selector) => {
      const el = item.querySelector(selector);
      if (el) el.hidden = !state.stage;
    });
    updateModelState(index);
  };

  const lazyObserver = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        ensureModelStage(serviceItems.indexOf(entry.target));
        lazyObserver.unobserve(entry.target);
      });
    },
    { rootMargin: "500px" }
  );

  serviceItems.forEach((item, index) => {
    lazyObserver.observe(item);
    item.querySelector(".model-toggle")?.addEventListener("click", () => {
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
          anticipatePin: isSmootherActive ? 0 : 1,
          firstItemPinVh: context.conditions.desktop ? 0.5 : 1.15, // طول پین سکشن برای پخش انیمیشن جک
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
  let refreshTimer = 0;
  const scheduleRefresh = () => {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => ScrollTrigger.refresh(), 80);
  };
  if (catalogPages || contactEl || quoteForm) {
    const ro = new ResizeObserver(scheduleRefresh);
    if (catalogPages) ro.observe(catalogPages);
    if (contactEl) ro.observe(contactEl);
    if (quoteForm) ro.observe(quoteForm);
  }
}