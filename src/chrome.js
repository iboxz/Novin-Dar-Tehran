import {
  gsap,
  ScrollTrigger,
  ScrollSmoother,
  MOTION_EASE,
  MOTION_DUR,
  MEDIA_QUERIES,
  SMOOTH_SCROLL_SPEED,
  isMotionReduced,
  isDesktopSmootherEligible,
  ensureSmoothWrapper,
  getCurrentScrollY,
  scrollToY,
  scrollToElement,
  splitWords,
  createMagnetic,
  initTextRoll,
  scrollToTop,
} from "./motion.js";
import { markReadyMilestone } from "./perf.js";

const SITE_ROOT_URL = new URL("../", import.meta.url);
const DEFAULT_LOGO_URL = new URL("assets/logo/NDT-logo-mark.svg", SITE_ROOT_URL).href;
const IS_EN =
  typeof document !== "undefined" &&
  document.documentElement.lang?.toLowerCase().startsWith("en");
const RING_CIRCUMFERENCE = 2 * Math.PI * 20.5;
const ARROW_PATH = '<path d="M5 19 19 5M5 5h14v14"/>';
const GLOBE_ICON_SVG = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>';
const PRODUCTS_ICON_SVG = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>';
const SLIDING_DOOR_SVG = '<svg class="door-slide-icon" viewBox="0 0 20 16" aria-hidden="true"><line class="door-slide-gap" x1="10" y1="3.5" x2="10" y2="12.5"/><rect class="door-slide-leaf door-slide-leaf--left" x="5.75" y="2" width="4" height="12" rx="1"/><rect class="door-slide-leaf door-slide-leaf--right" x="10.25" y="2" width="4" height="12" rx="1"/></svg>';

const CHROME_CONFIG_FA = {
  brand: {
    /* NDT:region:chrome_brand_fa:start */
    name: "نوین درب تهران",
    homeAriaLabel: "نوین درب تهران، صفحهٔ اصلی",
    logoSrc: DEFAULT_LOGO_URL,
    /* NDT:region:chrome_brand_fa:end */
  },

  contact: {
    /* NDT:region:chrome_contact_fa:start */
    phone: "021 22223221",
    phones: ["021 22223221", "09127758006", "09125226593"],
    messenger: "",
    hoursShort: "شبانه‌روزی، همه روزهای هفته",
    areaLabel: "تهران",
    address: "تهران، بلوار میرداماد، خیابان شاه نظری، کوچه دوم، نرسیده به حصاری، پلاک ۳۴، طبقه چهارم جنوبی",
    /* NDT:region:chrome_contact_fa:end */
  },

  nav: [
    /* NDT:region:chrome_nav_fa:start */
    { id: "home", title: "صفحه اصلی", href: "./" },
    { id: "services", title: "محصولات و خدمات", href: "products" },
    { id: "articles", title: "مقالات", href: "articles" },
    { id: "contact", title: "ارتباط با ما", href: "contact" },
    /* NDT:region:chrome_nav_fa:end */
  ],

  headerCta: {
    /* NDT:region:chrome_header_cta_fa:start */
    label: "تماس بگیرید",
    href: "contact",
    /* NDT:region:chrome_header_cta_fa:end */
  },

  footer: {
    cta: {
      /* NDT:region:chrome_footer_cta_fa:start */
      eyebrow: "شروع همکاری",
      titleStart: "گفت‌وگو را ",
      titleAccent: "شروع کنیم.",
      description:
        "برای انتخاب، نصب، تعمیر یا سرویس دوره‌ای درب، نیازتان را بگویید تا راهکار دقیق و هزینهٔ شفاف مشخص شود.",
      primaryLabel: "تماس بگیرید",
      primaryHref: "contact",
      secondaryLabel: "مشاهدهٔ محصولات",
      secondaryHref: "products",
      /* NDT:region:chrome_footer_cta_fa:end */
    },
    /* NDT:region:chrome_footer_heading_fa:start */
    servicesHeading: "محصولات و خدمات",
    /* NDT:region:chrome_footer_heading_fa:end */
    services: [
      /* NDT:region:chrome_services_fa:start */
      { id: "jack", title: "جک‌های پارکینگی", href: "products/jack", img: "assets/projects-images/jack-1.webp" },
      { id: "glass", title: "درب‌های شیشه‌ای اتوماتیک", href: "products/glass", img: "assets/projects-images/glass-1.webp" },
      { id: "shutter", title: "درب‌های کرکره‌ای", href: "products/shutter", img: "assets/projects-images/shutter-1.webp" },
      { id: "barrier", title: "راهبندهای اتوماتیک", href: "products/barrier", img: "assets/projects-images/barrier-1.webp" },
      { id: "balcony", title: "شیشهٔ بالکنی", href: "products/balcony", img: "assets/projects-images/balcony-1.webp" },
      { id: "folding", title: "درب‌های فولدینگ", href: "products/folding", img: "assets/projects-images/folding-1.webp" },
      { id: "sectional", title: "درب‌های سکشنال", href: "products/sectional", img: "assets/projects-images/sectional-1.webp" },
      /* NDT:region:chrome_services_fa:end */
    ],
    /* NDT:region:chrome_footer_legal_fa:start */
    wordmark: "نوین درب تهران",
    legal: "© ۱۴۰۵ نوین درب تهران؛ تمامی حقوق محفوظ است.",
    toTopLabel: "بازگشت به بالا",
    /* NDT:region:chrome_footer_legal_fa:end */
  },
};

const CHROME_CONFIG_EN = {
  brand: {
    /* NDT:region:chrome_brand_en:start */
    name: "Novin Darb Tehran",
    homeAriaLabel: "Novin Darb Tehran, home",
    logoSrc: DEFAULT_LOGO_URL,
    /* NDT:region:chrome_brand_en:end */
  },

  contact: {
    /* NDT:region:chrome_contact_en:start */
    phone: "021 22223221",
    phones: ["021 22223221", "09127758006", "09125226593"],
    messenger: "",
    hoursShort: "24/7, Every day of the week",
    areaLabel: "Tehran",
    address: "Unit 4 South, No. 34, 2nd Alley, Shah Nazari St., MirDamad Blvd., Tehran, Iran",
    /* NDT:region:chrome_contact_en:end */
  },

  nav: [
    /* NDT:region:chrome_nav_en:start */
    { id: "home", title: "Home", href: "#home" },
    { id: "services", title: "Products & Services", href: "#services" },
    { id: "about", title: "About", href: "#about" },
    { id: "contact", title: "Contact", href: "#contact" },
    /* NDT:region:chrome_nav_en:end */
  ],

  headerCta: {
    /* NDT:region:chrome_header_cta_en:start */
    label: "Contact Us",
    href: "#contact",
    /* NDT:region:chrome_header_cta_en:end */
  },

  footer: {
    cta: {
      /* NDT:region:chrome_footer_cta_en:start */
      eyebrow: "Get in Touch",
      titleStart: "Start Your ",
      titleAccent: "Project.",
      description:
        "Share your entrance requirements for clear system sizing and transparent pricing.",
      primaryLabel: "Contact Us",
      primaryHref: "#contact",
      secondaryLabel: "Explore Products",
      secondaryHref: "#services",
      /* NDT:region:chrome_footer_cta_en:end */
    },
    /* NDT:region:chrome_footer_heading_en:start */
    servicesHeading: "Products & Services",
    /* NDT:region:chrome_footer_heading_en:end */
    services: [
      /* NDT:region:chrome_services_en:start */
      { id: "jack", title: "Parking Gate Openers", href: "#svc-jack", img: "assets/projects-images/jack-1.webp" },
      { id: "glass", title: "Automatic Glass Doors", href: "#svc-glass", img: "assets/projects-images/glass-1.webp" },
      { id: "shutter", title: "Rolling Shutters", href: "#svc-shutter", img: "assets/projects-images/shutter-1.webp" },
      { id: "barrier", title: "Automatic Boom Barriers", href: "#svc-barrier", img: "assets/projects-images/barrier-1.webp" },
      { id: "balcony", title: "Balcony Glass Systems", href: "#svc-balcony", img: "assets/projects-images/balcony-1.webp" },
      { id: "folding", title: "Folding Doors", href: "#svc-folding", img: "assets/projects-images/folding-1.webp" },
      { id: "sectional", title: "Sectional Doors", href: "#svc-sectional", img: "assets/projects-images/sectional-1.webp" },
      /* NDT:region:chrome_services_en:end */
    ],
    /* NDT:region:chrome_footer_legal_en:start */
    wordmark: "Novin Darb Tehran",
    legal: "© 2026 Novin Darb Tehran. All rights reserved.",
    toTopLabel: "Back to top",
    /* NDT:region:chrome_footer_legal_en:end */
  },
};

export const CHROME_CONFIG = IS_EN ? CHROME_CONFIG_EN : CHROME_CONFIG_FA;

const UI_TEXT = IS_EN
  ? {
      /* NDT:region:chrome_ui_en:start */
      mainNavLabel: "Primary navigation",
      phoneBtnLabel: "Call us",
      openMenuLabel: "Open menu",
      closeMenuLabel: "Close menu",
      menuDialogLabel: "Site navigation menu",
      sectionNavLabel: "Section navigation",
      productsHeadingDesktop: "Products & Solutions",
      productsHeadingMobile: "Products",
      productsAriaLabel: "Products",
      messengerLabel: "Messenger",
      hoursLabel: "Hours",
      areaLabel: "Service Area",
      coverageText: (area) => `Technical inspection & service across ${area}`,
      areaCoverageText: (area) => `Coverage: ${area}`,
      viewProductHint: "View product",
      mobileDockLabel: "Quick mobile actions",
      dockConsultLabel: "Request Consultation",
      dockProductsLabel: "Products",
      footerLinksAriaLabel: "Quick navigation",
      quickLinksHeading: "Quick Links",
      hoursAndAreaHeading: "Contact & Location",
      hoursMetaLabel: "Hours",
      areaMetaLabel: "Service Area",
      addressMetaLabel: "Address",
      footerServicesAccLabel: "Products",
      mobileContactHours: "24/7, Every day of the week — Service Area: Tehran",
      mobileContactOpenBtn: "Request Consultation & Site Visit",
      mobileContactCloseBtn: "Hide Request Form",
      langSwitchCode: "FA",
      langSwitchLang: "fa",
      langSwitchAria: "تغییر زبان به فارسی",
      /* NDT:region:chrome_ui_en:end */
    }
  : {
      /* NDT:region:chrome_ui_fa:start */
      mainNavLabel: "ناوبری اصلی",
      phoneBtnLabel: "تماس تلفنی",
      openMenuLabel: "باز کردن منو",
      closeMenuLabel: "بستن منو",
      menuDialogLabel: "منوی ناوبری سایت",
      sectionNavLabel: "ناوبری بخش‌ها",
      productsHeadingDesktop: "محصولات و راهکارها",
      productsHeadingMobile: "محصولات",
      productsAriaLabel: "محصولات",
      messengerLabel: "پیام‌رسان",
      hoursLabel: "پاسخ‌گویی",
      areaLabel: "محدوده",
      coverageText: (area) => `مشاوره و بازدید تخصصی در ${area}`,
      areaCoverageText: (area) => `محدودهٔ ${area}`,
      viewProductHint: "مشاهدهٔ محصول",
      mobileDockLabel: "دسترسی سریع موبایل",
      dockConsultLabel: "درخواست مشاوره",
      dockProductsLabel: "محصولات",
      footerLinksAriaLabel: "لینک‌های اصلی",
      quickLinksHeading: "دسترسی سریع",
      hoursAndAreaHeading: "تماس و نشانی",
      hoursMetaLabel: "پاسخ‌گویی",
      areaMetaLabel: "محدودهٔ خدمات",
      addressMetaLabel: "نشانی",
      footerServicesAccLabel: "محصولات",
      mobileContactHours: "شبانه‌روزی، همه روزهای هفته — محدودهٔ خدمات: تهران",
      mobileContactOpenBtn: "ثبت درخواست مشاوره و بازدید",
      mobileContactCloseBtn: "بستن فرم درخواست",
      langSwitchCode: "EN",
      langSwitchLang: "en",
      langSwitchAria: "Switch language to English",
      /* NDT:region:chrome_ui_fa:end */
    };

