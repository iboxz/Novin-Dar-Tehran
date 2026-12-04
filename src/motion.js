import {
  gsap,
  ScrollTrigger,
  ScrollToPlugin,
  ScrollSmoother,
} from "./vendor/libs.js";

gsap.registerPlugin(ScrollTrigger, ScrollToPlugin);
ScrollTrigger.config({ ignoreMobileResize: true });

export { gsap, ScrollTrigger, ScrollToPlugin, ScrollSmoother };

/**
 * منحنی‌ها و زمان‌بندی استاندارد برند نوین درب تهران
 * حس حرکت مکانیکی دقیق: شروع نرم، نشست قاطع (بدون لرزش اضافه)
 */
export const MOTION_EASE = {
  door: "cubic-bezier(0.76, 0, 0.24, 1)",
  reveal: "cubic-bezier(0.16, 1, 0.3, 1)",
  tactile: "power2.out",
};

export const MOTION_DUR = {
  fast: 0.22,
  base: 0.42,
  door: 0.72,
  slow: 0.9,
};

export const MEDIA_QUERIES = {
  desktop: "(min-width: 64em)",
  mobile: "(max-width: 63.99em)",
  fineHover: "(hover: hover) and (pointer: fine)",
  reduced: "(prefers-reduced-motion: reduce)",
};

export function isMotionReduced() {
  return (
    matchMedia(MEDIA_QUERIES.reduced).matches ||
    document.documentElement.classList.contains("motion-paused")
  );
}

/**
 * جداسازی کلمه‌به‌کلمه برای ورود ماسک‌دار تیترها (بدون شکستن ساختار <em>)
 */
export function splitWords(rootEl) {
  if (!rootEl || rootEl.dataset.wordsSplit === "true") {
    return [...(rootEl?.querySelectorAll(".word-inner") || [])];
  }

  const inners = [];
  const walker = document.createTreeWalker(rootEl, NodeFilter.SHOW_TEXT);
  const textNodes = [];
  let currentNode;
  while ((currentNode = walker.nextNode())) {
    if (currentNode.nodeValue && currentNode.nodeValue.trim()) {
      textNodes.push(currentNode);
    }
  }

  textNodes.forEach((textNode) => {
    const parts = textNode.nodeValue.split(/(\s+)/);
    const fragment = document.createDocumentFragment();

    parts.forEach((part) => {
      if (!part) return;
      if (/^\s+$/.test(part)) {
        fragment.append(document.createTextNode(part));
        return;
      }

      const mask = document.createElement("span");
      mask.className = "word-mask";

      const inner = document.createElement("span");
      inner.className = "word-inner";
      inner.textContent = part;

      mask.append(inner);
      fragment.append(mask);
      inners.push(inner);
    });

    textNode.replaceWith(fragment);
  });

  rootEl.dataset.wordsSplit = "true";
  return inners;
}

/**
 * افکت مگنتیک ملایم فقط برای دسکتاپ با پوینتر دقیق
 */
export function createMagnetic(el, { strength = 0.24, maxOffset = 10 } = {}) {
  if (!el) return () => {};
  const canHover = matchMedia(MEDIA_QUERIES.fineHover).matches;
  if (!canHover || isMotionReduced()) return () => {};

  const xTo = gsap.quickTo(el, "x", { duration: 0.32, ease: MOTION_EASE.tactile });
  const yTo = gsap.quickTo(el, "y", { duration: 0.32, ease: MOTION_EASE.tactile });

  const onEnter = () => {
    el.style.willChange = "transform";
  };

  const onMove = (event) => {
    if (isMotionReduced()) return;
    const rect = el.getBoundingClientRect();
    const dx = (event.clientX - (rect.left + rect.width / 2)) * strength;
    const dy = (event.clientY - (rect.top + rect.height / 2)) * strength;
    xTo(Math.max(-maxOffset, Math.min(maxOffset, dx)));
    yTo(Math.max(-maxOffset, Math.min(maxOffset, dy)));
  };

  const onLeave = () => {
    xTo(0);
    yTo(0);
    gsap.delayedCall(0.34, () => {
      el.style.willChange = "";
    });
  };

  el.addEventListener("pointerenter", onEnter);
  el.addEventListener("pointermove", onMove);
  el.addEventListener("pointerleave", onLeave);

  return () => {
    el.removeEventListener("pointerenter", onEnter);
    el.removeEventListener("pointermove", onMove);
    el.removeEventListener("pointerleave", onLeave);
    gsap.set(el, { clearProps: "x,y" });
    el.style.willChange = "";
  };
}

