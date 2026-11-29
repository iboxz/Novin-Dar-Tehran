import {
  applyContactLinks,
  cleanPhone,
  isValidIranPhone,
  parseHttpsUrl,
} from "./chrome.js";

const SITE_CONFIG = {
  servicePages: {},
};

const IS_EN =
  typeof document !== "undefined" &&
  document.documentElement.lang?.toLowerCase().startsWith("en");

const isValidPhoneInput = (value) =>
  IS_EN
    ? isValidIranPhone(value) ||
      /^(?:\+|00)?[1-9]\d{6,14}$/.test(value) ||
      /^0\d{8,14}$/.test(value)
    : isValidIranPhone(value);

const MSG = IS_EN
  ? {
      /* NDT:region:ui_msg_en:start */
      nameRequired: "Please enter your name.",
      phoneInvalid: "Please enter a valid phone number (e.g., +98 912 345 6789).",
      requestTitle: "Consultation & Quote Request — NDT - Novin Darb Tehran",
      nameLabel: "Name",
      phoneLabel: "Phone",
      serviceLabel: "System",
      noteLabel: "Notes",
      readyStatus: "Your request summary is ready below. Copy and send it to our team.",
      copiedStatus: "Request summary copied. Paste and send it via your preferred channel.",
      copyFallbackStatus: "Automatic copy unavailable. Select the text above and copy it manually.",
      /* NDT:region:ui_msg_en:end */
    }
  : {
      /* NDT:region:ui_msg_fa:start */
      nameRequired: "لطفاً نام خود را وارد کنید.",
      phoneInvalid: "شمارهٔ ایران را کامل، با ۰ یا ۹۸+ وارد کنید.",
      requestTitle: "درخواست مشاوره و قیمت — نوین درب تهران",
      nameLabel: "نام",
      phoneLabel: "شمارهٔ تماس",
      serviceLabel: "نوع خدمت",
      noteLabel: "توضیح",
      readyStatus: "متن درخواست آماده شد، اما ارسال نشده است. می‌توانید آن را کپی کنید.",
      copiedStatus: "متن درخواست کپی شد. ارسال آن باید توسط شما انجام شود.",
      copyFallbackStatus:
        "کپی خودکار در دسترس نیست؛ متن انتخاب شده را با گزینهٔ کپی دستگاه خود کپی کنید.",
      /* NDT:region:ui_msg_fa:end */
    };

const qs = (selector, root = document) => root.querySelector(selector);
const qsa = (selector, root = document) => [...root.querySelectorAll(selector)];