const qs = (selector, root = document) => root.querySelector(selector);
const qsa = (selector, root = document) => [...root.querySelectorAll(selector)];

const escapeHtml = (value) =>
  String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#39;");

export const toAsciiDigits = (value) =>
  String(value)
    .replace(/[۰-۹]/g, (d) =>
      "\u06F0\u06F1\u06F2\u06F3\u06F4\u06F5\u06F6\u06F7\u06F8\u06F9".indexOf(d)
    )
    .replace(/[٠-٩]/g, (d) =>
      "\u0660\u0661\u0662\u0663\u0664\u0665\u0666\u0667\u0668\u0669".indexOf(d)
    );

export const cleanPhone = (value) => toAsciiDigits(value).replace(/[\s()\-]/g, "");
export const isValidIranPhone = (value) =>
  /^(?:0[1-9]\d{9}|(?:\+98|0098)[1-9]\d{9})$/.test(value);

export const parseHttpsUrl = (value) => {
  try {
    const url = new URL(value);
    return url.protocol === "https:" ? url.href : null;
  } catch {
    return null;
  }
};

const normalizePath = (pathname) =>
  String(pathname || "/")
    .replace(/(?:\/index)?\.html$/i, "")
    .replace(/\/+$/, "") || "/";

const isExternalOrSpecialHref = (href) =>
  !href ||
  href.startsWith("#") ||
  /^(?:[a-z][a-z0-9+.-]*:|\/\/)/i.test(href);

const isHomePage = () => {
  const rootPath = normalizePath(new URL("./", SITE_ROOT_URL).pathname);
  const enPath = normalizePath(new URL("en/", SITE_ROOT_URL).pathname);
  const current = normalizePath(window.location.pathname);
  return current === rootPath || current === enPath;
};

const isContactPage = () => {
  const contactPath = normalizePath(new URL("contact", SITE_ROOT_URL).pathname);
  return normalizePath(window.location.pathname) === contactPath;
};

function resolveAssetUrl(rawPath) {
  if (!rawPath || isExternalOrSpecialHref(rawPath) || rawPath.startsWith("/")) {
    return rawPath;
  }
  return new URL(rawPath, SITE_ROOT_URL).href;
}

function resolveThumbAssetUrl(rawPath) {
  if (!rawPath || isExternalOrSpecialHref(rawPath)) return rawPath;
  const thumbPath = rawPath.replace(
    /assets\/projects-images\/([^/]+)\.webp$/i,
    "assets/projects-images/thumbs/$1.webp"
  );
  return resolveAssetUrl(thumbPath);
}

function resolveHref(rawHref) {
  if (!rawHref) return "#";
  if (isExternalOrSpecialHref(rawHref)) return rawHref;

  const target = new URL(rawHref.replace(/^\/+/, ""), SITE_ROOT_URL);
  const samePage =
    normalizePath(target.pathname) === normalizePath(window.location.pathname);

  if (samePage) {
    if (target.hash && document.getElementById(target.hash.slice(1))) {
      return target.hash;
    }
    if (!target.hash && isHomePage() && document.getElementById("home")) {
      return "#home";
    }
    if (!target.hash && document.getElementById("contact")) {
      return "#contact";
    }
  }

  return target.href;
}

function isCurrentPageLink(rawHref, itemId) {
  if (itemId === "services" && window.location.pathname.includes("/products/")) {
    return true;
  }
  if (itemId === "articles" && window.location.pathname.includes("/articles/")) {
    return true;
  }
  if (!rawHref || isExternalOrSpecialHref(rawHref)) return false;
  try {
    const target = new URL(rawHref.replace(/^\/+/, ""), SITE_ROOT_URL);
    if (target.hash) return false;
    return normalizePath(target.pathname) === normalizePath(window.location.pathname);
  } catch {
    return false;
  }
}

function createElementFromHtml(html) {
  const template = document.createElement("template");
  template.innerHTML = html.trim();
  return template.content.firstElementChild;
}

function getVerifiedContact() {
  const rawPhones =
    Array.isArray(CHROME_CONFIG.contact.phones) && CHROME_CONFIG.contact.phones.length
      ? CHROME_CONFIG.contact.phones
      : [CHROME_CONFIG.contact.phone];
  const seen = new Set();
  const validPhones = [];
  for (const entry of rawPhones) {
    const display = String(entry || "").trim();
    const normalizedPhone = cleanPhone(display);
    if (!display || !isValidIranPhone(normalizedPhone) || seen.has(normalizedPhone)) {
      continue;
    }
    seen.add(normalizedPhone);
    validPhones.push({ display, href: `tel:${normalizedPhone}` });
  }
  const validPhone = validPhones[0] || null;
  const messengerHref = parseHttpsUrl(CHROME_CONFIG.contact.messenger);
  const address = String(CHROME_CONFIG.contact.address || "").trim();
  return { validPhone, validPhones, messengerHref, address };
}

function renderHeaderMarkup() {
  const { brand, nav, headerCta } = CHROME_CONFIG;
  const homeHref = IS_EN ? "#home" : resolveHref("./");
  const ctaHref = resolveHref(headerCta.href);
  const langHref = new URL(IS_EN ? "./" : "en/", SITE_ROOT_URL).href;

  const navItemsHtml = nav
    .map((item) => {
      const href = resolveHref(item.href);
      const isPageActive = isCurrentPageLink(item.href, item.id);
      const isHomeDefault = isHomePage() && href === "#home";
      const currentAttr = isPageActive
        ? ' aria-current="page"'
        : isHomeDefault
          ? ' aria-current="location"'
          : "";
      return `<li><a href="${escapeHtml(href)}" data-nav-id="${escapeHtml(item.id)}"${currentAttr}>${escapeHtml(item.title)}</a></li>`;
    })
    .join("");

  return `
<header class="site-header">
  <div class="header-drop-bg" aria-hidden="true"></div>
  <div class="header-shell">
    <div class="header-capsule" aria-hidden="true"></div>
    <a class="logo" href="${escapeHtml(homeHref)}" aria-label="${escapeHtml(brand.homeAriaLabel)}">
      <span class="logo-mark" aria-hidden="true"><img src="${escapeHtml(resolveAssetUrl(brand.logoSrc))}" alt="" width="165.711" height="86.221"></span>
      <span class="logo-type">${escapeHtml(brand.name)}</span>
    </a>
    <nav class="nav" aria-label="${escapeHtml(UI_TEXT.mainNavLabel)}">
      <ul>${navItemsHtml}</ul>
    </nav>
    <div class="header-actions">
      <a class="lang-switch" href="${escapeHtml(langHref)}" lang="${escapeHtml(UI_TEXT.langSwitchLang)}" hreflang="${escapeHtml(UI_TEXT.langSwitchLang)}" aria-label="${escapeHtml(UI_TEXT.langSwitchAria)}">${GLOBE_ICON_SVG}<span>${escapeHtml(UI_TEXT.langSwitchCode)}</span></a>
      <a class="btn btn--primary header-cta" href="${escapeHtml(ctaHref)}">${escapeHtml(headerCta.label)}</a>
      <button class="menu-btn" type="button" aria-label="${escapeHtml(UI_TEXT.openMenuLabel)}" aria-controls="door-menu" aria-expanded="false">
        <svg class="menu-ring" viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="20.5"/></svg>
        <svg class="menu-door-icon" viewBox="0 0 24 24" aria-hidden="true">
          <line class="line-top" x1="4" y1="8.5" x2="20" y2="8.5"/>
          <line class="line-bot" x1="4" y1="15.5" x2="20" y2="15.5"/>
        </svg>
      </button>
    </div>
  </div>
</header>`;
}

