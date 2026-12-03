import {
  gsap,
  ScrollTrigger,
  MOTION_EASE,
  MOTION_DUR,
  isMotionReduced,
  getCurrentScrollY,
  scrollToElement,
} from "./motion.js";

const FA_DIGITS = "۰۱۲۳۴۵۶۷۸۹";
const EN_DIGITS_MAP = {
  "۰": "0",
  "۱": "1",
  "۲": "2",
  "۳": "3",
  "۴": "4",
  "۵": "5",
  "۶": "6",
  "۷": "7",
  "۸": "8",
  "۹": "9",
  "٠": "0",
  "١": "1",
  "٢": "2",
  "٣": "3",
  "٤": "4",
  "٥": "5",
  "٦": "6",
  "٧": "7",
  "٨": "8",
  "٩": "9",
};

const toFa = (n) => String(n).replace(/\d/g, (d) => FA_DIGITS[Number(d)]);
const toEnDigits = (v) =>
  String(v || "").replace(/[۰-۹٠-٩]/g, (d) => EN_DIGITS_MAP[d] ?? d);

const normalizeSearch = (v) =>
  String(v || "")
    .trim()
    .toLowerCase()
    .replaceAll("ي", "ی")
    .replaceAll("ك", "ک");

const clamp = (val, min, max) => Math.min(max, Math.max(min, val));

function initArticlesReveal() {
  const targets = [...document.querySelectorAll(".article-card, .article-topic-link")];
  if (!targets.length) return;

  if (isMotionReduced()) {
    gsap.set(targets, { clearProps: "opacity,transform" });
    return;
  }

  ScrollTrigger.batch(targets, {
    start: "top 92%",
    once: true,
    onEnter: (batch) => {
      gsap.from(batch, {
        y: 16,
        opacity: 0,
        duration: MOTION_DUR.base,
        stagger: 0.06,
        ease: MOTION_EASE.reveal,
        clearProps: "transform,opacity",
      });
    },
  });
}

function getCardDateScore(card) {
  const dt = card.querySelector("time[datetime]")?.getAttribute("datetime") || "";
  const ts = Date.parse(dt);
  return Number.isFinite(ts) ? ts : 0;
}

function getCardMinutes(card) {
  const spans = [...card.querySelectorAll(".article-card-meta span")];
  for (let i = spans.length - 1; i >= 0; i -= 1) {
    const raw = toEnDigits(spans[i].textContent || "");
    const m = raw.match(/(\d+)\s*دقیقه/);
    if (m) return Number(m[1]) || 0;
  }
  return 999;
}