/**
 * افکت «text roll» کلمه‌ای روی لینک‌ها (متن به بالا می‌رود و کپی دوم از پایین می‌آید)
 */
export function initTextRoll(el) {
  if (!el) return () => {};
  const label = el.textContent.trim();
  if (!label) return () => {};

  if (el.dataset.rollInit !== "true") {
    const mask = document.createElement("span");
    mask.className = "roll-mask";

    const track = document.createElement("span");
    track.className = "roll-track";

    const primary = document.createElement("span");
    primary.className = "roll-copy";
    primary.textContent = label;

    const clone = document.createElement("span");
    clone.className = "roll-copy roll-copy--clone";
    clone.setAttribute("aria-hidden", "true");
    clone.textContent = label;

    track.append(primary, clone);
    mask.append(track);
    el.replaceChildren(mask);
    el.dataset.rollInit = "true";
  }

  const track = el.querySelector(".roll-track");
  if (!track || !matchMedia(MEDIA_QUERIES.fineHover).matches || isMotionReduced()) {
    return () => {};
  }

  const onEnter = () => {
    if (isMotionReduced()) return;
    track.style.willChange = "transform";
    gsap.to(track, {
      yPercent: -50,
      duration: 0.34,
      ease: MOTION_EASE.reveal,
      overwrite: "auto",
    });
  };

  const onLeave = () => {
    gsap.to(track, {
      yPercent: 0,
      duration: 0.28,
      ease: MOTION_EASE.tactile,
      overwrite: "auto",
      onComplete: () => {
        track.style.willChange = "";
      },
    });
  };

  el.addEventListener("pointerenter", onEnter);
  el.addEventListener("pointerleave", onLeave);
  el.addEventListener("focus", onEnter);
  el.addEventListener("blur", onLeave);

  return () => {
    el.removeEventListener("pointerenter", onEnter);
    el.removeEventListener("pointerleave", onLeave);
    el.removeEventListener("focus", onEnter);
    el.removeEventListener("blur", onLeave);
    gsap.set(track, { yPercent: 0 });
    track.style.willChange = "";
  };
}

export const SMOOTH_SCROLL_SPEED = 0.55;
const SMOOTHER_MIN_LOGICAL_PROCESSORS = 16;
const SMOOTHER_MIN_MEMORY_GB = 8;

export function isDesktopSmootherEligible() {
  if (typeof window === "undefined" || typeof navigator === "undefined") {
    return false;
  }

  const logicalProcessors = Number(navigator.hardwareConcurrency);
  const memory = Number(navigator.deviceMemory);
  const hasLogicalProcessorCount =
    Number.isFinite(logicalProcessors) && logicalProcessors > 0;
  const hasMemory = Number.isFinite(memory) && memory > 0;
  // Require evidence of strong hardware and reject any reported low-end limit.
  const hasHighPerformanceHardware =
    (hasLogicalProcessorCount || hasMemory) &&
    (!hasLogicalProcessorCount ||
      logicalProcessors >= SMOOTHER_MIN_LOGICAL_PROCESSORS) &&
    (!hasMemory || memory >= SMOOTHER_MIN_MEMORY_GB);

  return (
    !isMotionReduced() &&
    matchMedia(MEDIA_QUERIES.desktop).matches &&
    matchMedia(MEDIA_QUERIES.fineHover).matches &&
    hasHighPerformanceHardware
  );
}