function renderDoorMenuMarkup() {
  const { nav, headerCta, contact, footer } = CHROME_CONFIG;
  const ctaHref = resolveHref(headerCta.href);
  const { messengerHref } = getVerifiedContact();

  const itemsHtml = nav
    .map((item) => {
      const href = resolveHref(item.href);
      const isPageActive = isCurrentPageLink(item.href, item.id);
      const currentAttr = isPageActive ? ' aria-current="page"' : "";
      const titleEsc = escapeHtml(item.title);
      return `
      <li class="door-menu-item">
        <a class="door-menu-link" href="${escapeHtml(href)}"${currentAttr}>
          <span class="door-link-dot" aria-hidden="true"></span>
          <span class="roll-mask">
            <span class="roll-track">
              <span class="roll-copy">${titleEsc}</span>
              <span class="roll-copy roll-copy--clone" aria-hidden="true">${titleEsc}</span>
            </span>
          </span>
          <svg class="door-link-arrow" viewBox="0 0 24 24" aria-hidden="true">${ARROW_PATH}</svg>
        </a>
      </li>`;
    })
    .join("");

  const activeSvc =
    footer.services.find((svc) => isCurrentPageLink(svc.href)) || footer.services[0];
  const activeHref = resolveHref(activeSvc.href);
  const desktopPreviewCapable =
    typeof window !== "undefined" &&
    window.matchMedia("(min-width: 64em) and (hover: hover) and (pointer: fine)").matches;

  const productRowsHtml = footer.services
    .map((svc) => {
      const href = resolveHref(svc.href);
      const imgUrl = resolveAssetUrl(svc.img);
      const thumbUrl = resolveThumbAssetUrl(svc.img);
      const isCurrent = isCurrentPageLink(svc.href);
      const isActive = svc.id === activeSvc.id;
      return `
      <div class="door-product-row">
        <a class="door-product-link${isActive ? " is-active" : ""}" href="${escapeHtml(href)}" data-preview-img="${escapeHtml(thumbUrl)}" data-preview-title="${escapeHtml(svc.title)}"${isCurrent ? ' aria-current="page"' : ""}>
          <img class="door-product-thumb" src="${escapeHtml(thumbUrl)}" alt="" width="40" height="40" loading="lazy" decoding="async" onerror="if(this.dataset.fb!=='1'){this.dataset.fb='1';this.src='${escapeHtml(imgUrl)}';}">
          <span class="door-product-name">${escapeHtml(svc.title)}</span>
          <span class="door-product-current" aria-hidden="true"></span>
          ${SLIDING_DOOR_SVG}
        </a>
      </div>`;
    })
    .join("");

  const mobileCardsHtml = footer.services
    .map((svc) => {
      const href = resolveHref(svc.href);
      const imgUrl = resolveAssetUrl(svc.img);
      const thumbUrl = resolveThumbAssetUrl(svc.img);
      const isCurrent = isCurrentPageLink(svc.href);
      return `
      <a class="door-mobile-card" href="${escapeHtml(href)}"${isCurrent ? ' aria-current="page"' : ""}>
        <img class="door-mobile-card-img" src="${escapeHtml(thumbUrl)}" alt="" width="480" height="360" loading="lazy" decoding="async" onerror="if(this.dataset.fb!=='1'){this.dataset.fb='1';this.src='${escapeHtml(imgUrl)}';}">
        <span class="door-mobile-card-name">${escapeHtml(svc.title)}</span>
      </a>`;
    })
    .join("");

  const messengerLinkHtml = messengerHref
    ? `<a class="door-contact-secondary" href="${escapeHtml(messengerHref)}" rel="noopener noreferrer">${escapeHtml(UI_TEXT.messengerLabel)}</a>`
    : "";

  const activeImgUrl = resolveThumbAssetUrl(activeSvc.img);
  const initialLayerAAttr = desktopPreviewCapable
    ? `src="${escapeHtml(activeImgUrl)}"`
    : `data-preview-src="${escapeHtml(activeImgUrl)}"`;

  const sheetMetaLine = UI_TEXT.coverageText(contact.areaLabel);

  return `
<aside id="door-menu" class="door-menu" role="dialog" aria-modal="true" aria-label="${escapeHtml(UI_TEXT.menuDialogLabel)}" hidden>
  <div class="door-backdrop" aria-hidden="true"></div>
  <div class="door-panel">
    <div class="door-sheet-top" aria-hidden="true"></div>
    <div class="door-panel-scroll">
      <div class="door-panel-grid">
        <nav class="door-menu-nav" aria-label="${escapeHtml(UI_TEXT.sectionNavLabel)}">
          <ul class="door-menu-list">${itemsHtml}</ul>
        </nav>

        <div class="door-products-col">
          <h2 class="door-products-title"><span class="door-products-title-desktop">${escapeHtml(UI_TEXT.productsHeadingDesktop)}</span><span class="door-products-title-mobile">${escapeHtml(UI_TEXT.productsHeadingMobile)}</span></h2>
          <div class="door-products-links">
            <span class="door-product-indicator" aria-hidden="true"></span>
            ${productRowsHtml}
          </div>
          <div class="door-mobile-carousel" aria-label="${escapeHtml(UI_TEXT.productsAriaLabel)}">
            ${mobileCardsHtml}
          </div>
        </div>

        <div class="door-contact-card">
          <div class="door-contact-meta">
            <span><strong>${escapeHtml(UI_TEXT.hoursLabel)}:</strong> ${escapeHtml(contact.hoursShort)}</span>
            <span><strong>${escapeHtml(UI_TEXT.areaLabel)}:</strong> ${escapeHtml(contact.areaLabel)}</span>
          </div>
          <div class="door-contact-actions">
            <a class="btn btn--primary" href="${escapeHtml(ctaHref)}">${escapeHtml(headerCta.label)}</a>
            ${messengerLinkHtml}
          </div>
        </div>

        <div class="door-preview-col" aria-hidden="true">
          <a class="door-preview-frame" href="${escapeHtml(activeHref)}" tabindex="-1">
            <div class="door-preview-media">
              <div class="door-preview-layer" data-preview-layer="a">
                <img class="door-preview-img" ${initialLayerAAttr} alt="" width="640" height="480" decoding="async">
              </div>
              <div class="door-preview-layer" data-preview-layer="b" hidden>
                <img class="door-preview-img" alt="" width="640" height="480" loading="lazy" decoding="async">
              </div>
              <div class="door-preview-scrim" aria-hidden="true"></div>
              <div class="door-preview-edge" aria-hidden="true"></div>
            </div>
            <div class="door-preview-cap">
              <span class="door-preview-name">${escapeHtml(activeSvc.title)}</span>
              <span class="door-preview-action">
                <span class="door-preview-hint">${escapeHtml(UI_TEXT.viewProductHint)}</span>
                ${SLIDING_DOOR_SVG}
              </span>
            </div>
          </a>
        </div>
      </div>
    </div>
    <div class="door-sheet-bottom">
      <a class="door-sheet-cta" href="${escapeHtml(ctaHref)}">${escapeHtml(headerCta.label)}</a>
      <div class="door-sheet-meta">
        <span>${escapeHtml(sheetMetaLine)}</span>
        <span>${escapeHtml(contact.hoursShort)}</span>
      </div>
    </div>
    <div class="door-panel-rail" aria-hidden="true"></div>
  </div>
</aside>`;
}

function renderMobileDockMarkup() {
  const hasLocalContact = Boolean(qs("#contact, #quote-form"));
  const ctaHref = hasLocalContact ? "#contact" : resolveHref("contact");
  const productsHref = IS_EN ? "#services" : resolveHref("products");
  return `
<nav class="mobile-dock" aria-label="${escapeHtml(UI_TEXT.mobileDockLabel)}">
  <a class="mobile-dock-cta" href="${escapeHtml(ctaHref)}"${hasLocalContact ? " data-consult" : ""}>${escapeHtml(UI_TEXT.dockConsultLabel)}</a>
  <a class="mobile-dock-products" href="${escapeHtml(productsHref)}">${PRODUCTS_ICON_SVG}<span>${escapeHtml(UI_TEXT.dockProductsLabel)}</span></a>
</nav>`;
}

function injectSpeculationRules() {
  if (
    IS_EN ||
    typeof document === "undefined" ||
    document.querySelector('script[type="speculationrules"][data-ndt-prefetch]')
  ) {
    return;
  }
  const urls = new Set();
  CHROME_CONFIG.nav.forEach((item) => {
    try {
      urls.add(new URL(item.href, SITE_ROOT_URL).href);
    } catch {
      /* ignore invalid href */
    }
  });
  CHROME_CONFIG.footer.services.forEach((svc) => {
    try {
      urls.add(new URL(svc.href, SITE_ROOT_URL).href);
    } catch {
      /* ignore invalid href */
    }
  });
  const script = document.createElement("script");
  script.type = "speculationrules";
  script.dataset.ndtPrefetch = "true";
  script.textContent = JSON.stringify({
    prefetch: [
      {
        source: "list",
        urls: [...urls],
        eagerness: "moderate",
      },
    ],
  });
  document.head.append(script);
}

function renderFooterMarkup() {
  const { nav, contact, footer } = CHROME_CONFIG;
  const primaryHref = resolveHref(footer.cta.primaryHref);
  const secondaryHref = resolveHref(footer.cta.secondaryHref);
  const { validPhones, messengerHref, address } = getVerifiedContact();

  const mainLinksHtml = nav
    .map(
      (link) =>
        `<li><a href="${escapeHtml(resolveHref(link.href))}">${escapeHtml(link.title)} <svg class="link-arw" viewBox="0 0 24 24" aria-hidden="true">${ARROW_PATH}</svg></a></li>`
    )
    .join("");

  const servicesHtml = footer.services
    .map(
      (svc) =>
        `<a href="${escapeHtml(resolveHref(svc.href))}">${escapeHtml(svc.title)}</a>`
    )
    .join("");

  const phoneLinksHtml = validPhones
    .map(
      (p, idx) =>
        `<a class="footer-verified-link" href="${escapeHtml(p.href)}" dir="ltr"${idx === 0 ? " data-phone-link" : ""}>${escapeHtml(p.display)}</a>`
    )
    .join("");
  const messengerLineHtml = messengerHref
    ? `<a class="footer-verified-link" href="${escapeHtml(messengerHref)}" data-messenger-link rel="noopener noreferrer">${escapeHtml(UI_TEXT.messengerLabel)}</a>`
    : "";

  const verifiedLinksHtml =
    phoneLinksHtml || messengerLineHtml
      ? `<div class="footer-verified-links">${phoneLinksHtml}${messengerLineHtml}</div>`
      : "";
  const locationText = address || contact.areaLabel;
  const locationMetaHtml = locationText
    ? `<p class="footer-address">${escapeHtml(locationText)}</p>`
    : "";

  return `
<footer class="site-footer" id="contact-info">
  <div class="footer-doors" aria-hidden="true">
    <div class="footer-door footer-door--left"></div>
    <div class="footer-door footer-door--right"></div>
  </div>
  <div class="footer-curtain">
    <div class="wrap">
      <div class="footer-grid">
        <section class="footer-cta" aria-labelledby="footer-cta-title">
          <h2 id="footer-cta-title">${escapeHtml(footer.cta.titleStart)}<em>${escapeHtml(footer.cta.titleAccent)}</em></h2>
          <p>${escapeHtml(footer.cta.description)}</p>
          <div class="footer-cta-actions">
            <a class="btn btn--primary" href="${escapeHtml(primaryHref)}">${escapeHtml(footer.cta.primaryLabel)}</a>
            <a class="btn btn--secondary" href="${escapeHtml(secondaryHref)}">${escapeHtml(footer.cta.secondaryLabel)} <svg class="arw" viewBox="0 0 24 24" aria-hidden="true">${ARROW_PATH}</svg></a>
          </div>
        </section>

        <div class="footer-info-stack">
          <div class="footer-top-cols">
            <nav aria-label="${escapeHtml(UI_TEXT.footerLinksAriaLabel)}">
              <h3 class="footer-heading">${escapeHtml(UI_TEXT.quickLinksHeading)}</h3>
              <ul class="footer-main-links">${mainLinksHtml}</ul>
            </nav>

            <div>
              <h3 class="footer-heading">${escapeHtml(UI_TEXT.hoursAndAreaHeading)}</h3>
              <div class="footer-hours-block">
                ${verifiedLinksHtml}
                <div class="footer-hours-meta">
                  ${locationMetaHtml}
                  <p class="footer-hours">${escapeHtml(contact.hoursShort)}</p>
                </div>
              </div>
            </div>
          </div>

          <div>
            <h3 class="footer-heading footer-services-heading">${escapeHtml(footer.servicesHeading)}</h3>
            <details class="footer-services-acc">
              <summary>${escapeHtml(UI_TEXT.footerServicesAccLabel)}</summary>
              <div class="footer-services-list">${servicesHtml}</div>
            </details>
          </div>
        </div>
      </div>

      <div class="footer-bottom">
        <p class="footer-legal">${escapeHtml(footer.legal)}</p>
        <button class="to-top" type="button" data-to-top aria-label="${escapeHtml(footer.toTopLabel)}" title="${escapeHtml(footer.toTopLabel)}">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20V4M5 11l7-7 7 7"/></svg>
        </button>
      </div>

      <div class="footer-wordmark-wrap" aria-hidden="true">
        <div class="footer-wordmark-track"><span>${escapeHtml(footer.wordmark)}</span></div>
      </div>
    </div>
  </div>
</footer>`;
}

export function applyContactLinks(root = document) {
  const { validPhone, messengerHref } = getVerifiedContact();

  if (validPhone) {
    qsa("[data-phone-link]", root).forEach((el) => {
      el.href = validPhone.href;
    });
    qsa("[data-phone-label]", root).forEach((el) => {
      el.textContent = validPhone.display;
    });
  }

  if (messengerHref) {
    qsa("[data-messenger-link]", root).forEach((el) => {
      el.href = messengerHref;
      el.rel = "noopener noreferrer";
    });
    qsa("[data-messenger-label]", root).forEach((el) => {
      el.textContent = messengerHref;
    });
  }
}

