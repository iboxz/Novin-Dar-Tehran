const IS_EN =
  typeof document !== "undefined" &&
  document.documentElement.lang?.toLowerCase().startsWith("en");

const FA_DIGITS = "۰۱۲۳۴۵۶۷۸۹";
const fa = (value) =>
  String(value).replace(/\d/g, (digit) => FA_DIGITS[Number(digit)]);
const numLabel = (value) => (IS_EN ? String(value) : fa(value));

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

export const GALLERY_IMAGES = {
  /* NDT:region:gallery_images_fa:start */
  jack: [
    { src: "parking-gate-openers.png", title: "درب پارکینگی با جک بازویی", alt: "درب پارکینگی دو لنگه با دو جک بازویی نصب‌شده روی پایه‌های سنگی" },
    { src: "gate-system-2.jpg", title: "درب حیاط با بازشوی بازویی", alt: "درب حیاط دو لنگه با روکش چوب و بازشوی بازویی" },
    { src: "parking-gate-openers-2.jpg", title: "درب پارکینگی چوبی", alt: "درب پارکینگی چوبی با جک بازویی در محوطه‌ای کوهستانی" },
    { src: "parking-gate-openers-3.jpg", title: "درب حیاط مشکی", alt: "درب حیاط مشکی با بازشوی بازویی در حال باز شدن" },
    { src: "gate-system-1.jpg", title: "درب حیاط در شب", alt: "درب حیاط دو لنگه با جک بازویی و نورپردازی شبانه" },
  ],
  glass: [
    { src: "automatic-glass-doors.png", title: "ورودی ساختمان اداری", alt: "درب شیشه‌ای اتوماتیک دو لنگه در ورودی ساختمان اداری" },
    { src: "automatic-glass-doors-2.jpg", title: "درب شیشه‌ای کشویی", alt: "درب شیشه‌ای اتوماتیک کشویی در ورودی ساختمان" },
    { src: "Gemini_Generated_Image_qs8r8oqs8r8oqs8r.jpg", title: "ورودی فروشگاه", alt: "درب شیشه‌ای اتوماتیک در ورودی یک فروشگاه" },
  ],
  shutter: [
    { src: "transparent-roller-shutters.jpg", title: "کرکره شفاف فروشگاهی", alt: "کرکره برقی شفاف در ورودی یک فروشگاه" },
    { src: "roller-shutters-2.jpg", title: "کرکره طرح چوب", alt: "کرکره برقی با تیغه‌های طرح چوب" },
    { src: "roller-shutters-3.jpg", title: "کرکره طرح چوب در نمای آجری", alt: "کرکره برقی طرح چوب در نمای آجری" },
  ],
  barrier: [
    { src: "automatic-barriers.jpg", title: "راهبند ورودی مجتمع", alt: "راهبند اتوماتیک در ورودی مجتمع مسکونی" },
    { src: "automatic-barriers-2.jpg", title: "راهبند در حال باز شدن", alt: "راهبند اتوماتیک در حال باز شدن در ورودی شهرک" },
    { src: "automatic-barriers-3.jpg", title: "راهبند شبانه", alt: "راهبند اتوماتیک با بازوی روشن در ورودی پارکینگ طبقاتی" },
  ],
  balcony: [
    { src: "glass-balustrade.jpg", title: "تراس چوبی", alt: "شیشهٔ بالکنی در تراس چوبی یک آپارتمان" },
    { src: "glass-balust-3.jpg", title: "نمای شهر", alt: "شیشهٔ بالکنی با نمای شهر و برج میلاد" },
    { src: "glass-facade.jpg", title: "نمای شیشه‌ای ساختمان", alt: "نمای شیشه‌ای بالکن‌های یک ساختمان مسکونی" },
    { src: "folding-doors.jpg", title: "درب فولدینگ شیشه‌ای", alt: "درب فولدینگ شیشه‌ای در نمای چوبی یک ساختمان" },
  ],
  folding: [
    { src: "sectional-doors.jpg", title: "درب سکشنال سبز", alt: "درب فولدینگ سبز با پنجره‌های باریک در نمای ویلا" },
    { src: "glass-balustrade-2.jpg", title: "شیشهٔ تاشو", alt: "فولدینگ بالکنی تاشو در تراس یک کافه" },
  ],
  sectional: [
    { src: "sectional-doors-2.jpg", title: "درب سکشنال شیشه‌ای مات", alt: "درب سکشنال با پنل‌های شیشه‌ای مات در نمای سنگی" },
    { src: "parking-gate-openers-4.jpg", title: "درب پارکینگی زیرسقفی", alt: "درب پارکینگی سکشنال زیرسقفی در نمای بیرونی ویلا" },
    { src: "roller-shutters.jpg", title: "کرکره با تیغه‌های عریض", alt: "درب سکشنال با تیغه‌های عریض کرکره‌ای در نمای سنگی" },
  ],
  /* NDT:region:gallery_images_fa:end */
};