/**
 * ایجاد خودکار #smooth-wrapper و #smooth-content در صفحاتی که در HTML استاتیک ندارند
 * تا هدر، منوی کشویی و داک موبایل بیرون از کانتینر transform باقی بمانند.
 */
export function ensureSmoothWrapper() {
  if (typeof document === "undefined") return null;
  const existingWrapper = document.getElementById("smooth-wrapper");
  const existingContent = document.getElementById("smooth-content");
  if (existingWrapper && existingContent) {
    return { wrapper: existingWrapper, content: existingContent };
  }

  const main = document.querySelector("main");
  if (!main || !main.parentNode) return null;

  const wrapper = document.createElement("div");
  wrapper.id = "smooth-wrapper";

  const content = document.createElement("div");
  content.id = "smooth-content";

  main.before(wrapper);
  wrapper.append(content);
  content.append(main);

  const footer = document.querySelector(".site-footer");
  if (footer && !content.contains(footer)) {
    content.append(footer);
  }

  return { wrapper, content };
}

/**
 * موقعیت اسکرول فعلی با اولویت ScrollSmoother فعال
 */
export function getCurrentScrollY() {
  return ScrollSmoother.get()?.scrollTop() ?? window.scrollY;
}

/**
 * اسکرول برنامه‌ای بدون جیتر:
 * حین حرکت با ScrollToPlugin نرمی اسموثر موقتاً کاهش می‌یابد تا اسکرول‌بار و محتوا هم‌گام بمانند.
 */
export function scrollToY(getY, { onDone, isRetry = false, immediate = false } = {}) {
  const smoother = ScrollSmoother.get();
  const maxScroll = Math.max(0, ScrollTrigger.maxScroll(window) || document.documentElement.scrollHeight - window.innerHeight);
  const clampY = (v) => Math.min(maxScroll, Math.max(0, v));
  const rawY = typeof getY === "function" ? getY() : Number(getY);
  const y = clampY(Number.isFinite(rawY) ? rawY : 0);
  const reduced = immediate || isMotionReduced();

  if (reduced) {
    gsap.killTweensOf(window);
    window.scrollTo({ top: y, behavior: "auto" });
    onDone?.();
    return;
  }

  const dist = Math.abs(y - window.scrollY);
  const restoreSmooth = () => smoother?.smooth(SMOOTH_SCROLL_SPEED);
  if (!isRetry && smoother) smoother.smooth(0.05);

  gsap.to(window, {
    scrollTo: { y, autoKill: true },
    duration: isRetry ? 0.24 : Math.min(1.35, Math.max(0.45, dist / 2800)),
    ease: "power2.inOut",
    overwrite: true,
    onComplete() {
      const targetNow = typeof getY === "function" ? clampY(getY()) : y;
      if (!isRetry && Math.abs(targetNow - window.scrollY) > 6) {
        scrollToY(getY, { onDone, isRetry: true });
        return;
      }
      restoreSmooth();
      onDone?.();
    },
    onInterrupt: restoreSmooth,
  });
}

/**
 * اسکرول روان به المان هدف (هم‌ساز با هدر ثابت و ScrollSmoother)
 */
export function scrollToElement(el, { offset = 104, onDone } = {}) {
  if (!el) return;
  const resolveY = () => {
    const smoother = ScrollSmoother.get();
    if (smoother) return smoother.offset(el, `top ${offset}px`);
    return el.getBoundingClientRect().top + window.scrollY - offset;
  };
  scrollToY(resolveY, { onDone });
}

/**
 * اسکرول روان به بالا با ScrollToPlugin و هماهنگی با ScrollSmoother
 */
export function scrollToTop(reduced = isMotionReduced()) {
  scrollToY(0, { immediate: reduced });
}