const PRODUCT_DETAILS_EN = {
  /* NDT:region:ui_product_details_en:start */
  jack: {
    overview:
      "Electromechanical, hydraulic, and rail-drive swing and sliding gate operators engineered for residential garages, villas, and multi-unit parking complexes. Sized to gate leaf width, weight, and daily traffic cycle with retrofit compatibility on existing steel gates.",
    specs: [
      ["Actuator Types", "Electromechanical arm, hydraulic arm & gear-rack sliding"],
      ["Duty & Power", "230V AC or 24V DC high-frequency models with soft start/stop"],
      ["Safety & Backup", "Safety photocell pair, obstacle reverse & keyed manual release"],
      ["Access Options", "Encrypted rolling remotes, UPS battery backup & electric lock"],
    ],
    applications: [
      "Single-leaf and double-leaf residential parking swing gates",
      "Heavy wrought-iron or sliding perimeter gates with high cycle counts",
      "Retrofitting existing manual gates without structural gate replacement",
    ],
    scope: [
      "On-site hinge plumb check, leaf measurement & torque sizing",
      "Weld/bolt bracket mounting, underground cabling & limit calibration",
      "Board repair, travel-limit tuning & periodic hinge/gear service",
    ],
  },
  glass: {
    overview:
      "Smooth, silent automatic sliding, telescopic, and hermetic glass entrances built with extruded aluminum headers, Brushless DC drives, and tempered laminated safety glass for commercial, medical, and office buildings.",
    specs: [
      ["Drive Configurations", "Single-slide, biparting, telescopic & frame-integrated glass"],
      ["Control & Sensors", "Microwave motion radar + dual infrared safety presence beams"],
      ["Operating Modes", "Multi-mode selector (Auto, Exit-Only, Open, Lock, Winter-Half)"],
      ["Backup Power", "Built-in DC battery pack for fail-safe power outage operation"],
    ],
    applications: [
      "High-footfall retail storefronts, showrooms, and commercial lobbies",
      "Narrow corridors requiring multi-leaf telescopic clear opening width",
      "Clinics, laboratories, and temperature-controlled clean interiors",
    ],
    scope: [
      "Header structural anchoring, belt tensioning & radar zone mapping",
      "Safety photocell alignment and opening/closing speed profiling",
      "Motor, carriage wheel, controller repair & scheduled PM visits",
    ],
  },
  shutter: {
    overview:
      "Security and thermal rolling shutters fabricated from extruded double-wall aluminum, galvanized steel, or impact-resistant transparent polycarbonate slats—paired with tubular or side chain motors sized to curtain area.",
    specs: [
      ["Slat Profiles", "Double-wall foam-filled aluminum, heavy steel & UV polycarbonate"],
      ["Motor Architecture", "Tubular shaft motors & high-duty side-mounted chain operators"],
      ["Safety Hardware", "Safety brake / anti-drop arrestor, bottom edge sensor & UPS"],
      ["Operation", "Handheld remote, key switch, wall console & manual hand crank"],
    ],
    applications: [
      "Street-level retail storefronts (solid security or clear display visibility)",
      "Residential and commercial basement garage entries",
      "Industrial warehouses and loading docks requiring high wind resistance",
    ],
    scope: [
      "Guide rail anchoring, shaft leveling, and motor torque matching",
      "End-lock & limit-switch calibration for quiet, bind-free coiling",
      "Damaged slat replacement, motor rewinding & UPS battery service",
    ],
  },
  barrier: {
    overview:
      "Fast-acting electromechanical road and parking boom barriers engineered for continuous-duty vehicle access control across residential complexes, office towers, hospitals, and public toll or parking lanes.",
    specs: [
      ["Boom Reach", "3 m to 6 m straight, folding/articulated, or LED-lit aluminum arms"],
      ["Cycle Speed", "1.5 s to 6 s opening/closing matched to boom span & lane speed"],
      ["Access Integration", "UHF RFID tags, LPR ANPR cameras, inductive loop & ticket systems"],
      ["Safety & Manual", "Auto-reverse on impact, loop vehicle presence & internal crank release"],
    ],
    applications: [
      "Gated residential developments and apartment parking entrances",
      "Commercial business parks, hotels, and hospital traffic lanes",
      "Low-ceiling underground parking lanes using articulated folding booms",
    ],
    scope: [
      "Reinforced concrete base & inductive loop trenching and termination",
      "Counterbalance spring tensioning and boom rebound sensitivity calibration",
      "Gearbox/board troubleshooting and emergency arm replacement",
    ],
  },
  balcony: {
    overview:
      "Frameless folding, sliding, and parapet-mounted balcony glass enclosures using 8–10 mm tempered safety glass on corrosion-resistant aluminum tracks—blocking wind, rain, traffic noise, and dust while opening completely.",
    specs: [
      ["Glazing Spec", "8–10 mm Securit tempered glass (clear, smoked, bronze, or frosted)"],
      ["System Layouts", "Frameless pivot-fold, multi-track parallel sliding & wind-break"],
      ["Weather Sealing", "Clear UV-stabilized inter-panel seals & drainage weep tracks"],
      ["Hardware Finish", "Anodized or powder-coated aluminum profiles with child-safety locks"],
    ],
    applications: [
      "Apartment terraces, balconies, and winter-garden living extensions",
      "Rooftops, cafés, and restaurant outdoor seating exposed to dust or wind",
      "Interior office acoustic partitions preserving natural daylight",
    ],
    scope: [
      "Laser plumb & slab level verification before tempered glass fabrication",
      "Load-bearing carriage bearing installation and perimeter silicone sealing",
      "Roller replacement, hinge adjustment, and weatherstrip renewal",
    ],
  },
  folding: {
    overview:
      "Bi-fold multi-leaf steel, aluminum, and glazed garage doors engineered to fold tightly alongside the jambs, preserving full overhead ceiling height and zero ramp swing radius for tight driveways.",
    specs: [
      ["Leaf Kinematics", "2+2 or 1+3 bi-fold hinge geometry stacking flat to side walls"],
      ["Drive Mechanism", "Overhead rail or twin electromechanical arm operators (high duty)"],
      ["Safety & Seals", "Finger-pinch-safe gaskets, photocell beams & rapid manual release"],
      ["Panel Options", "Powder-coated steel, wood-grain finish, or acoustic glazed inserts"],
    ],
    applications: [
      "Underground parking ramps with zero inward or outward swing clearance",
      "Garages with low headroom beams, ducts, or fire sprinklers overhead",
      "Industrial workshops and commercial vehicle bays requiring rapid access",
    ],
    scope: [
      "Precision track alignment and heavy-duty bearing pivot installation",
      "Simultaneous leaf travel synchronization and obstacle reverse tuning",
      "Hinge lubrication, cable/arm balancing & control board repair",
    ],
  },
  sectional: {
    overview:
      "Insulated polyurethane-core steel and full-vision glazed overhead sectional garage doors that glide vertically along ceiling tracks with torsion-spring counterbalance—delivering quiet, draft-tight architectural performance.",
    specs: [
      ["Panel Construction", "40 mm double-skin galvanized steel with high-density PU foam"],
      ["Track Geometry", "Standard, low-headroom, high-lift & vertical roof-following tracks"],
      ["Counterbalance", "Calibrated torsion spring assembly with anti-breakage safety lock"],
      ["Drive & Safety", "Belt/chain ceiling operator, perimeter EPDM seal & pinch protection"],
    ],
    applications: [
      "Private villas and luxury residential underground parking entries",
      "Heated/cooled warehouses, clean garages, and fire/service bays",
      "Properties adjacent to bedrooms demanding whisper-quiet operation",
    ],
    scope: [
      "Headroom, side-room & backroom survey for exact track hardware",
      "Spring torque tensioning, panel sealing & operator force calibration",
      "Broken torsion spring replacement, cable re-spooling & panel swaps",
    ],
  },
  /* NDT:region:ui_product_details_en:end */
};