function initArticlesCatalog() {
  const root = document.querySelector("[data-articles-page]");
  if (!root) return;

  const filterBtns = [...root.querySelectorAll("[data-filter]")];
  const sortBtns = [...root.querySelectorAll("[data-sort]")];
  const cards = [...root.querySelectorAll(".article-card")];
  const gridContainer = root.querySelector(".article-grid");
  const searchInput = root.querySelector("#article-search-input");
  const clearBtn = root.querySelector("[data-search-clear]");
  const countEl = root.querySelector("[data-articles-count]");
  const emptyBox = root.querySelector("#articles-empty");
  const resetBtn = root.querySelector("[data-articles-reset]");
  const liveRegion = root.querySelector("[data-filter-live]");
  if (!cards.length) return;

  const gridCards = gridContainer
    ? [...gridContainer.querySelectorAll(":scope > .article-card")]
    : [];
  gridCards.forEach((card, idx) => {
    card.dataset.sortIndex = String(idx);
  });

  const validCats = new Set(filterBtns.map((b) => b.dataset.filter || "all"));
  const params = new URLSearchParams(window.location.search);
  const initialParam = params.get("category") || "all";
  let activeCategory = validCats.has(initialParam) ? initialParam : "all";
  let activeSort = "latest";
  let searchQuery = "";
  let searchTimer = 0;

  const syncUrlCategory = () => {
    const nextUrl = new URL(window.location.href);
    if (activeCategory === "all") nextUrl.searchParams.delete("category");
    else nextUrl.searchParams.set("category", activeCategory);
    window.history.replaceState(null, "", `${nextUrl.pathname}${nextUrl.search}${nextUrl.hash}`);
  };

  const syncSortOrder = () => {
    if (!gridContainer || gridCards.length < 2) return;
    const sorted = [...gridCards].sort((a, b) => {
      if (activeSort === "shortest") {
        const diff = getCardMinutes(a) - getCardMinutes(b);
        if (diff !== 0) return diff;
      }
      const dateDiff = getCardDateScore(b) - getCardDateScore(a);
      if (dateDiff !== 0) return dateDiff;
      return Number(a.dataset.sortIndex || 0) - Number(b.dataset.sortIndex || 0);
    });
    sorted.forEach((card) => gridContainer.appendChild(card));
  };

  const syncClearButton = () => {
    if (!clearBtn || !searchInput) return;
    clearBtn.hidden = searchInput.value.trim().length === 0;
  };

  const syncDom = () => {
    syncSortOrder();

    const query = normalizeSearch(searchQuery);
    let shown = 0;
    cards.forEach((card) => {
      const cats = (card.dataset.category || "").split(/\s+/);
      const catOk = activeCategory === "all" || cats.includes(activeCategory);
      const text = query
        ? normalizeSearch(
            `${card.querySelector(".article-card-title")?.textContent || ""} ${
              card.querySelector(".article-card-excerpt")?.textContent || ""
            }`
          )
        : "";
      const match = catOk && (!query || text.includes(query));
      card.hidden = !match;
      if (match) shown += 1;
    });

    filterBtns.forEach((btn) => {
      btn.setAttribute("aria-pressed", String((btn.dataset.filter || "all") === activeCategory));
    });

    sortBtns.forEach((btn) => {
      btn.setAttribute("aria-pressed", String((btn.dataset.sort || "latest") === activeSort));
    });

    if (countEl) {
      countEl.textContent =
        shown === cards.length
          ? `${toFa(shown)} مقاله`
          : `نمایش ${toFa(shown)} از ${toFa(cards.length)} مقاله`;
    }

    if (emptyBox) emptyBox.hidden = shown > 0;
    if (liveRegion) {
      liveRegion.textContent = shown
        ? `نمایش ${toFa(shown)} مقاله`
        : "مقاله‌ای مطابق جستجو یا دسته‌بندی انتخاب‌شده یافت نشد.";
    }
    syncClearButton();
    ScrollTrigger.refresh();
  };

  const applyUpdate = ({ animate = false, syncUrl = false } = {}) => {
    if (syncUrl) syncUrlCategory();
    if (animate && typeof document.startViewTransition === "function" && !isMotionReduced()) {
      document.startViewTransition(syncDom);
    } else {
      syncDom();
    }
  };

  filterBtns.forEach((btn) => {
    btn.addEventListener("click", () => {
      activeCategory = btn.dataset.filter || "all";
      applyUpdate({ animate: true, syncUrl: true });
      if (matchMedia("(max-width: 63.99em)").matches) {
        btn.scrollIntoView({
          behavior: isMotionReduced() ? "auto" : "smooth",
          block: "nearest",
          inline: "center",
        });
      }
    });
  });

  sortBtns.forEach((btn) => {
    btn.addEventListener("click", () => {
      const nextSort = btn.dataset.sort || "latest";
      if (nextSort === activeSort) return;
      activeSort = nextSort;
      applyUpdate({ animate: true });
    });
  });

  searchInput?.addEventListener(
    "input",
    () => {
      syncClearButton();
      window.clearTimeout(searchTimer);
      searchTimer = window.setTimeout(() => {
        searchQuery = searchInput.value;
        applyUpdate({ animate: false });
      }, 140);
    },
    { passive: true }
  );

  clearBtn?.addEventListener("click", () => {
    window.clearTimeout(searchTimer);
    if (searchInput) {
      searchInput.value = "";
      searchInput.focus();
    }
    searchQuery = "";
    applyUpdate({ animate: false });
  });

  resetBtn?.addEventListener("click", () => {
    window.clearTimeout(searchTimer);
    activeCategory = "all";
    activeSort = "latest";
    searchQuery = "";
    if (searchInput) searchInput.value = "";
    applyUpdate({ animate: true, syncUrl: true });
    (filterBtns[0] || searchInput)?.focus();
  });

  applyUpdate({ animate: false });
}

function getArticleTotalMinutes(root) {
  const attr = Number(root.dataset.readingMinutes || 0);
  if (attr > 0) return attr;
  const spans = [...root.querySelectorAll(".article-detail-meta span")];
  for (const sp of spans) {
    const m = toEnDigits(sp.textContent || "").match(/(\d+)\s*دقیقه/);
    if (m) return Number(m[1]) || 6;
  }
  return 6;
}