function mountHeaderMenuAndFooter() {
  const smoothWrapper = qs("#smooth-wrapper");
  const main = qs("main");

  if (!qs(".site-header")) {
    const headerEl = createElementFromHtml(renderHeaderMarkup());
    const headerMount = qs("[data-site-header]");
    if (headerMount) {
      headerMount.replaceWith(headerEl);
    } else if (smoothWrapper) {
      smoothWrapper.before(headerEl);
    } else if (main) {
      main.before(headerEl);
    } else {
      document.body.prepend(headerEl);
    }
  }

  if (!qs("#door-menu")) {
    const menuEl = createElementFromHtml(renderDoorMenuMarkup());
    const headerEl = qs(".site-header");
    if (headerEl) {
      headerEl.after(menuEl);
    } else if (smoothWrapper) {
      smoothWrapper.before(menuEl);
    } else {
      document.body.prepend(menuEl);
    }
  }

  if (!qs(".site-footer")) {
    const footerEl = createElementFromHtml(renderFooterMarkup());
    const footerMount = qs("[data-site-footer]");
    if (footerMount) {
      footerMount.replaceWith(footerEl);
    } else if (main) {
      main.after(footerEl);
    } else {
      document.body.append(footerEl);
    }
  }

  qs(".callbar")?.remove();
  if (isContactPage()) {
    document.documentElement.dataset.noDock = "true";
    qs(".mobile-dock")?.remove();
  } else {
    delete document.documentElement.dataset.noDock;
    if (!qs(".mobile-dock")) {
      document.body.append(createElementFromHtml(renderMobileDockMarkup()));
    }
  }
}