export const GALLERY_IMAGES_EN = {
  /* NDT:region:gallery_images_en:start */
  jack: [
    { src: "parking-gate-openers.png", title: "Swinging Parking Gate with Arm Openers", alt: "Double-leaf swing parking gate fitted with dual electromechanical arm openers on stone pillars" },
    { src: "gate-system-2.jpg", title: "Wood-Clad Courtyard Swing Gate", alt: "Double-leaf wood-clad courtyard gate with articulated arm operators" },
    { src: "parking-gate-openers-2.jpg", title: "Timber Drive Gate in Hillside Setting", alt: "Timber double parking gate with automatic swing arm operators" },
    { src: "parking-gate-openers-3.jpg", title: "Black Steel Gate Mid-Opening", alt: "Matte black steel courtyard gate opening smoothly via arm actuators" },
    { src: "gate-system-1.jpg", title: "Illuminated Gate Entrance at Dusk", alt: "Double-leaf automatic swing gate with architectural evening lighting" },
  ],
  glass: [
    { src: "automatic-glass-doors.png", title: "Corporate Lobby Sliding Entrance", alt: "Biparting automatic sliding glass doors at a commercial office entrance" },
    { src: "automatic-glass-doors-2.jpg", title: "Frameless Automatic Glass Door", alt: "Sensor-activated automatic sliding glass entrance system" },
    { src: "Gemini_Generated_Image_qs8r8oqs8r8oqs8r.jpg", title: "Retail Storefront Automatic Entrance", alt: "Commercial storefront fitted with wide-opening automatic glass doors" },
  ],
  shutter: [
    { src: "transparent-roller-shutters.jpg", title: "Polycarbonate Transparent Shop Shutter", alt: "Clear polycarbonate security roller shutter installed on a retail facade" },
    { src: "roller-shutters-2.jpg", title: "Wood-Grain Aluminum Slats", alt: "Motorized roller shutter featuring warm wood-grain aluminum slats" },
    { src: "roller-shutters-3.jpg", title: "Wood-Finish Shutter on Brick Facade", alt: "Rolling security shutter paired with exposed brick residential architecture" },
  ],
  barrier: [
    { src: "automatic-barriers.jpg", title: "Residential Complex Boom Barrier", alt: "Automatic traffic boom barrier controlling entry to a residential compound" },
    { src: "automatic-barriers-2.jpg", title: "Estate Gate Barrier Opening", alt: "High-cycle electromechanical boom barrier raised for incoming traffic" },
    { src: "automatic-barriers-3.jpg", title: "Illuminated Night Parking Barrier", alt: "LED-lit automatic boom arm operating at a multi-story parking deck" },
  ],
  balcony: [
    { src: "glass-balustrade.jpg", title: "Timber-Deck Balcony Enclosure", alt: "Frameless sliding-folding tempered balcony glass enclosure on a wood deck" },
    { src: "glass-balust-3.jpg", title: "Panoramic City View Glazing", alt: "Clear tempered balcony glass system overlooking the Tehran skyline" },
    { src: "glass-facade.jpg", title: "Multi-Unit Glass Balcony Facade", alt: "Uniform architectural balcony glazing across a contemporary apartment building" },
    { src: "folding-doors.jpg", title: "Timber-Framed Folding Glass Wall", alt: "Full-height folding glass terrace enclosure set in natural timber framing" },
  ],
  folding: [
    { src: "sectional-doors.jpg", title: "Olive-Green Folding Garage Door", alt: "Architectural folding garage door with slim vertical glazing panels" },
    { src: "glass-balustrade-2.jpg", title: "Bifold Cafe Terrace Partition", alt: "Retractable folding glass doors opening a cafe terrace completely" },
  ],
  sectional: [
    { src: "sectional-doors-2.jpg", title: "Frosted-Glass Sectional Garage Door", alt: "Overhead sectional garage door with insulated frames and frosted glass inserts" },
    { src: "parking-gate-openers-4.jpg", title: "Flush Overhead Villa Garage Door", alt: "Modern overhead sectional door integrated seamlessly into a stone villa facade" },
    { src: "roller-shutters.jpg", title: "Wide-Panel Overhead Door", alt: "Wide horizontal-slat overhead garage door set into stone cladding" },
  ],
  /* NDT:region:gallery_images_en:end */
};