function getPlainTocTitle(linkEl) {
  const spans = linkEl.querySelectorAll("span");
  if (spans.length >= 2) return spans[1].textContent?.trim() || linkEl.textContent?.trim() || "";
  return linkEl.textContent?.trim() || "";
}

const SVG_NS = "http://www.w3.org/2000/svg";

function buildIconSvg(spec, className = "") {
  const svg = document.createElementNS(SVG_NS, "svg");
  svg.setAttribute("viewBox", "0 0 24 24");
  svg.setAttribute("aria-hidden", "true");
  if (className) svg.setAttribute("class", className);
  spec.forEach((node) => {
    if (node.tag === "circle") {
      const c = document.createElementNS(SVG_NS, "circle");
      c.setAttribute("cx", String(node.cx));
      c.setAttribute("cy", String(node.cy));
      c.setAttribute("r", String(node.r));
      svg.appendChild(c);
    } else {
      const p = document.createElementNS(SVG_NS, "path");
      p.setAttribute("d", node.d);
      svg.appendChild(p);
    }
  });
  return svg;
}

const SIZE_ICON_SPECS = {
  sm: { label: "اندازه متن کوچک", title: "متن کوچک", nodes: [{ tag: "path", d: "M4 9h9M8.5 9v9M15 13h5" }] },
  md: { label: "اندازه متن عادی", title: "متن عادی", nodes: [{ tag: "path", d: "M5 6h14M12 6v12M9.5 18h5" }] },
  lg: { label: "اندازه متن بزرگ", title: "متن بزرگ", nodes: [{ tag: "path", d: "M4 5h11M9.5 5v14M16 12h4M18 10v4" }] },
};

const MOON_ICON_NODES = [{ tag: "path", d: "M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z" }];
const SUN_ICON_NODES = [
  { tag: "circle", cx: 12, cy: 12, r: 4 },
  { tag: "path", d: "M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" },
];
const PRINT_ICON_NODES = [
  { tag: "path", d: "M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z" },
];