function setupDoorMenuController() {
  const header = qs(".site-header");
  const headerDropBg = qs(".header-drop-bg", header);
  const menu = qs("#door-menu");
  const menuBtn = qs(".menu-btn");
  if (!menu || !menuBtn || !header) return { isOpen: () => false };

  const backdrop = qs(".door-backdrop", menu);
  const panel = qs(".door-panel", menu);
  const panelScroll = qs(".door-panel-scroll", menu);
  const panelRail = qs(".door-panel-rail", menu);
  const navCol = qs(".door-menu-nav", menu);
  const productsCol = qs(".door-products-col", menu);
  const contactCol = qs(".door-contact-card", menu);
  const previewCol = qs(".door-preview-col", menu);
  const sheetBottom = qs(".door-sheet-bottom", menu);
  const colEls = [navCol, productsCol, contactCol, previewCol].filter(Boolean);

  const primaryLinks = qsa(".door-menu-link", menu);
  const mobileLinkMasks = qsa(".door-menu-link .roll-track", menu);
  const mobileLinkArrows = qsa(".door-link-arrow", menu);
  const productsTitle = qs(".door-products-title", menu);
  const productsWrap = qs(".door-products-links", menu);
  const productLinks = qsa(".door-product-link", menu);
  const productIndicator = qs(".door-product-indicator", menu);
  const mobileCarousel = qs(".door-mobile-carousel", menu);
  const mobileCards = qsa(".door-mobile-card", menu);
  const previewFrame = qs(".door-preview-frame", menu);
  const previewMedia = qs(".door-preview-media", menu);
  const previewLayerA = qs('[data-preview-layer="a"]', menu);
  const previewLayerB = qs('[data-preview-layer="b"]', menu);
  const previewImgA = previewLayerA ? qs("img", previewLayerA) : null;
  const previewImgB = previewLayerB ? qs("img", previewLayerB) : null;
  const previewScrim = qs(".door-preview-scrim", menu);
  const previewEdge = qs(".door-preview-edge", menu);
  const previewName = qs(".door-preview-name", menu);

  const mqMobileSheet = window.matchMedia("(max-width: 63.99em)");
  const mqDesktopPreview = window.matchMedia(
    "(min-width: 64em) and (hover: hover) and (pointer: fine)"
  );
  const isMobileSheet = () => mqMobileSheet.matches;
  const isDesktopPreviewMode = () => mqDesktopPreview.matches;

  let openState = false;
  let inertSiblings = [];
  let menuTl = null;
  let mobileCloseTl = null;
  let builtForMobile = null;
  let previewTl = null;
  let captionTl = null;
  let savedScrollY = 0;
  let savedSmootherTop = null;
  let previewToken = 0;
  let hoverTimer = 0;
  let imagesPredecoded = false;
  let touchStartX = 0;
  let touchStartY = 0;
  let swipeDrag = null;
  let activeSlot = "a";
  let currentPreviewSrc =
    previewImgA?.getAttribute("src") || previewImgA?.dataset.previewSrc || "";
  let inFlightTarget = null;
  let pendingPreview = null;
  let isDecodingPreview = false;
  const decodePromises = new Map();
  let cachedRowOffsets = [];
  let cachedRowHeights = [];

  const getActiveSlot = () =>
    activeSlot === "a"
      ? { layer: previewLayerA, img: previewImgA }
      : { layer: previewLayerB, img: previewImgB };

  const getStandbySlot = () =>
    activeSlot === "a"
      ? { layer: previewLayerB, img: previewImgB }
      : { layer: previewLayerA, img: previewImgA };

  const refreshRowOffsets = () => {
    cachedRowOffsets = productLinks.map((link) => link.parentElement?.offsetTop ?? 0);
    cachedRowHeights = productLinks.map((link) => link.offsetHeight || 52);
  };

  if (productsWrap && typeof ResizeObserver === "function") {
    const ro = new ResizeObserver(() => {
      if (openState && !isMobileSheet()) refreshRowOffsets();
    });
    ro.observe(productsWrap);
  }

  const moveIndicator = (targetLink, { instant = false } = {}) => {
    const idx = productLinks.indexOf(targetLink);
    if (idx === -1) return;

    productLinks.forEach((item) => item.classList.toggle("is-active", item === targetLink));
    if (!productIndicator || isMobileSheet()) return;

    if (!cachedRowOffsets.length) refreshRowOffsets();
    const y = cachedRowOffsets[idx] ?? 0;
    const baseH = productIndicator.offsetHeight || 52;
    const scaleY = (cachedRowHeights[idx] || baseH) / baseH;

    if (instant || isMotionReduced()) {
      gsap.killTweensOf(productIndicator);
      gsap.set(productIndicator, { y, scaleY, opacity: 1 });
      return;
    }

    gsap.to(productIndicator, {
      y,
      scaleY,
      opacity: 1,
      duration: 0.26,
      ease: MOTION_EASE.reveal,
      overwrite: "auto",
    });
  };

  const decodeImage = (src) => {
    if (!src) return Promise.resolve();
    if (decodePromises.has(src)) return decodePromises.get(src);
    const img = new Image();
    img.src = src;
    const promise = img.decode
      ? img.decode().catch(() => {})
      : new Promise((resolve) => {
          if (img.complete) {
            resolve();
          } else {
            img.onload = resolve;
            img.onerror = resolve;
          }
        });
    decodePromises.set(src, promise);
    return promise;
  };

  const decodeAllProductImages = () => {
    if (imagesPredecoded || !isDesktopPreviewMode()) return;
    imagesPredecoded = true;
    productLinks.forEach((link) => {
      decodeImage(link.dataset.previewImg);
    });
  };

  const setPreviewWillChange = (active) => {
    const valClip = active ? "clip-path, opacity" : "";
    const valTransform = active ? "transform" : "";
    const activeObj = getActiveSlot();
    const standbyObj = getStandbySlot();
    if (activeObj.layer) activeObj.layer.style.willChange = valTransform;
    if (activeObj.img) activeObj.img.style.willChange = "";
    if (standbyObj.layer) standbyObj.layer.style.willChange = valClip;
    if (standbyObj.img) standbyObj.img.style.willChange = valTransform;
    if (previewScrim) previewScrim.style.willChange = active ? "opacity" : "";
    if (previewEdge) previewEdge.style.willChange = active ? "transform, opacity" : "";
  };

  const updatePreviewCaption = (nextTitle, nextHref, { instant = false } = {}) => {
    if (previewFrame && nextHref) previewFrame.setAttribute("href", nextHref);
    if (!previewName || !nextTitle || previewName.textContent === nextTitle) return;

    captionTl?.kill();
    captionTl = null;
    previewName.textContent = nextTitle;

    if (instant || isMotionReduced()) {
      gsap.set(previewName, { clearProps: "opacity,transform" });
      return;
    }

    captionTl = gsap.fromTo(
      previewName,
      { opacity: 0, y: 8 },
      {
        opacity: 1,
        y: 0,
        duration: 0.24,
        ease: MOTION_EASE.reveal,
        clearProps: "opacity,transform",
      }
    );
  };

  const resetPreviewElements = () => {
    previewToken++;
    previewTl?.kill();
    previewTl = null;
    captionTl?.kill();
    captionTl = null;
    inFlightTarget = null;
    pendingPreview = null;
    isDecodingPreview = false;

    const activeObj = getActiveSlot();
    const standbyObj = getStandbySlot();
    [previewLayerA, previewLayerB, previewImgA, previewImgB, previewScrim, previewEdge].forEach(
      (el) => {
        if (el) el.style.willChange = "";
      }
    );
    gsap.set(
      [previewLayerA, previewLayerB, previewImgA, previewImgB, previewScrim, previewEdge, previewName].filter(Boolean),
      { clearProps: "clipPath,transform,opacity" }
    );
    if (activeObj.layer) {
      activeObj.layer.hidden = false;
      activeObj.layer.style.zIndex = "1";
    }
    if (standbyObj.layer) {
      standbyObj.layer.hidden = true;
      standbyObj.layer.style.zIndex = "3";
    }
  };

  const syncInitialPreview = (link) => {
    if (!link) return;
    resetPreviewElements();
    if (!isDesktopPreviewMode()) return;
    const src = link.dataset.previewImg || "";
    const title = link.dataset.previewTitle || "";
    const href = link.getAttribute("href") || "";
    const activeObj = getActiveSlot();
    if (activeObj.img && src) {
      activeObj.img.setAttribute("src", src);
      currentPreviewSrc = src;
    }
    updatePreviewCaption(title, href, { instant: true });
  };

  const finalizePreviewTransition = (target, token) => {
    if (token !== previewToken) return;
    activeSlot = activeSlot === "a" ? "b" : "a";
    currentPreviewSrc = target.src;
    inFlightTarget = null;
    previewTl = null;

    const newActive = getActiveSlot();
    const newStandby = getStandbySlot();
    [previewLayerA, previewLayerB, previewImgA, previewImgB, previewScrim, previewEdge].forEach(
      (el) => {
        if (el) el.style.willChange = "";
      }
    );
    if (newActive.layer) {
      newActive.layer.hidden = false;
      newActive.layer.style.zIndex = "1";
    }
    if (newStandby.layer) {
      newStandby.layer.hidden = true;
      newStandby.layer.style.zIndex = "3";
    }
    gsap.set(
      [previewLayerA, previewLayerB, previewImgA, previewImgB, previewScrim, previewEdge].filter(Boolean),
      { clearProps: "clipPath,transform,opacity" }
    );

    const queued = pendingPreview;
    pendingPreview = null;
    if (queued && openState) {
      if (queued.src !== currentPreviewSrc) {
        startPreviewTransition(queued);
      } else {
        updatePreviewCaption(queued.title, queued.href);
      }
    }
  };

  const startPreviewTransition = async (target) => {
    const token = ++previewToken;
    inFlightTarget = target;
    isDecodingPreview = true;

    await decodeImage(target.src);

    if (token !== previewToken || !openState) {
      isDecodingPreview = false;
      return;
    }

    const outgoing = getActiveSlot();
    const incoming = getStandbySlot();
    if (!outgoing.layer || !incoming.layer || !outgoing.img || !incoming.img) {
      isDecodingPreview = false;
      inFlightTarget = null;
      return;
    }

    incoming.img.setAttribute("src", target.src);
    if (incoming.img.decode) {
      await incoming.img.decode().catch(() => {});
    }
    isDecodingPreview = false;

    if (token !== previewToken || !openState) return;

    if (pendingPreview) {
      const latest = pendingPreview;
      pendingPreview = null;
      if (latest.src === currentPreviewSrc) {
        inFlightTarget = null;
        updatePreviewCaption(latest.title, latest.href);
        return;
      }
      if (latest.src !== target.src) {
        startPreviewTransition(latest);
        return;
      }
    }

    const reduced = isMotionReduced();
    outgoing.layer.hidden = false;
    outgoing.layer.style.zIndex = "1";
    incoming.layer.hidden = false;
    incoming.layer.style.zIndex = "3";

    if (reduced) {
      updatePreviewCaption(target.title, target.href, { instant: true });
      incoming.layer.style.willChange = "opacity";
      gsap.set(incoming.img, { clearProps: "transform" });
      gsap.set(outgoing.layer, { clearProps: "transform" });
      if (previewScrim) gsap.set(previewScrim, { opacity: 0 });
      if (previewEdge) gsap.set(previewEdge, { opacity: 0 });

      previewTl = gsap.timeline({
        onComplete: () => finalizePreviewTransition(target, token),
      });
      previewTl.fromTo(
        incoming.layer,
        { opacity: 0 },
        { opacity: 1, duration: 0.2, ease: "none" }
      );
      return;
    }

    updatePreviewCaption(target.title, target.href);
    setPreviewWillChange(true);

    const mediaH =
      previewMedia?.clientHeight ||
      Math.round((previewMedia?.clientWidth || 320) * 0.75);
    const startEdgeY = Math.max(0, mediaH - 2);

    previewTl = gsap.timeline({
      onComplete: () => finalizePreviewTransition(target, token),
    });

    previewTl
      .fromTo(
        incoming.layer,
        { clipPath: "inset(100% 0% 0% 0%)", opacity: 1 },
        { clipPath: "inset(0% 0% 0% 0%)", opacity: 1, duration: 0.65, ease: MOTION_EASE.door },
        0
      )
      .fromTo(
        incoming.img,
        { scale: 1.12, yPercent: 6 },
        { scale: 1, yPercent: 0, duration: 0.65, ease: MOTION_EASE.door },
        0
      )
      .fromTo(
        outgoing.layer,
        { yPercent: 0 },
        { yPercent: -4, duration: 0.65, ease: MOTION_EASE.door },
        0
      );

    if (previewScrim) {
      previewTl.fromTo(
        previewScrim,
        { opacity: 0 },
        { opacity: 0.55, duration: 0.65, ease: MOTION_EASE.door },
        0
      );
    }

    if (previewEdge) {
      previewTl
        .fromTo(
          previewEdge,
          { y: startEdgeY, opacity: 1 },
          { y: 0, duration: 0.65, ease: MOTION_EASE.door },
          0
        )
        .to(
          previewEdge,
          { opacity: 0, duration: 0.0975, ease: "none" },
          0.5525
        );
    }
  };

  const revealSingleDoorPreview = (nextSrc, nextTitle, nextHref) => {
    if (!nextSrc || !isDesktopPreviewMode()) return;

    const previewHidden =
      !previewCol || window.getComputedStyle(previewCol).display === "none";
    if (previewHidden || !previewLayerA || !previewLayerB || !previewMedia) {
      return;
    }

    const isAnimating = Boolean(previewTl && previewTl.isActive());
    if (isAnimating || isDecodingPreview) {
      if (nextSrc === inFlightTarget?.src) {
        pendingPreview = null;
        return;
      }
      pendingPreview = { src: nextSrc, title: nextTitle, href: nextHref };
      if (isAnimating) previewTl.timeScale(2);
      return;
    }

    if (nextSrc === currentPreviewSrc) {
      pendingPreview = null;
      updatePreviewCaption(nextTitle, nextHref);
      return;
    }

    startPreviewTransition({ src: nextSrc, title: nextTitle, href: nextHref });
  };

  const activateProduct = (link, { instantIndicator = false } = {}) => {
    if (!isDesktopPreviewMode()) return;
    moveIndicator(link, { instant: instantIndicator });
    revealSingleDoorPreview(
      link.dataset.previewImg,
      link.dataset.previewTitle || "",
      link.getAttribute("href") || ""
    );
  };

  productLinks.forEach((link) => {
    link.addEventListener("pointerenter", () => {
      if (!isDesktopPreviewMode()) return;
      clearTimeout(hoverTimer);
      hoverTimer = window.setTimeout(() => activateProduct(link), 80);
    });
    link.addEventListener("focus", () => {
      if (!isDesktopPreviewMode()) return;
      clearTimeout(hoverTimer);
      activateProduct(link);
    });
  });

  productsWrap?.addEventListener("pointerleave", () => {
    clearTimeout(hoverTimer);
  });

  const setBackgroundInert = (shouldInert) => {
    if (shouldInert) {
      inertSiblings = [...document.body.children].filter(
        (el) => el !== header && el !== menu && !el.classList.contains("skip")
      );
      inertSiblings.forEach((el) => {
        el.inert = true;
      });
    } else {
      inertSiblings.forEach((el) => {
        el.inert = false;
      });
      inertSiblings = [];
    }
  };

  const getFocusableInMenu = () => [
    menuBtn,
    ...qsa('a[href]:not([tabindex="-1"]), button:not([disabled]):not([tabindex="-1"])', menu).filter(
      (el) => el.offsetParent !== null || el.getClientRects().length > 0
    ),
  ];

  const mobileRevealNodes = [
    ...mobileLinkMasks,
    ...mobileLinkArrows,
    productsTitle,
    ...mobileCards,
    sheetBottom,
  ].filter(Boolean);

  const allAnimatedMenuNodes = [
    backdrop,
    headerDropBg,
    panel,
    panelRail,
    ...colEls,
    ...mobileRevealNodes,
  ].filter(Boolean);

  const setLayersWillChange = (active) => {
    const mobile = isMobileSheet();
    if (backdrop) backdrop.style.willChange = active ? "opacity" : "";
    if (headerDropBg) headerDropBg.style.willChange = active && !mobile ? "opacity" : "";
    if (panel) panel.style.willChange = active ? "clip-path, transform, opacity" : "";
    if (panelRail) panelRail.style.willChange = active && !mobile ? "transform" : "";
    if (mobile) {
      colEls.forEach((el) => {
        el.style.willChange = "";
      });
      mobileLinkMasks.forEach((el) => {
        el.style.willChange = active ? "transform" : "";
      });
      mobileLinkArrows.forEach((el) => {
        el.style.willChange = active ? "opacity" : "";
      });
      [productsTitle, ...mobileCards, sheetBottom].filter(Boolean).forEach((el) => {
        el.style.willChange = active ? "transform, opacity" : "";
      });
    } else {
      mobileRevealNodes.forEach((el) => {
        el.style.willChange = "";
      });
      colEls.forEach((el) => {
        el.style.willChange = active ? "transform, opacity" : "";
      });
    }
    productLinks.forEach((el) => {
      el.style.willChange = "";
    });
  };

  const applyMenuClosedVisualState = () => {
    const mobile = isMobileSheet();
    gsap.set(backdrop, { opacity: 0 });
    gsap.set(panel, { clipPath: "inset(0 0 100% 0)", y: 0, opacity: 1 });
    if (mobile) {
      gsap.set(colEls, { clearProps: "opacity,transform" });
      gsap.set(mobileLinkMasks, { yPercent: 100 });
      gsap.set(mobileLinkArrows, { opacity: 0 });
      if (productsTitle) gsap.set(productsTitle, { y: 10, opacity: 0 });
      gsap.set(mobileCards, { x: IS_EN ? 28 : -28, opacity: 0 });
      if (sheetBottom) gsap.set(sheetBottom, { y: 22, opacity: 0 });
    } else {
      gsap.set(headerDropBg, { opacity: 0 });
      gsap.set(panelRail, { scaleX: 0 });
      gsap.set(mobileRevealNodes, { clearProps: "opacity,transform,yPercent" });
      gsap.set(colEls, { y: 12, opacity: 0 });
    }
  };

  const restoreScrollPosition = () => {
    const smoother = ScrollSmoother.get();
    if (smoother) {
      if (
        savedSmootherTop !== null &&
        Math.abs(smoother.scrollTop() - savedSmootherTop) > 0.5
      ) {
        smoother.scrollTop(savedSmootherTop);
      }
      return;
    }
    if (Math.abs(window.scrollY - savedScrollY) > 0) {
      window.scrollTo({ top: savedScrollY, behavior: "auto" });
    }
  };

  const finishClose = () => {
    if (openState) return;
    clearTimeout(hoverTimer);
    swipeDrag = null;
    mobileCloseTl = null;
    resetPreviewElements();
    if (mobileCarousel) {
      mobileCarousel.classList.remove("is-grabbing", "is-gliding");
    }
    setLayersWillChange(false);
    menu.hidden = true;
    document.documentElement.classList.remove("menu-open", "menu-dark-header");
    header.classList.remove("is-menu-active");
    setBackgroundInert(false);
    gsap.set(allAnimatedMenuNodes, {
      clearProps: "opacity,clipPath,transform,scale,yPercent",
    });

    if (menuTl && menuTl.duration() === 0) {
      menuTl.kill();
      menuTl = null;
      builtForMobile = null;
    }

    const smoother = ScrollSmoother.get();
    smoother?.paused(false);
    restoreScrollPosition();
  };

  const buildMenuTimeline = () => {
    const mobile = isMobileSheet();
    if (menuTl && builtForMobile === mobile && menuTl.duration() > 0) return menuTl;

    menuTl?.kill();
    builtForMobile = mobile;

    menuTl = gsap.timeline({
      paused: true,
      onStart: () => setLayersWillChange(true),
      onUpdate: () => {
        if (!menuTl) return;
        const threshold = mobile ? 0.04 : 0.03;
        document.documentElement.classList.toggle(
          "menu-dark-header",
          menuTl.time() >= threshold
        );
      },
      onComplete: () => {
        setLayersWillChange(false);
        if (mobile && openState) {
          gsap.set(mobileRevealNodes, {
            clearProps: "opacity,transform,yPercent",
          });
        }
      },
      onReverseComplete: finishClose,
    });

    if (mobile) {
      menuTl
        .fromTo(
          backdrop,
          { opacity: 0 },
          { opacity: 1, duration: 0.36, ease: "none" },
          0
        )
        .fromTo(
          panel,
          { clipPath: "inset(0 0 100% 0)", y: 0, opacity: 1 },
          { clipPath: "inset(0 0 0% 0)", y: 0, opacity: 1, duration: 0.7, ease: MOTION_EASE.door },
          0
        )
        .fromTo(
          mobileLinkMasks,
          { yPercent: 100 },
          {
            yPercent: 0,
            duration: 0.42,
            stagger: 0.05,
            ease: MOTION_EASE.reveal,
          },
          0.245
        )
        .fromTo(
          mobileLinkArrows,
          { opacity: 0 },
          {
            opacity: (_, el) => (el.closest("[aria-current]") ? 1 : 0.52),
            duration: 0.32,
            stagger: 0.05,
            ease: MOTION_EASE.reveal,
          },
          0.245
        );
      if (productsTitle) {
        menuTl.fromTo(
          productsTitle,
          { y: 10, opacity: 0 },
          { y: 0, opacity: 1, duration: 0.32, ease: MOTION_EASE.reveal },
          0.28
        );
      }
      menuTl.fromTo(
        mobileCards,
        { x: IS_EN ? 28 : -28, opacity: 0 },
        {
          x: 0,
          opacity: 1,
          duration: 0.4,
          stagger: 0.06,
          ease: MOTION_EASE.reveal,
        },
        0.3
      );
      if (sheetBottom) {
        menuTl.fromTo(
          sheetBottom,
          { y: 22, opacity: 0 },
          { y: 0, opacity: 1, duration: 0.32, ease: MOTION_EASE.reveal },
          0.38
        );
      }
      return menuTl;
    }

    menuTl
      .fromTo(
        backdrop,
        { opacity: 0 },
        { opacity: 1, duration: 0.24, ease: "none" },
        0
      )
      .fromTo(
        headerDropBg,
        { opacity: 0 },
        { opacity: 1, duration: 0.16, ease: "none" },
        0
      )
      .fromTo(
        panel,
        { clipPath: "inset(0 0 100% 0)", opacity: 1 },
        { clipPath: "inset(0 0 0% 0)", opacity: 1, duration: 0.48, ease: MOTION_EASE.door },
        0
      )
      .fromTo(
        panelRail,
        { scaleX: 0 },
        { scaleX: 1, duration: 0.4, ease: MOTION_EASE.door },
        0.08
      )
      .fromTo(
        colEls,
        { y: 12, opacity: 0 },
        {
          y: 0,
          opacity: 1,
          duration: 0.32,
          stagger: 0.025,
          ease: MOTION_EASE.reveal,
        },
        0.08
      );

    return menuTl;
  };

  const openMenu = () => {
    if (openState) return;
    openState = true;
    mobileCloseTl?.kill();
    mobileCloseTl = null;
    try { navigator.vibrate?.(8); } catch {}

    const smoother = ScrollSmoother.get();
    savedScrollY = window.scrollY;
    savedSmootherTop = smoother ? smoother.scrollTop() : null;

    if (!isMotionReduced()) {
      const tl = buildMenuTimeline();
      applyMenuClosedVisualState();
      tl.invalidate();
      setLayersWillChange(true);
    }

    menu.hidden = false;
    document.documentElement.classList.add("menu-open");
    header.classList.add("is-menu-active");
    header.classList.remove("is-hidden");
    menuBtn.setAttribute("aria-expanded", "true");
    menuBtn.setAttribute("aria-label", UI_TEXT.closeMenuLabel);
    setBackgroundInert(true);
    smoother?.paused(true);
    if (panelScroll) panelScroll.scrollTop = 0;
    if (mobileCarousel) {
      mobileCarousel.classList.remove("is-grabbing", "is-gliding");
      mobileCarousel.scrollLeft = 0;
    }

    if (isDesktopPreviewMode()) {
      decodeAllProductImages();
    }
    if (!isMobileSheet()) {
      refreshRowOffsets();
      const initialProduct =
        qs(".door-product-link[aria-current]", menu) ||
        qs(".door-product-link.is-active", menu) ||
        productLinks[0];
      if (initialProduct) {
        moveIndicator(initialProduct, { instant: true });
        syncInitialPreview(initialProduct);
      }
    }

    if (isMotionReduced()) {
      menuTl?.pause(0);
      document.documentElement.classList.add("menu-dark-header");
      gsap.set(backdrop, { opacity: 1 });
      if (!isMobileSheet()) {
        gsap.set(headerDropBg, { opacity: 1 });
        gsap.set(panelRail, { scaleX: 1 });
      }
      gsap.set(panel, { clipPath: "none", y: 0, opacity: 0 });
      gsap.set([...colEls, ...productLinks, ...mobileRevealNodes].filter(Boolean), {
        clearProps: "opacity,transform,yPercent",
      });
      gsap.to(panel, {
        opacity: 1,
        duration: isMobileSheet() ? 0.2 : 0.15,
        ease: "none",
      });
    } else {
      const tl = buildMenuTimeline();
      tl.timeScale(1).play(0);
    }

    requestAnimationFrame(() => {
      if (!openState) return;
      restoreScrollPosition();
      primaryLinks[0]?.focus({ preventScroll: true });
      restoreScrollPosition();
    });
  };

  const closeMenu = ({ restoreFocus = true, instant = false } = {}) => {
    if (!openState) return;
    openState = false;
    swipeDrag = null;
    clearTimeout(hoverTimer);
    mobileCloseTl?.kill();
    mobileCloseTl = null;
    menuBtn.setAttribute("aria-expanded", "false");
    menuBtn.setAttribute("aria-label", UI_TEXT.openMenuLabel);
    if (!instant) {
      try { navigator.vibrate?.(8); } catch {}
    }

    const mobile = isMobileSheet();

    if (instant || (isMotionReduced() && !mobile)) {
      menuTl?.kill();
      menuTl = null;
      builtForMobile = null;
      gsap.killTweensOf(allAnimatedMenuNodes);
      gsap.set([backdrop, headerDropBg], { opacity: 0 });
      gsap.set(panel, { opacity: 0, clearProps: "clipPath" });
      finishClose();
    } else if (mobile && isMotionReduced()) {
      menuTl?.kill();
      menuTl = null;
      builtForMobile = null;
      gsap.killTweensOf(allAnimatedMenuNodes);
      setLayersWillChange(true);
      mobileCloseTl = gsap.to([panel, backdrop].filter(Boolean), {
        opacity: 0,
        duration: 0.2,
        ease: "none",
        onComplete: finishClose,
      });
    } else if (mobile) {
      menuTl?.pause();
      setLayersWillChange(true);
      mobileCloseTl = gsap.timeline({ onComplete: finishClose });
      mobileCloseTl
        .to(mobileRevealNodes, { opacity: 0, duration: 0.16, ease: "none" }, 0)
        .to(backdrop, { opacity: 0, duration: 0.34, ease: "none" }, 0.08)
        .to(
          panel,
          { clipPath: "inset(0 0 100% 0)", duration: 0.45, ease: MOTION_EASE.door },
          0
        )
        .call(
          () => {
            if (!openState) {
              document.documentElement.classList.remove("menu-dark-header");
            }
          },
          null,
          0.22
        );
    } else if (menuTl && menuTl.duration() > 0 && menuTl.time() > 0) {
      setLayersWillChange(true);
      const speed = Math.max(1, menuTl.duration() / 0.32);
      menuTl.timeScale(speed).reverse();
    } else {
      finishClose();
    }

    if (restoreFocus) {
      menuBtn.focus({ preventScroll: true });
      restoreScrollPosition();
    }
  };

  mqMobileSheet.addEventListener("change", (event) => {
    if (!event.matches && openState) {
      closeMenu({ restoreFocus: false, instant: true });
    }
    if (!openState && menuTl) {
      menuTl.kill();
      menuTl = null;
      builtForMobile = null;
    }
  });

  window.addEventListener("pageshow", (event) => {
    if (event.persisted && openState) {
      closeMenu({ restoreFocus: false, instant: true });
    }
  });

  // جلوگیری از رسیدن wheel/touch به صفحهٔ زیرین بدون ایجاد پرش اسکرول (بدون overflow:hidden روی html)
  const canScrollVertically = (el, deltaY) => {
    if (!el || el.scrollHeight <= el.clientHeight + 1) return false;
    if (deltaY < 0) return el.scrollTop > 0;
    if (deltaY > 0) return el.scrollTop + el.clientHeight < el.scrollHeight - 1;
    return true;
  };

  menu.addEventListener(
    "wheel",
    (event) => {
      if (!openState) return;
      if (
        mobileCarousel?.contains(event.target) &&
        Math.abs(event.deltaX) > Math.abs(event.deltaY)
      ) {
        return;
      }
      if (!panel?.contains(event.target) || !canScrollVertically(panelScroll, event.deltaY)) {
        event.preventDefault();
      }
    },
    { passive: false }
  );

  menu.addEventListener(
    "touchstart",
    (event) => {
      if (!openState || !event.touches[0]) return;
      const touch = event.touches[0];
      touchStartX = touch.clientX;
      touchStartY = touch.clientY;

      if (
        isMobileSheet() &&
        !isMotionReduced() &&
        event.touches.length === 1 &&
        panel?.contains(event.target)
      ) {
        const scrollTop = panelScroll?.scrollTop ?? 0;
        const scrollOverflow = Boolean(
          panelScroll && panelScroll.scrollHeight > panelScroll.clientHeight + 2
        );
        if (scrollTop <= 1 && !(scrollOverflow && panelScroll.contains(event.target))) {
          swipeDrag = {
            startX: touch.clientX,
            startY: touch.clientY,
            lastY: touch.clientY,
            lastT: performance.now(),
            vy: 0,
            lockedAxis: null,
          };
        } else {
          swipeDrag = null;
        }
      } else {
        swipeDrag = null;
      }
    },
    { passive: true }
  );

  menu.addEventListener(
    "touchmove",
    (event) => {
      if (!openState || !event.touches[0]) return;
      const touch = event.touches[0];
      const absDx = Math.abs(touchStartX - touch.clientX);
      const dyFromStart = touch.clientY - touchStartY;

      if (swipeDrag) {
        if (!swipeDrag.lockedAxis) {
          if (absDx > 6 || Math.abs(dyFromStart) > 6) {
            if (
              absDx >= Math.abs(dyFromStart) ||
              (mobileCarousel?.contains(event.target) && absDx >= Math.abs(dyFromStart))
            ) {
              swipeDrag = null;
            } else {
              swipeDrag.lockedAxis = "y";
              if (panel) panel.style.willChange = "transform";
            }
          }
        }
        if (swipeDrag?.lockedAxis === "y") {
          event.preventDefault();
          const now = performance.now();
          const dt = Math.max(1, now - swipeDrag.lastT);
          const instVy = (swipeDrag.lastY - touch.clientY) / dt;
          swipeDrag.vy = swipeDrag.vy * 0.65 + instVy * 0.35;
          swipeDrag.lastY = touch.clientY;
          swipeDrag.lastT = now;

          const translateY =
            dyFromStart < 0 ? dyFromStart : Math.min(56, dyFromStart * 0.22);
          gsap.set(panel, { y: translateY });
          return;
        }
      }

      const dy = touchStartY - touch.clientY;
      if (mobileCarousel?.contains(event.target) && absDx >= Math.abs(dy)) {
        return;
      }
      if (!panel?.contains(event.target) || !canScrollVertically(panelScroll, dy)) {
        event.preventDefault();
      }
    },
    { passive: false }
  );

  const endSheetSwipe = () => {
    if (!swipeDrag) return;
    const drag = swipeDrag;
    swipeDrag = null;
    if (drag.lockedAxis !== "y" || !openState) return;

    const upDist = Math.max(0, drag.startY - drag.lastY);
    const stale = performance.now() - drag.lastT > 90;
    const upVy = stale ? 0 : drag.vy;

    if (upDist >= 80 || (upDist > 20 && upVy > 0.5)) {
      closeMenu();
    } else if (panel) {
      gsap.to(panel, {
        y: 0,
        duration: 0.26,
        ease: MOTION_EASE.reveal,
        onComplete: () => {
          if (panel && openState) panel.style.willChange = "";
        },
      });
    }
  };

  menu.addEventListener("touchend", endSheetSwipe, { passive: true });
  menu.addEventListener("touchcancel", endSheetSwipe, { passive: true });

  if (mobileCarousel) {
    let grab = null;
    let suppressClick = false;
    let glideTween = null;

    const getSnapTarget = (projectedScroll) => {
      const current = mobileCarousel.scrollLeft;
      const rect = mobileCarousel.getBoundingClientRect();
      const cs = getComputedStyle(mobileCarousel);
      const isRtl = cs.direction === "rtl";
      const padStart = parseFloat(isRtl ? cs.paddingRight : cs.paddingLeft) || 0;
      const padEnd = parseFloat(isRtl ? cs.paddingLeft : cs.paddingRight) || 0;
      const startEdge = isRtl ? rect.right - padStart : rect.left + padStart;
      const cards = mobileCards;
      if (!cards.length) return projectedScroll;

      const lastRect = cards[cards.length - 1].getBoundingClientRect();
      const startBound = current + ((isRtl ? cards[0].getBoundingClientRect().right : cards[0].getBoundingClientRect().left) - startEdge);
      const endBound = isRtl
        ? current + (lastRect.left - (rect.left + padEnd))
        : current + (lastRect.right - (rect.right - padEnd));
      const minBound = Math.min(startBound, endBound);
      const maxBound = Math.max(startBound, endBound);

      let best = Math.min(maxBound, Math.max(minBound, projectedScroll));
      let bestDist = Infinity;
      for (const card of cards) {
        const cr = card.getBoundingClientRect();
        const raw = current + ((isRtl ? cr.right : cr.left) - startEdge);
        const clamped = Math.min(maxBound, Math.max(minBound, raw));
        const d = Math.abs(clamped - projectedScroll);
        if (d < bestDist) {
          bestDist = d;
          best = clamped;
        }
      }
      const endDist = Math.abs(endBound - projectedScroll);
      if (endDist < bestDist) best = endBound;
      return best;
    };

    mobileCarousel.addEventListener("dragstart", (e) => e.preventDefault());
    mobileCarousel.addEventListener("pointerdown", (e) => {
      if (e.pointerType === "touch" || (e.pointerType === "mouse" && e.button !== 0)) return;
      glideTween?.kill();
      glideTween = null;
      mobileCarousel.classList.remove("is-gliding");
      const now = performance.now();
      grab = {
        id: e.pointerId,
        startX: e.clientX,
        lastX: e.clientX,
        lastT: now,
        vx: 0,
        startScroll: mobileCarousel.scrollLeft,
        moved: false,
      };
    });
    mobileCarousel.addEventListener("pointermove", (e) => {
      if (!grab || e.pointerId !== grab.id) return;
      const now = performance.now();
      const dx = e.clientX - grab.startX;
      const dt = Math.max(1, now - grab.lastT);
      const instVx = (e.clientX - grab.lastX) / dt;
      grab.vx = grab.vx * 0.65 + instVx * 0.35;
      grab.lastX = e.clientX;
      grab.lastT = now;

      if (!grab.moved && Math.abs(dx) > 5) {
        grab.moved = true;
        mobileCarousel.classList.add("is-grabbing");
        try { mobileCarousel.setPointerCapture(e.pointerId); } catch {}
      }
      if (grab.moved) {
        e.preventDefault();
        mobileCarousel.scrollLeft = grab.startScroll - dx;
      }
    });
    const endGrab = (e) => {
      if (!grab || (e.pointerId !== undefined && e.pointerId !== grab.id)) return;
      const wasMoved = grab.moved;
      const stale = performance.now() - grab.lastT > 90;
      const vx = stale ? 0 : grab.vx;
      grab = null;
      mobileCarousel.classList.remove("is-grabbing");
      try { if (mobileCarousel.hasPointerCapture?.(e.pointerId)) mobileCarousel.releasePointerCapture(e.pointerId); } catch {}

      if (wasMoved) {
        suppressClick = true;
        requestAnimationFrame(() => { suppressClick = false; });

        const currentScroll = mobileCarousel.scrollLeft;
        const throwMs = isMotionReduced() ? 0 : 240;
        const projected = currentScroll - vx * throwMs;
        const targetScroll = getSnapTarget(projected);
        const dist = Math.abs(targetScroll - currentScroll);

        if (dist > 0.5 && !isMotionReduced()) {
          mobileCarousel.classList.add("is-gliding");
          const duration = Math.min(0.72, Math.max(0.36, 0.32 + dist / 850));
          const state = { scroll: currentScroll };
          glideTween = gsap.to(state, {
            scroll: targetScroll,
            duration,
            ease: "power3.out",
            onUpdate: () => {
              mobileCarousel.scrollLeft = state.scroll;
            },
            onComplete: () => {
              glideTween = null;
              mobileCarousel.classList.remove("is-gliding");
            },
            onInterrupt: () => {
              glideTween = null;
              mobileCarousel.classList.remove("is-gliding");
            },
          });
        } else {
          mobileCarousel.scrollLeft = targetScroll;
          mobileCarousel.classList.remove("is-gliding");
        }
      }
    };
    mobileCarousel.addEventListener("pointerup", endGrab);
    mobileCarousel.addEventListener("pointercancel", endGrab);
    mobileCarousel.addEventListener("click", (e) => {
      if (suppressClick) { e.preventDefault(); e.stopPropagation(); }
    }, true);
  }

  menuBtn.addEventListener("pointerenter", decodeAllProductImages, { passive: true });
  menuBtn.addEventListener("focus", decodeAllProductImages, { passive: true });

  menuBtn.addEventListener("click", () => {
    if (openState) {
      closeMenu();
    } else {
      openMenu();
    }
  });

  menu.addEventListener("click", (event) => {
    if (event.target === backdrop) {
      closeMenu();
    }
  });

  document.addEventListener("keydown", (event) => {
    if (!openState) return;
    if (event.key === "Escape") {
      event.preventDefault();
      closeMenu();
      return;
    }
    if (
      event.key === "PageUp" ||
      event.key === "PageDown" ||
      (event.key === " " && !event.target.closest?.("a, button"))
    ) {
      if (!canScrollVertically(panelScroll, event.key === "PageUp" ? -1 : 1)) {
        event.preventDefault();
      }
    }
    if (event.key === "Tab") {
      const focusables = getFocusableInMenu();
      if (!focusables.length) return;
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus({ preventScroll: true });
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus({ preventScroll: true });
      }
    }
  });

  qsa("a", menu).forEach((link) => {
    link.addEventListener("click", (event) => {
      if (event.defaultPrevented) return;
      closeMenu({ restoreFocus: false, instant: true });
    });
  });

  window.__doorMenuControl = {
    open: openMenu,
    close: closeMenu,
    getTimeline: () => buildMenuTimeline(),
    getScrollSnapshot: () => ({
      scrollY: window.scrollY,
      smootherTop: ScrollSmoother.get()?.scrollTop() ?? null,
    }),
    setProgress: (p) => {
      if (!openState) {
        openState = true;
        menu.hidden = false;
        document.documentElement.classList.add("menu-open");
        header.classList.add("is-menu-active");
        menuBtn.setAttribute("aria-expanded", "true");
      }
      const tl = buildMenuTimeline();
      tl.progress(p).pause();
      document.documentElement.classList.toggle(
        "menu-dark-header",
        tl.time() >= 0.08
      );
    },
  };

  return { isOpen: () => openState };
}