function renderDialogDetails(serviceKey) {
  const container = qs("#dialog-details");
  if (!container) return;
  const info = IS_EN ? PRODUCT_DETAILS_EN[serviceKey] : null;
  if (!info) {
    container.hidden = true;
    container.replaceChildren();
    return;
  }

  const fragment = document.createDocumentFragment();

  const specBlock = document.createElement("section");
  specBlock.className = "dialog-dossier-block";
  const specTitle = document.createElement("h3");
  specTitle.className = "dialog-dossier-title";
  specTitle.textContent = "Technical Specifications";
  const dl = document.createElement("dl");
  dl.className = "dialog-specs";
  info.specs.forEach(([label, value]) => {
    const item = document.createElement("div");
    item.className = "dialog-spec";
    const dt = document.createElement("dt");
    dt.textContent = label;
    const dd = document.createElement("dd");
    dd.textContent = value;
    item.append(dt, dd);
    dl.append(item);
  });
  specBlock.append(specTitle, dl);
  fragment.append(specBlock);

  const appBlock = document.createElement("section");
  appBlock.className = "dialog-dossier-block";
  const appTitle = document.createElement("h3");
  appTitle.className = "dialog-dossier-title";
  appTitle.textContent = "Ideal Applications";
  const appList = document.createElement("ul");
  appList.className = "dialog-dossier-list";
  info.applications.forEach((text) => {
    const li = document.createElement("li");
    li.textContent = text;
    appList.append(li);
  });
  appBlock.append(appTitle, appList);
  fragment.append(appBlock);

  const scopeBlock = document.createElement("section");
  scopeBlock.className = "dialog-dossier-block";
  const scopeTitle = document.createElement("h3");
  scopeTitle.className = "dialog-dossier-title";
  scopeTitle.textContent = "NDT Engineering & Service Scope";
  const scopeList = document.createElement("ul");
  scopeList.className = "dialog-dossier-list";
  info.scope.forEach((text) => {
    const li = document.createElement("li");
    li.textContent = text;
    scopeList.append(li);
  });
  scopeBlock.append(scopeTitle, scopeList);
  fragment.append(scopeBlock);

  container.replaceChildren(fragment);
  container.hidden = false;
}