function createPhotoSlide(image, index, total) {
  const slide = document.createElement("figure");
  slide.className = "gallery-slide gallery-slide--photo";
  slide.setAttribute("role", "group");
  slide.setAttribute("aria-roledescription", IS_EN ? "Slide" : "اسلاید");
  slide.setAttribute(
    "aria-label",
    IS_EN
      ? `${index + 1} of ${total}: ${image.title}`
      : `${fa(index + 1)} از ${fa(total)}: ${image.title}`
  );

  const img = document.createElement("img");
  img.src = new URL(`../assets/projects-images/${image.src}`, import.meta.url).href;
  img.alt = image.alt;
  img.loading = "lazy";
  img.decoding = "async";
  img.draggable = false;
  slide.append(img);
  return slide;
}

function createDots(dotGroup, images, hasThreeD = true) {
  if (!dotGroup) return [];
  const fragment = document.createDocumentFragment();
  const labels = [
    ...(hasThreeD ? [IS_EN ? "3D View" : "نمای سه‌بعدی"] : []),
    ...images.map((image, index) =>
      IS_EN
        ? `Photo ${index + 1}: ${image.title}`
        : `تصویر ${fa(index + 1)}: ${image.title}`
    ),
  ];

  labels.forEach((label, index) => {
    const dot = document.createElement("button");
    dot.className = "gallery-dot";
    dot.type = "button";
    dot.setAttribute("aria-label", label);
    dot.setAttribute("aria-current", index === 0 ? "true" : "false");
    if (index !== 0) dot.tabIndex = -1;
    fragment.append(dot);
  });
  dotGroup.replaceChildren(fragment);
  return [...dotGroup.querySelectorAll(".gallery-dot")];
}