function initArticleDetail() {
  const root = document.querySelector("[data-article-detail]");
  if (!root) return;

  const totalMinutes = getArticleTotalMinutes(root);
  const proseEl = root.querySelector(".article-prose");
  const bodyBand = root.querySelector(".article-body-band");
  const tocNav = root.querySelector(".article-toc");
  const tocLinks = [...root.querySelectorAll(".article-toc-list a[href^='#']")];
  const progressFill = root.querySelector("[data-reading-progress-fill]");
  const pctEl = root.querySelector("[data-reading-pct]");
  const remEl = root.querySelector("[data-reading-remaining]");

  // Font scale preference persistence
  const STORAGE_KEY = "ndt_article_fs";
  const STORAGE_THEME_KEY = "ndt_article_theme";
  let currentScale = "sm";
  let currentTheme = "light";
  try {
    const savedScale = window.localStorage.getItem(STORAGE_KEY);
    if (savedScale === "sm" || savedScale === "md" || savedScale === "lg") currentScale = savedScale;
    const savedTheme = window.localStorage.getItem(STORAGE_THEME_KEY);
    if (savedTheme === "dark" || savedTheme === "light") currentTheme = savedTheme;
  } catch {
    // ignore storage restriction
  }

  const applyFontScale = (scale, { persist = true } = {}) => {
    currentScale = scale;
    root.dataset.fontScale = scale;
    root.querySelectorAll("[data-reader-size]").forEach((btn) => {
      btn.setAttribute("aria-pressed", String(btn.dataset.readerSize === scale));
    });
    if (persist) {
      try {
        window.localStorage.setItem(STORAGE_KEY, scale);
      } catch {
        // ignore storage restriction
      }
    }
    ScrollTrigger.refresh();
  };

  const applyReadingTheme = (theme, { persist = true } = {}) => {
    const isDark = theme === "dark";
    currentTheme = isDark ? "dark" : "light";
    document.documentElement.dataset.articleTheme = currentTheme;
    root.dataset.readingTheme = currentTheme;
    root.querySelectorAll("[data-reader-theme]").forEach((btn) => {
      btn.setAttribute("aria-pressed", String(isDark));
      btn.setAttribute("aria-label", isDark ? "بازگشت به تم روشن مطالعه" : "تغییر به تم مشکی مطالعه");
      btn.setAttribute("title", isDark ? "تم روشن" : "تم مشکی");
    });
    const themeMeta = document.querySelector('meta[name="theme-color"]');
    if (themeMeta) {
      themeMeta.setAttribute("content", isDark ? "#0b0d0c" : "#eeede6");
    }
    if (persist) {
      try {
        window.localStorage.setItem(STORAGE_THEME_KEY, currentTheme);
      } catch {
        // ignore storage restriction
      }
    }
  };

  applyFontScale(currentScale, { persist: false });
  applyReadingTheme(currentTheme, { persist: false });

  root.addEventListener("click", (e) => {
    const target = e.target;
    if (!(target instanceof Element)) return;

    const sizeBtn = target.closest("[data-reader-size]");
    if (sizeBtn instanceof HTMLElement && sizeBtn.dataset.readerSize) {
      applyFontScale(sizeBtn.dataset.readerSize);
      return;
    }

    const themeBtn = target.closest("[data-reader-theme]");
    if (themeBtn) {
      applyReadingTheme(currentTheme === "dark" ? "light" : "dark");
      return;
    }

    const printBtn = target.closest("[data-print-article]");
    if (printBtn) {
      window.print();
      return;
    }

    const topBtn = target.closest("[data-article-top]");
    if (topBtn) {
      window.scrollTo({
        top: 0,
        behavior: isMotionReduced() ? "auto" : "smooth",
      });
    }
  });

  // Mobile sticky TOC bar & expandable drawer
  let mobileCurrentEl = null;
  let mobilePctEl = null;
  let mobileTocLinks = [];
  let closeMobileDrawer = () => {};

  if (tocLinks.length && bodyBand) {
    const mobileBar = document.createElement("div");
    mobileBar.className = "article-mobile-toc";
    mobileBar.setAttribute("aria-label", "فهرست سریع مقاله در موبایل");

    const trigger = document.createElement("button");
    trigger.type = "button";
    trigger.className = "article-mobile-toc-trigger";
    trigger.setAttribute("aria-expanded", "false");
    trigger.setAttribute("aria-controls", "article-mobile-toc-drawer");

    const labelSpan = document.createElement("span");
    labelSpan.className = "article-mobile-toc-label";
    labelSpan.textContent = getPlainTocTitle(tocLinks[0]);
    mobileCurrentEl = labelSpan;

    const rightSpan = document.createElement("span");
    rightSpan.className = "article-mobile-toc-right";

    const pctBadge = document.createElement("span");
    pctBadge.textContent = "۰٪";
    mobilePctEl = pctBadge;

    const chevSvg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    chevSvg.setAttribute("viewBox", "0 0 24 24");
    chevSvg.setAttribute("class", "article-mobile-toc-chev");
    chevSvg.setAttribute("aria-hidden", "true");
    const chevPath = document.createElementNS("http://www.w3.org/2000/svg", "path");
    chevPath.setAttribute("d", "m6 9 6 6 6-6");
    chevSvg.appendChild(chevPath);

    rightSpan.append(pctBadge, chevSvg);
    trigger.append(labelSpan, rightSpan);

    const drawer = document.createElement("div");
    drawer.id = "article-mobile-toc-drawer";
    drawer.className = "article-mobile-toc-drawer";
    drawer.hidden = true;

    const mobileList = document.createElement("ol");
    mobileList.className = "article-toc-list";
    tocLinks.forEach((origLink, idx) => {
      const li = document.createElement("li");
      const clone = origLink.cloneNode(true);
      if (idx === 0) clone.setAttribute("aria-current", "true");
      li.appendChild(clone);
      mobileList.appendChild(li);
      mobileTocLinks.push(clone);
    });

    const toolsRow = document.createElement("div");
    toolsRow.className = "article-mobile-toc-tools";

    const sizeWrap = document.createElement("div");
    sizeWrap.className = "article-size-group";
    sizeWrap.setAttribute("role", "group");
    sizeWrap.setAttribute("aria-label", "اندازه متن مقاله");
    ["sm", "md", "lg"].forEach((key) => {
      const spec = SIZE_ICON_SPECS[key];
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "article-size-btn";
      btn.dataset.readerSize = key;
      btn.setAttribute("aria-pressed", String(key === currentScale));
      btn.setAttribute("aria-label", spec.label);
      btn.setAttribute("title", spec.title);
      btn.appendChild(buildIconSvg(spec.nodes));
      sizeWrap.appendChild(btn);
    });

    const mobileToolGroup = document.createElement("div");
    mobileToolGroup.className = "article-tool-actions";

    const themeQuickBtn = document.createElement("button");
    themeQuickBtn.type = "button";
    themeQuickBtn.className = "article-tool-btn article-theme-btn";
    themeQuickBtn.setAttribute("data-reader-theme", "");
    themeQuickBtn.setAttribute("aria-pressed", String(currentTheme === "dark"));
    themeQuickBtn.setAttribute(
      "aria-label",
      currentTheme === "dark" ? "بازگشت به تم روشن مطالعه" : "تغییر به تم مشکی مطالعه"
    );
    themeQuickBtn.setAttribute("title", currentTheme === "dark" ? "تم روشن" : "تم مشکی");
    themeQuickBtn.append(
      buildIconSvg(MOON_ICON_NODES, "icon-moon"),
      buildIconSvg(SUN_ICON_NODES, "icon-sun")
    );

    const printQuickBtn = document.createElement("button");
    printQuickBtn.type = "button";
    printQuickBtn.className = "article-tool-btn";
    printQuickBtn.setAttribute("data-print-article", "");
    printQuickBtn.setAttribute("aria-label", "چاپ یا ذخیره PDF مقاله");
    printQuickBtn.setAttribute("title", "چاپ / PDF");
    printQuickBtn.appendChild(buildIconSvg(PRINT_ICON_NODES));

    mobileToolGroup.append(themeQuickBtn, printQuickBtn);
    toolsRow.append(sizeWrap, mobileToolGroup);
    drawer.append(mobileList, toolsRow);
    mobileBar.append(trigger, drawer);
    bodyBand.prepend(mobileBar);

    closeMobileDrawer = () => {
      drawer.hidden = true;
      trigger.setAttribute("aria-expanded", "false");
    };

    trigger.addEventListener("click", () => {
      const open = drawer.hidden;
      drawer.hidden = !open;
      trigger.setAttribute("aria-expanded", String(open));
    });

    document.addEventListener("click", (e) => {
      if (!drawer.hidden && !mobileBar.contains(e.target)) {
        closeMobileDrawer();
      }
    });

    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && !drawer.hidden) {
        closeMobileDrawer();
        trigger.focus();
      }
    });

    // Keep mobile sticky TOC tucked directly under header when visible, or top edge when header hides
    const siteHeader = document.querySelector(".site-header");
    const syncMobOffset = () => {
      if (!matchMedia("(max-width: 63.99em)").matches || !siteHeader) {
        mobileBar.style.removeProperty("--article-mob-top");
        return;
      }
      const hidden = siteHeader.classList.contains("is-hidden");
      mobileBar.style.setProperty("--article-mob-top", hidden ? "0px" : "var(--header-h)");
    };

    if (siteHeader && typeof MutationObserver === "function") {
      const headerObs = new MutationObserver(syncMobOffset);
      headerObs.observe(siteHeader, { attributes: true, attributeFilter: ["class"] });
    }
    window.addEventListener("resize", syncMobOffset, { passive: true });
    syncMobOffset();
  }

  // Smooth TOC anchor clicks + active highlight across desktop & mobile lists
  const sections = tocLinks
    .map((link, index) => {
      const id = link.getAttribute("href")?.slice(1);
      const section = id ? document.getElementById(id) : null;
      return section
        ? {
            link,
            mobileLink: mobileTocLinks[index] || null,
            section,
            title: getPlainTocTitle(link),
          }
        : null;
    })
    .filter(Boolean);

  const setActiveSection = (activeEntry) => {
    if (!activeEntry) return;
    tocLinks.forEach((link) => {
      if (link === activeEntry.link) link.setAttribute("aria-current", "true");
      else link.removeAttribute("aria-current");
    });
    mobileTocLinks.forEach((link) => {
      if (link === activeEntry.mobileLink) link.setAttribute("aria-current", "true");
      else link.removeAttribute("aria-current");
    });
    if (mobileCurrentEl) {
      mobileCurrentEl.textContent = activeEntry.title;
    }
  };

  const handleTocLinkClick = (e) => {
    const link = e.currentTarget;
    const href = link.getAttribute("href");
    if (!href || !href.startsWith("#")) return;
    const target = document.getElementById(href.slice(1));
    if (!target) return;
    e.preventDefault();
    closeMobileDrawer();
    const isMobile = window.matchMedia("(max-width: 63.99em)").matches;
    const headerH = document.querySelector(".site-header")?.getBoundingClientRect().height || 80;
    const offset = Math.round(headerH + (isMobile ? 56 : 24));
    scrollToElement(target, { offset });
    window.history.replaceState(null, "", href);
    const matched = sections.find((s) => s.section === target);
    if (matched) setActiveSection(matched);
  };

  tocLinks.forEach((link) => link.addEventListener("click", handleTocLinkClick));
  mobileTocLinks.forEach((link) => link.addEventListener("click", handleTocLinkClick));

  if (sections.length && typeof IntersectionObserver === "function") {
    const observer = new IntersectionObserver(
      (entries) => {
        const visible = entries
          .filter((e) => e.isIntersecting)
          .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        if (visible[0]) {
          const match = sections.find((s) => s.section === visible[0].target);
          if (match) setActiveSection(match);
        }
      },
      { rootMargin: "-18% 0px -65% 0px", threshold: 0 }
    );
    sections.forEach(({ section }) => observer.observe(section));
  }

  // Live Reading Progress & Remaining Minutes
  if (proseEl) {
    let rafId = 0;

    const updateProgress = () => {
      rafId = 0;
      const rect = proseEl.getBoundingClientRect();
      const scrollTop = getCurrentScrollY();
      const proseTop = rect.top + scrollTop;
      const proseHeight = Math.max(1, proseEl.offsetHeight);
      const startY = Math.max(0, proseTop - 160);
      const endY = Math.max(startY + 120, proseTop + proseHeight - window.innerHeight * 0.68);
      const ratio = clamp((scrollTop - startY) / (endY - startY), 0, 1);
      const percent = Math.round(ratio * 100);
      const remaining = percent >= 98 ? 0 : Math.max(1, Math.ceil(totalMinutes * (1 - ratio)));

      if (progressFill) {
        progressFill.style.transform = `scaleX(${ratio.toFixed(4)})`;
      }
      if (pctEl) {
        pctEl.textContent = `${toFa(percent)}٪`;
      }
      if (mobilePctEl) {
        mobilePctEl.textContent = `${toFa(percent)}٪`;
      }
      if (remEl) {
        remEl.textContent =
          remaining === 0 ? "پایان مقاله" : `حدود ${toFa(remaining)} دقیقه باقیمانده`;
      }
    };

    const scheduleProgress = () => {
      if (!rafId) rafId = window.requestAnimationFrame(updateProgress);
    };

    window.addEventListener("scroll", scheduleProgress, { passive: true });
    window.addEventListener("resize", scheduleProgress, { passive: true });
    scheduleProgress();
  }

  // Copy Link Action
  const copyBtn = root.querySelector("[data-copy-article-link]");
  const copyStatus = root.querySelector("[data-copy-status]");
  let statusTimer = 0;

  copyBtn?.addEventListener("click", async () => {
    try {
      await navigator.clipboard.writeText(window.location.href);
      if (copyStatus) copyStatus.textContent = "پیوند مقاله کپی شد.";
    } catch {
      if (copyStatus) copyStatus.textContent = "امکان کپی خودکار نبود؛ نشانی صفحه را از مرورگر کپی کنید.";
    }
    window.clearTimeout(statusTimer);
    statusTimer = window.setTimeout(() => {
      if (copyStatus) copyStatus.textContent = "";
    }, 3500);
  });

  if (tocNav && !tocLinks.length) {
    tocNav.hidden = true;
  }
}

export function initArticles() {
  if (document.documentElement.dataset.articlesInit === "true") return;
  document.documentElement.dataset.articlesInit = "true";

  initArticlesCatalog();
  initArticleDetail();
  initArticlesReveal();

  document.querySelectorAll(".article-card-media img").forEach((img) => {
    if (!img.complete) {
      img.addEventListener("load", () => ScrollTrigger.refresh(), { once: true });
    }
  });
}

if (
  typeof window !== "undefined" &&
  document.querySelector("[data-articles-page], [data-article-detail]")
) {
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => initArticles(), { once: true });
  } else {
    initArticles();
  }
}