function initServiceDialog() {
  const dialog = qs("#service-dialog");
  const serviceSelect = qs("#service-type");
  if (!dialog || !serviceSelect) return;

  let activeService = "";

  qsa("[data-details]").forEach((trigger) => {
    const pageUrl = parseHttpsUrl(SITE_CONFIG.servicePages[trigger.dataset.details]);
    if (pageUrl) {
      trigger.href = pageUrl;
      return;
    }
    trigger.addEventListener("click", (event) => {
      if (
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey ||
        event.altKey ||
        typeof dialog.showModal !== "function"
      ) {
        return;
      }
      event.preventDefault();
      const card = trigger.closest(".svc-item");
      activeService = card?.dataset.service || trigger.dataset.details || "";
      const detail = IS_EN ? PRODUCT_DETAILS_EN[activeService] : null;
      qs("#dialog-title").textContent = card ? qs(".service-select", card).textContent : "";
      qs("#dialog-description").textContent =
        detail?.overview || (card ? qs(".svc-body p", card).textContent : "");
      renderDialogDetails(activeService);
      dialog.showModal();
    });
  });

  dialog.addEventListener("click", (event) => {
    if (event.target !== dialog) return;
    const rect = dialog.getBoundingClientRect();
    if (
      event.clientX < rect.x ||
      event.clientX > rect.x + rect.width ||
      event.clientY < rect.y ||
      event.clientY > rect.y + rect.height
    ) {
      dialog.close();
    }
  });

  qs("#dialog-contact")?.addEventListener("click", () => {
    if (activeService) {
      serviceSelect.value = activeService;
      serviceSelect.dispatchEvent(new Event("input", { bubbles: true }));
    }
    dialog.close();
    const contactSec = qs("#contact");
    if (contactSec?.classList.contains("is-collapsed")) {
      qs(".contact-toggle-btn", contactSec)?.click();
    }
    contactSec?.scrollIntoView({ behavior: "smooth", block: "start" });
    window.setTimeout(() => {
      qs("#full-name")?.focus({ preventScroll: true });
    }, 320);
  });
}

function initQuoteForm() {
  const form = qs("#quote-form");
  const fullNameInput = qs("#full-name");
  const phoneInput = qs("#phone");
  const serviceSelect = qs("#service-type");
  const requestResult = qs("#request-result");
  const formStatus = qs("#form-status");
  if (!form || !fullNameInput || !phoneInput || !serviceSelect) return;

  fullNameInput.addEventListener("input", () => {
    fullNameInput.setCustomValidity(
      fullNameInput.value && !fullNameInput.value.trim() ? MSG.nameRequired : ""
    );
  });

  phoneInput.addEventListener("input", () => {
    phoneInput.setCustomValidity(
      phoneInput.value && !isValidPhoneInput(cleanPhone(phoneInput.value))
        ? MSG.phoneInvalid
        : ""
    );
  });

  form.addEventListener("input", () => {
    requestResult.hidden = true;
    formStatus.textContent = "";
  });

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    fullNameInput.setCustomValidity(
      fullNameInput.value.trim() ? "" : MSG.nameRequired
    );
    phoneInput.setCustomValidity(
      isValidPhoneInput(cleanPhone(phoneInput.value)) ? "" : MSG.phoneInvalid
    );

    if (!form.reportValidity()) return;

    const selectedServiceLabel = serviceSelect.selectedOptions[0].textContent;
    const description = qs("#description").value.trim();

    qs("#request-text").value = [
      MSG.requestTitle,
      `${MSG.nameLabel}: ${fullNameInput.value.trim()}`,
      `${MSG.phoneLabel}: ${cleanPhone(phoneInput.value)}`,
      `${MSG.serviceLabel}: ${selectedServiceLabel}`,
      description ? `${MSG.noteLabel}: ${description}` : "",
    ]
      .filter(Boolean)
      .join("\n");

    requestResult.hidden = false;
    formStatus.textContent = MSG.readyStatus;
    qs("#request-text").focus();
  });

  qs("#copy-request")?.addEventListener("click", async () => {
    const requestText = qs("#request-text");
    try {
      if (!navigator.clipboard) throw new Error("Clipboard unavailable");
      await navigator.clipboard.writeText(requestText.value);
      formStatus.textContent = MSG.copiedStatus;
    } catch {
      requestText.focus();
      requestText.select();
      formStatus.textContent = MSG.copyFallbackStatus;
    }
  });
}

export function initUI() {
  applyContactLinks(document);
  initServiceDialog();
  initQuoteForm();
}