function initGallery(stage) {
  const viewport = stage.querySelector("[data-gallery-viewport]");
  const track = stage.querySelector("[data-gallery-track]");
  if (!viewport || !track) return;

  const isRtl =
    getComputedStyle(stage).direction === "rtl" ||
    getComputedStyle(document.documentElement).direction === "rtl";
  const dirSign = isRtl ? 1 : -1;

  const service = stage.closest("[data-service]")?.dataset.service;
  const images = (IS_EN ? GALLERY_IMAGES_EN : GALLERY_IMAGES)[service];
  const threeDSlide = track.querySelector(".gallery-slide--3d");
  const hasThreeD = Boolean(threeDSlide);

  if (!hasThreeD) {
    const existingPhotos = [...track.querySelectorAll(".gallery-slide--photo")];
    const sourceImages = Array.isArray(images) && images.length
      ? images
      : existingPhotos.map((el, idx) => ({
          src: el.querySelector("img")?.getAttribute("src") || "",
          title: el.getAttribute("aria-label") || String(idx + 1),
          alt: el.querySelector("img")?.getAttribute("alt") || "",
        }));

    if (Array.isArray(images) && images.length) {
      const fragment = document.createDocumentFragment();
      images.forEach((image, index) => {
        const slide = createPhotoSlide(image, index, images.length);
        if (index === 0) {
          const img = slide.querySelector("img");
          if (img) {
            img.loading = "eager";
            img.fetchPriority = "high";
          }
        }
        fragment.append(slide);
      });
      track.querySelectorAll(".gallery-slide--photo").forEach((slide) => slide.remove());
      track.append(fragment);
    }

    const slides = [...track.children].filter((el) =>
      el.classList.contains("gallery-slide")
    );
    if (!slides.length) return;

    stage.dataset.slideKind = "photo";
    const total = slides.length;
    const deck = stage.querySelector(".gallery-deck");
    const progressWrap = stage.querySelector(".gallery-progress");
    const prevButton = stage.querySelector("[data-gallery-prev]");
    const nextButton = stage.querySelector("[data-gallery-next]");
    const dotGroup = stage.querySelector(".gallery-dots");
    const progressBar = stage.querySelector(".gallery-progress span");
    const liveRegion = stage.querySelector("[data-gallery-live]");

    if (total === 1) {
      slides[0].classList.add("is-active");
      slides[0].removeAttribute("aria-hidden");
      slides[0].removeAttribute("inert");
      if (deck) deck.hidden = true;
      if (progressWrap) progressWrap.hidden = true;
      return;
    }

    const dots = createDots(dotGroup, sourceImages, false);
    const isThreeD = () => false;
    const threeDHost = null;

    let current = 0;
    let pointer = null;

    const animateFlip = () => {
      track.classList.remove("is-dragging");
      track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
    };

    const syncUI = () => {
      stage.dataset.slideKind = "photo";
      if (progressBar) {
        progressBar.style.transform = `scaleX(${(current + 1) / total})`;
      }
      if (prevButton) prevButton.disabled = current === 0;
      if (nextButton) nextButton.disabled = current === total - 1;
      dots.forEach((dot, index) => {
        const active = index === current;
        dot.setAttribute("aria-current", active ? "true" : "false");
        dot.tabIndex = active ? 0 : -1;
      });
      slides.forEach((slide, index) => {
        const active = index === current;
        slide.classList.toggle("is-active", active);
        slide.toggleAttribute("inert", !active);
        if (active) slide.removeAttribute("aria-hidden");
        else slide.setAttribute("aria-hidden", "true");
      });
      if (liveRegion) {
        liveRegion.textContent = IS_EN
          ? `Photo ${numLabel(current + 1)} of ${numLabel(total)}`
          : `تصویر ${fa(current + 1)} از ${fa(total)}`;
      }
    };

    const goTo = (index, options = {}) => {
      const { instant = false, focusViewport = false } = options;
      current = clamp(index, 0, total - 1);
      if (instant) {
        track.classList.add("is-instant");
        track.classList.remove("is-dragging");
        track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
        void track.offsetWidth;
        requestAnimationFrame(() => track.classList.remove("is-instant"));
      } else {
        animateFlip();
      }
      syncUI();
      if (focusViewport) viewport.focus({ preventScroll: true });
    };

    prevButton?.addEventListener("click", () => goTo(current - 1));
    nextButton?.addEventListener("click", () => goTo(current + 1));
    dots.forEach((dot, index) => dot.addEventListener("click", () => goTo(index)));

    dotGroup?.addEventListener("keydown", (event) => {
      let target = null;
      if (event.key === "ArrowLeft") target = current + (isRtl ? 1 : -1);
      else if (event.key === "ArrowRight") target = current + (isRtl ? -1 : 1);
      else if (event.key === "Home") target = 0;
      else if (event.key === "End") target = total - 1;
      if (target === null) return;
      event.preventDefault();
      target = clamp(target, 0, total - 1);
      goTo(target);
      dots[target]?.focus({ preventScroll: true });
    });

    viewport.addEventListener("keydown", (event) => {
      let target = null;
      if (event.key === "ArrowLeft") target = current + (isRtl ? 1 : -1);
      else if (event.key === "ArrowRight") target = current + (isRtl ? -1 : 1);
      else if (event.key === "Home") target = 0;
      else if (event.key === "End") target = total - 1;
      if (target === null) return;
      event.preventDefault();
      goTo(target);
    });

    viewport.addEventListener("dragstart", (event) => event.preventDefault());
    viewport.addEventListener("pointerdown", (event) => {
      if (!event.isPrimary) return;
      if (event.pointerType === "mouse" && event.button !== 0) return;
      if (event.target.closest("button, a, input, select, textarea")) return;
      pointer = { id: event.pointerId, startX: event.clientX, startY: event.clientY, startedAt: performance.now(), axis: null };
    });
    viewport.addEventListener("pointermove", (event) => {
      if (!pointer || event.pointerId !== pointer.id) return;
      const dx = event.clientX - pointer.startX;
      const dy = event.clientY - pointer.startY;
      if (!pointer.axis) {
        if (Math.abs(dx) < 7 && Math.abs(dy) < 7) return;
        if (Math.abs(dy) >= Math.abs(dx)) { pointer = null; return; }
        pointer.axis = "x";
        try { viewport.setPointerCapture(event.pointerId); } catch {}
        track.classList.add("is-dragging");
      }
      event.preventDefault();
      let offset = dx;
      const pullingPastStart = isRtl ? offset < 0 : offset > 0;
      const pullingPastEnd = isRtl ? offset > 0 : offset < 0;
      if ((current === 0 && pullingPastStart) || (current === total - 1 && pullingPastEnd)) offset *= 0.28;
      pointer.rawOffset = dx;
      track.style.transform = `translate3d(calc(${dirSign * current * 100}% + ${offset}px), 0, 0)`;
    });
    const resetPhotoPointer = () => {
      const captured = pointer;
      pointer = null;
      track.classList.remove("is-dragging");
      track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
      if (captured?.id !== undefined && viewport.hasPointerCapture?.(captured.id)) viewport.releasePointerCapture(captured.id);
    };
    viewport.addEventListener("pointerup", () => {
      if (!pointer) return;
      const { axis, rawOffset = 0, startedAt } = pointer;
      const velocity = rawOffset / Math.max(1, performance.now() - startedAt);
      const threshold = Math.min(88, Math.max(42, viewport.clientWidth * 0.15));
      track.classList.remove("is-dragging");
      if (axis !== "x") { resetPhotoPointer(); return; }
      const wantsNext = isRtl ? rawOffset > threshold || (velocity > 0.5 && rawOffset > 18) : rawOffset < -threshold || (velocity < -0.5 && rawOffset < -18);
      const wantsPrev = isRtl ? rawOffset < -threshold || (velocity < -0.5 && rawOffset < -18) : rawOffset > threshold || (velocity > 0.5 && rawOffset > 18);
      let nextIdx = current;
      if (wantsNext) nextIdx = Math.min(total - 1, current + 1);
      else if (wantsPrev) nextIdx = Math.max(0, current - 1);
      pointer = null;
      if (nextIdx !== current) goTo(nextIdx);
      else track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
    });
    viewport.addEventListener("pointercancel", resetPhotoPointer);
    void threeDHost;
    void isThreeD;
    goTo(0, { instant: true });
    return;
  }

  if (!images) {
    console.error(`Missing gallery image configuration for service: ${service}`);
    return;
  }
  const total = images.length + 1;
  const fragment = document.createDocumentFragment();
  images.forEach((image, index) => fragment.append(createPhotoSlide(image, index + 1, total)));
  track.querySelectorAll(".gallery-slide--photo").forEach((slide) => slide.remove());
  track.append(fragment);
  threeDSlide.setAttribute(
    "aria-label",
    IS_EN ? `1 of ${total}: 3D View` : `${fa(1)} از ${fa(total)}: نمای سه‌بعدی`
  );

  const slides = [...track.children].filter((el) =>
    el.classList.contains("gallery-slide")
  );
  if (slides.length < 2) return;

  const dots = createDots(stage.querySelector(".gallery-dots"), images);
  const prevButton = stage.querySelector("[data-gallery-prev]");
  const nextButton = stage.querySelector("[data-gallery-next]");
  const openButton = stage.querySelector("[data-gallery-open]");
  const progressBar = stage.querySelector(".gallery-progress span");
  const liveRegion = stage.querySelector("[data-gallery-live]");

  const isThreeD = (index) => index === 0;
  const threeDHost = threeDSlide?.querySelector(".render-host") || null;

  let current = 0;
  let pointer = null;

  const animateFlip = () => {
    track.classList.remove("is-dragging");
    track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
  };

  const syncUI = () => {
    const onThreeD = isThreeD(current);

    stage.dataset.slideKind = onThreeD ? "3d" : "photo";

    if (progressBar) {
      progressBar.style.transform = `scaleX(${(current + 1) / total})`;
    }

    if (prevButton) prevButton.disabled = current === 0;
    if (nextButton) nextButton.disabled = current === total - 1;

    dots.forEach((dot, index) => {
      const active = index === current;
      dot.setAttribute("aria-current", active ? "true" : "false");
      dot.tabIndex = active ? 0 : -1;
    });

    slides.forEach((slide, index) => {
      const active = index === current;
      slide.classList.toggle("is-active", active);
      slide.toggleAttribute("inert", !active);
      if (active) {
        slide.removeAttribute("aria-hidden");
      } else {
        slide.setAttribute("aria-hidden", "true");
      }
    });

    if (liveRegion) {
      liveRegion.textContent = IS_EN
        ? `${onThreeD ? "3D View" : "Photo"} ${numLabel(current + 1)} of ${numLabel(total)}`
        : `${onThreeD ? "نمای سه‌بعدی" : "تصویر"} ${fa(current + 1)} از ${fa(total)}`;
    }

    if (onThreeD && threeDHost) {
      requestAnimationFrame(() => {
        threeDHost.dispatchEvent(new CustomEvent("gallery:activate"));
      });
    }
  };

  const goTo = (index, options = {}) => {
    const { instant = false, focusViewport = false } = options;
    const target = clamp(index, 0, total - 1);
    current = target;

    if (instant) {
      track.classList.add("is-instant");
      track.classList.remove("is-dragging");
      track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
      void track.offsetWidth;
      requestAnimationFrame(() => track.classList.remove("is-instant"));
    } else {
      animateFlip();
    }

    syncUI();

    if (focusViewport) {
      viewport.focus({ preventScroll: true });
    }
  };

  const step = (direction) => goTo(current + direction);

  prevButton?.addEventListener("click", () => step(-1));
  nextButton?.addEventListener("click", () => step(1));

  openButton?.addEventListener("click", () => {
    goTo(1, { focusViewport: true });
  });

  dots.forEach((dot, index) => {
    dot.addEventListener("click", () => goTo(index));
  });

  // Navigation inside the dot group keeps the keyboard focus on the active dot.
  const dotGroup = stage.querySelector(".gallery-dots");
  dotGroup?.addEventListener("keydown", (event) => {
    let target = null;
    if (event.key === "ArrowLeft") target = current + (isRtl ? 1 : -1);
    else if (event.key === "ArrowRight") target = current + (isRtl ? -1 : 1);
    else if (event.key === "Home") target = 0;
    else if (event.key === "End") target = total - 1;
    if (target === null) return;

    event.preventDefault();
    target = clamp(target, 0, total - 1);
    goTo(target);
    dots[target]?.focus({ preventScroll: true });
  });

  viewport.addEventListener("keydown", (event) => {
    // The 3D host uses the arrow keys for rotating the model.
    if (event.target.closest?.(".render-host")) return;

    let target = null;
    if (event.key === "ArrowLeft") target = current + (isRtl ? 1 : -1);
    else if (event.key === "ArrowRight") target = current + (isRtl ? -1 : 1);
    else if (event.key === "Home") target = 0;
    else if (event.key === "End") target = total - 1;
    if (target === null) return;

    event.preventDefault();
    goTo(target);
  });

  viewport.addEventListener("dragstart", (event) => event.preventDefault());

  const beginPointer = (event) => {
    if (!event.isPrimary) return false;
    if (event.pointerType === "mouse" && event.button !== 0) return false;
    if (event.target.closest("button, a, input, select, textarea")) return false;

    pointer = {
      id: event.pointerId,
      startX: event.clientX,
      startY: event.clientY,
      startedAt: performance.now(),
      axis: null,
      offset: 0,
    };
    return true;
  };

  const resetPointer = () => {
    const captured = pointer;
    pointer = null;
    track.classList.remove("is-dragging");
    track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
    if (captured?.id !== undefined && viewport.hasPointerCapture?.(captured.id)) {
      viewport.releasePointerCapture(captured.id);
    }
  };

  viewport.addEventListener("pointerdown", (event) => {
    // Desktop: the 3D host owns horizontal drags (rotate the model).
    // Mobile: the host ignores pointers (CSS), so swipes reach the slider.
    if (isThreeD(current) && event.target.closest(".render-host")) return;
    beginPointer(event);
  });

  viewport.addEventListener("pointermove", (event) => {
    if (!pointer || event.pointerId !== pointer.id) return;

    const dx = event.clientX - pointer.startX;
    const dy = event.clientY - pointer.startY;

    if (!pointer.axis) {
      if (Math.abs(dx) < 7 && Math.abs(dy) < 7) return;
      if (Math.abs(dy) >= Math.abs(dx)) {
        // Let the page scroll vertically.
        pointer = null;
        return;
      }
      pointer.axis = "x";
      try {
        viewport.setPointerCapture(event.pointerId);
      } catch {
        /* pointer may already be gone */
      }
      track.classList.add("is-dragging");
    }

    event.preventDefault();

    let offset = dx;
    const pullingPastStart = isRtl ? offset < 0 : offset > 0;
    const pullingPastEnd = isRtl ? offset > 0 : offset < 0;
    if ((current === 0 && pullingPastStart) || (current === total - 1 && pullingPastEnd)) {
      offset *= 0.28;
    }

    pointer.offset = offset;
    pointer.rawOffset = dx;
    track.style.transform = `translate3d(calc(${
      dirSign * current * 100
    }% + ${offset}px), 0, 0)`;
  });

  const finishDrag = () => {
    if (!pointer) return;

    const { axis, rawOffset = 0, startedAt } = pointer;
    const elapsed = Math.max(1, performance.now() - startedAt);
    const velocity = rawOffset / elapsed;
    const threshold = Math.min(
      88,
      Math.max(42, viewport.clientWidth * 0.15)
    );

    track.classList.remove("is-dragging");

    if (axis !== "x") {
      resetPointer();
      return;
    }

    const wantsNext = isRtl
      ? rawOffset > threshold || (velocity > 0.5 && rawOffset > 18)
      : rawOffset < -threshold || (velocity < -0.5 && rawOffset < -18);
    const wantsPrevious = isRtl
      ? rawOffset < -threshold || (velocity < -0.5 && rawOffset < -18)
      : rawOffset > threshold || (velocity > 0.5 && rawOffset > 18);

    let target = current;
    if (wantsNext) target = Math.min(total - 1, current + 1);
    else if (wantsPrevious) target = Math.max(0, current - 1);

    // If the drag did not reach a new slide, the track animates back.
    const nextIndex = target;
    pointer = null;

    if (nextIndex !== current) {
      goTo(nextIndex);
    } else {
      track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
    }
  };

  viewport.addEventListener("pointerup", finishDrag);
  viewport.addEventListener("pointercancel", resetPointer);
  viewport.addEventListener("lostpointercapture", (event) => {
    // On touch the browser implicitly captures the pointer to the element under
    // the finger; moving capture to the viewport fires this event (it bubbles)
    // from that element. Only a release on the viewport itself ends the drag.
    if (event.target !== viewport) return;
    if (pointer && event.pointerId === pointer.id) {
      track.classList.remove("is-dragging");
      pointer = null;
      track.style.transform = `translate3d(${dirSign * current * 100}%, 0, 0)`;
    }
  });

  goTo(0, { instant: true });
}

export function initGalleries() {
  document.querySelectorAll("[data-gallery]").forEach(initGallery);
}