function initFooterResponsiveServices() {
  const details = qs(".footer-services-acc");
  if (!details) return;
  const mq = matchMedia("(min-width: 64em)");
  const sync = () => {
    details.open = mq.matches;
  };
  sync();
  mq.addEventListener("change", sync);
  details.addEventListener("toggle", () => {
    requestAnimationFrame(() => ScrollTrigger.refresh());
  });
}

function initChromeMotion(menuController) {
  const header = qs(".site-header");
  const headerCapsule = qs(".header-capsule", header);
  const headerCta = qs(".header-cta", header);
  const navLinks = qsa(".nav a", header);
  const ringCircle = qs(".menu-ring circle", header);
  const mobileDock = qs(".mobile-dock");

  const footer = qs(".site-footer");
  const footerCurtain = qs(".footer-curtain", footer);
  const footerDoorLeft = qs(".footer-door--left", footer);
  const footerDoorRight = qs(".footer-door--right", footer);
  const footerTitle = qs("#footer-cta-title", footer);
  const footerCtaBtns = qsa(".footer-cta-actions .btn", footer);
  const wordmarkSpan = qs(".footer-wordmark-track span", footer);

  let cleanups = [];
  let smoother = null;
  const mm = gsap.matchMedia();

  const buildMotion = () => {
    cleanups.forEach((fn) => fn());
    cleanups = [];
    mm.revert();
    if (smoother) {
      smoother.kill();
      smoother = null;
    }

    const reducedManual = isMotionReduced();

    mm.add(
      {
        desktop: MEDIA_QUERIES.desktop,
        mobile: MEDIA_QUERIES.mobile,
        reduced: MEDIA_QUERIES.reduced,
      },
      (context) => {
        const reduced = reducedManual || context.conditions.reduced;
        const isDesktop = context.conditions.desktop;
        const enableSmoother = isDesktop && !reduced && isDesktopSmootherEligible();

        if (enableSmoother) {
          gsap.registerPlugin(ScrollSmoother);
          ensureSmoothWrapper();
          ScrollSmoother.get()?.kill();
          smoother = ScrollSmoother.create({
            wrapper: "#smooth-wrapper",
            content: "#smooth-content",
            smooth: SMOOTH_SCROLL_SPEED,
            smoothTouch: 0,
            effects: false,
            normalizeScroll: false,
          });
          document.documentElement.dataset.smoother = "on";
        } else {
          ScrollSmoother.get()?.kill();
          smoother = null;
          document.documentElement.dataset.smoother = "off";
        }

        if (isDesktop) {
          header?.classList.remove("is-scrolled", "is-hidden");
          mobileDock?.classList.remove("is-hidden");

          if (enableSmoother) {
            const stickyPairs = [
              [".article-aside-sticky", ".article-layout"],
              [".detail-sticky", ".detail-split"],
              [".faq-aside", ".faq-split"],
            ];
            stickyPairs.forEach(([asideSel, containerSel]) => {
              const aside = qs(asideSel);
              const container = aside?.closest(containerSel);
              if (!aside || !container) return;
              ScrollTrigger.create({
                trigger: aside,
                start: () => {
                  const headerH = header?.getBoundingClientRect().height || 80;
                  return `top ${Math.round(headerH + 24)}px`;
                },
                end: () => `+=${Math.max(0, container.offsetHeight - aside.offsetHeight)}`,
                pin: aside,
                pinSpacing: false,
                invalidateOnRefresh: true,
                anticipatePin: 0,
              });
            });
          }

          if (ringCircle) {
            const updateRing = (progress) => {
              gsap.set(ringCircle, {
                strokeDashoffset: RING_CIRCUMFERENCE * (1 - progress),
              });
            };
            updateRing(0);
            ScrollTrigger.create({
              start: 0,
              end: "max",
              onUpdate: (self) => updateRing(self.progress),
            });
          }

          if (header && headerCapsule) {
            let isPill = false;

            const applyHeaderState = (scrollY) => {
              const nextPill = scrollY > 36 && !menuController.isOpen();
              if (nextPill !== isPill) {
                isPill = nextPill;
                header.classList.toggle("is-pill", isPill);
                if (reduced) {
                  gsap.set(headerCapsule, {
                    opacity: isPill ? 1 : 0,
                    scaleX: isPill ? 1 : 0.94,
                    y: isPill ? 0 : -4,
                    clearProps: isPill ? "transform" : "",
                  });
                } else {
                  gsap.to(headerCapsule, {
                    opacity: isPill ? 1 : 0,
                    scaleX: isPill ? 1 : 0.94,
                    y: isPill ? 0 : -4,
                    duration: MOTION_DUR.base,
                    ease: MOTION_EASE.door,
                    overwrite: "auto",
                    onComplete: () => {
                      if (isPill) gsap.set(headerCapsule, { clearProps: "transform" });
                    },
                  });
                }
              }
            };

            ScrollTrigger.create({
              start: 0,
              end: "max",
              onUpdate: (self) => applyHeaderState(self.scroll()),
            });

            applyHeaderState(window.scrollY);
          }

          if (!reduced) {
            navLinks.forEach((link) => cleanups.push(initTextRoll(link)));
            if (headerCta) cleanups.push(createMagnetic(headerCta, { strength: 0.2 }));
            footerCtaBtns.forEach((btn) =>
              cleanups.push(createMagnetic(btn, { strength: 0.2 }))
            );
          }
        } else {
          header?.classList.remove("is-pill");
          if (headerCapsule) gsap.set(headerCapsule, { clearProps: "all" });

          const formEl = qs("#contact, #quote-form");
          const getScrollY = () => getCurrentScrollY();
          let lastY = getScrollY();
          let scrollHidden = false;
          let contactVis = false;
          let kbdHide = window.visualViewport
            ? window.visualViewport.height < window.innerHeight * 0.78
            : false;

          const syncMobileChrome = (forcedY) => {
            const y = typeof forcedY === "number" ? forcedY : getScrollY();
            const menuOpen = menuController.isOpen();
            const activeEl = document.activeElement;
            const headerFocused = Boolean(header && activeEl && header.contains(activeEl));
            const inputFocused = /^(INPUT|TEXTAREA|SELECT)$/.test(activeEl?.tagName || "");

            if (header) {
              header.classList.toggle("is-scrolled", y > 16 && !menuOpen);
              header.classList.toggle(
                "is-hidden",
                scrollHidden && y > 80 && !menuOpen && !headerFocused
              );
            }
            if (mobileDock) {
              const hideDock =
                isContactPage() ||
                (scrollHidden && y > 80) ||
                menuOpen ||
                contactVis ||
                kbdHide ||
                inputFocused;
              mobileDock.classList.toggle("is-hidden", hideDock);
            }
          };

          const onScroll = () => {
            const y = getScrollY();
            const delta = y - lastY;
            if (y <= 16) {
              scrollHidden = false;
            } else if (delta > 6 && y > 80) {
              scrollHidden = true;
            } else if (delta < -4) {
              scrollHidden = false;
            }
            lastY = y;
            syncMobileChrome(y);
          };

          let focusOutTimer = 0;
          const onFocusIn = () => syncMobileChrome();
          const onFocusOut = () => {
            clearTimeout(focusOutTimer);
            focusOutTimer = window.setTimeout(() => syncMobileChrome(), 60);
          };
          const onVvResize = () => {
            if (!window.visualViewport) return;
            kbdHide = window.visualViewport.height < window.innerHeight * 0.78;
            syncMobileChrome();
          };

          window.addEventListener("scroll", onScroll, { passive: true });
          document.addEventListener("focusin", onFocusIn);
          document.addEventListener("focusout", onFocusOut);
          window.visualViewport?.addEventListener("resize", onVvResize);

          const classObs = new MutationObserver(() => syncMobileChrome());
          classObs.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ["class"],
          });

          let formObs = null;
          if (formEl) {
            formObs = new IntersectionObserver(
              (entries) => {
                contactVis = Boolean(entries[0]?.isIntersecting);
                syncMobileChrome();
              },
              { threshold: 0.05 }
            );
            formObs.observe(formEl);
          }

          syncMobileChrome();

          cleanups.push(() => {
            clearTimeout(focusOutTimer);
            window.removeEventListener("scroll", onScroll);
            document.removeEventListener("focusin", onFocusIn);
            document.removeEventListener("focusout", onFocusOut);
            window.visualViewport?.removeEventListener("resize", onVvResize);
            classObs.disconnect();
            formObs?.disconnect();
            header?.classList.remove("is-scrolled", "is-hidden");
            mobileDock?.classList.remove("is-hidden");
          });
        }

        if (footer) {
          if (isDesktop && !reduced) {
            const titleWords = footerTitle ? splitWords(footerTitle) : [];

            if (footerCurtain) {
              gsap.fromTo(
                footerCurtain,
                { yPercent: -16 },
                {
                  yPercent: 0,
                  ease: "none",
                  scrollTrigger: {
                    trigger: footer,
                    start: "top bottom",
                    end: "bottom bottom",
                    scrub: true,
                  },
                }
              );
            }

            if (footerDoorLeft && footerDoorRight) {
              gsap.fromTo(
                footerDoorLeft,
                { xPercent: -24 },
                {
                  xPercent: -94,
                  ease: "none",
                  scrollTrigger: {
                    trigger: footer,
                    start: "top 94%",
                    end: "top 26%",
                    scrub: 0.65,
                  },
                }
              );
              gsap.fromTo(
                footerDoorRight,
                { xPercent: 24 },
                {
                  xPercent: 94,
                  ease: "none",
                  scrollTrigger: {
                    trigger: footer,
                    start: "top 94%",
                    end: "top 26%",
                    scrub: 0.65,
                  },
                }
              );
            }

            if (titleWords.length) {
              gsap.fromTo(
                titleWords,
                { yPercent: 105, opacity: 0 },
                {
                  yPercent: 0,
                  opacity: 1,
                  duration: 0.62,
                  stagger: 0.06,
                  ease: MOTION_EASE.reveal,
                  clearProps: "transform,opacity",
                  scrollTrigger: {
                    trigger: footerTitle,
                    start: "top 92%",
                    once: true,
                  },
                }
              );
            }

            if (wordmarkSpan) {
              gsap.fromTo(
                wordmarkSpan,
                { xPercent: IS_EN ? -5 : 5 },
                {
                  xPercent: 0,
                  ease: "none",
                  scrollTrigger: {
                    trigger: footer,
                    start: "top 75%",
                    end: "bottom bottom",
                    scrub: 0.85,
                  },
                }
              );
            }
          } else {
            if (footerCurtain) gsap.set(footerCurtain, { yPercent: 0, clearProps: "transform" });
            if (isDesktop && footerDoorLeft) gsap.set(footerDoorLeft, { xPercent: -94 });
            if (isDesktop && footerDoorRight) gsap.set(footerDoorRight, { xPercent: 94 });
            if (isDesktop && wordmarkSpan) gsap.set(wordmarkSpan, { xPercent: 0 });
          }
        }

        return () => {
          if (smoother) {
            smoother.kill();
            smoother = null;
          }
          document.documentElement.dataset.smoother = "off";
        };
      }
    );
  };

  document.documentElement.classList.add("gsap-ready");
  buildMotion();

  let lastPaused = isMotionReduced();
  const observer = new MutationObserver(() => {
    const nowPaused = isMotionReduced();
    if (nowPaused !== lastPaused) {
      lastPaused = nowPaused;
      buildMotion();
    }
  });
  observer.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ["class"],
  });

  document.fonts?.ready.then(() => ScrollTrigger.refresh());
  window.addEventListener("load", () => ScrollTrigger.refresh(), { once: true });

  const mainEl = qs("main");
  if (mainEl && typeof ResizeObserver === "function") {
    let refreshTimer = 0;
    const ro = new ResizeObserver(() => {
      clearTimeout(refreshTimer);
      refreshTimer = setTimeout(() => ScrollTrigger.refresh(), 90);
    });
    ro.observe(mainEl);
  }
}

function initGlobalAnchorScroll() {
  document.addEventListener("click", (event) => {
    const link = event.target?.closest?.('a[href^="#"]');
    if (
      !link ||
      event.defaultPrevented ||
      event.ctrlKey ||
      event.metaKey ||
      event.shiftKey ||
      event.altKey
    ) {
      return;
    }

    const hash = link.getAttribute("href") || "";
    if (hash.length <= 1) return;

    if (hash === "#services" && typeof window.__servicesRevealY === "function") {
      event.preventDefault();
      window.__onServicesAnchor?.();
      scrollToY(() => window.__servicesRevealY() + 1);
      return;
    }

    const target = document.getElementById(hash.slice(1));
    if (!target) return;

    event.preventDefault();
    const headerH = qs(".site-header")?.getBoundingClientRect().height || 80;
    const offset = Math.round(headerH + 24);
    const onDone = link.closest(".catalog-nav")
      ? () => {
          target.tabIndex = -1;
          target.focus({ preventScroll: true });
        }
      : undefined;

    if (typeof window.__resolveHomeAnchorY === "function") {
      const customY = window.__resolveHomeAnchorY(target, link, offset);
      if (typeof customY === "function" || typeof customY === "number") {
        scrollToY(customY, { onDone });
        return;
      }
    }

    scrollToElement(target, { offset, onDone });
  });
}

function initToTop() {
  const btn = qs("[data-to-top]");
  if (!btn) return;
  btn.addEventListener("click", () => scrollToTop());
}

function initMobileContactCollapse() {
  const sec = qs("#contact");
  const head = sec && qs(".section-head", sec);
  const grid = sec && qs(".contact-grid", sec);
  if (!sec || !head || !grid) return;

  const box = document.createElement("div");
  box.className = "contact-mobile-trigger";
  box.innerHTML = `<p class="contact-mobile-hours">${escapeHtml(UI_TEXT.mobileContactHours)}</p><button class="btn btn--primary contact-toggle-btn" type="button" aria-expanded="false" aria-controls="quote-form">${escapeHtml(UI_TEXT.mobileContactOpenBtn)}</button>`;
  head.after(box);

  const btn = qs(".contact-toggle-btn", box);
  const setOpen = (open) => {
    sec.classList.toggle("is-collapsed", !open);
    btn.setAttribute("aria-expanded", String(open));
    btn.classList.toggle("btn--primary", !open);
    btn.classList.toggle("btn--secondary", open);
    btn.textContent = open
      ? UI_TEXT.mobileContactCloseBtn
      : UI_TEXT.mobileContactOpenBtn;
  };

  setOpen(location.hash === "#contact");
  btn.addEventListener("click", () => setOpen(sec.classList.contains("is-collapsed")));
  document.addEventListener(
    "click",
    (e) => {
      if (e.target.closest('a[href="#contact"], [data-consult]')) setOpen(true);
    },
    true
  );
}

export function initChrome() {
  if (document.documentElement.dataset.chromeInit === "true") return;
  document.documentElement.dataset.chromeInit = "true";
  document.documentElement.classList.add("chrome-js");

  mountHeaderMenuAndFooter();
  injectSpeculationRules();
  applyContactLinks(document);
  initFooterResponsiveServices();
  initGlobalAnchorScroll();
  initToTop();
  initMobileContactCollapse();

  const menuController = setupDoorMenuController();
  initChromeMotion(menuController);
  markReadyMilestone("chrome");
}

if (typeof window !== "undefined") {
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => initChrome(), {
      once: true,
    });
  } else {
    initChrome();
  }
}
