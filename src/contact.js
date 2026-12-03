import {
  CHROME_CONFIG,
  cleanPhone,
  isValidIranPhone,
  parseHttpsUrl,
} from "./chrome.js";

const qs = (selector, root = document) => root.querySelector(selector);
const INQUIRY_ENDPOINT = new URL("../inquiry.php", import.meta.url).href;

const PHONE_LABELS = [
  "دفتر مرکزی",
  "مشاوره و بازدید فنی",
  "پشتیبانی و تعمیرات",
];

async function copyTextWithFeedback(text, button, defaultLabel) {
  if (!text) return false;
  let copied = false;
  try {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(text);
      copied = true;
    }
  } catch {
    copied = false;
  }

  if (!copied) {
    try {
      const area = document.createElement("textarea");
      area.value = text;
      area.setAttribute("readonly", "");
      area.style.position = "fixed";
      area.style.insetInlineStart = "-9999px";
      document.body.append(area);
      area.select();
      copied = document.execCommand("copy");
      area.remove();
    } catch {
      copied = false;
    }
  }

  if (copied && button) {
    button.classList.add("is-copied");
    button.textContent = "کپی شد ✓";
    window.setTimeout(() => {
      button.classList.remove("is-copied");
      button.textContent = defaultLabel;
    }, 1800);
  }
  return copied;
}

function getWhatsAppBasePhone() {
  const phones =
    Array.isArray(CHROME_CONFIG.contact.phones) && CHROME_CONFIG.contact.phones.length
      ? CHROME_CONFIG.contact.phones
      : [CHROME_CONFIG.contact.phone];
  for (const raw of phones) {
    const clean = cleanPhone(raw);
    if (/^09\d{9}$/.test(clean)) {
      return `98${clean.slice(1)}`;
    }
  }
  return "989127758006";
}

function buildWhatsAppUrl(summaryText) {
  const messenger = parseHttpsUrl(CHROME_CONFIG.contact.messenger);
  if (messenger && messenger.includes("wa.me")) {
    const sep = messenger.includes("?") ? "&" : "?";
    return `${messenger}${sep}text=${encodeURIComponent(summaryText)}`;
  }
  return `https://wa.me/${getWhatsAppBasePhone()}?text=${encodeURIComponent(summaryText)}`;
}

function initVerifiedChannels() {
  const container = qs("[data-verified-channels]");
  const addressEl = qs("[data-contact-address]");
  const copyAddressBtn = qs("[data-copy-address]");

  const rawPhones =
    Array.isArray(CHROME_CONFIG.contact.phones) && CHROME_CONFIG.contact.phones.length
      ? CHROME_CONFIG.contact.phones
      : [CHROME_CONFIG.contact.phone];

  const channels = [];

  /* NDT:region:contact_channels:start */
  rawPhones.forEach((rawPhone, index) => {
    const normalizedPhone = cleanPhone(rawPhone);
    if (!isValidIranPhone(normalizedPhone)) return;
    channels.push({
      label: PHONE_LABELS[index] || "تماس مستقیم",
      text: rawPhone,
      copyValue: normalizedPhone,
      href: `tel:${normalizedPhone}`,
    });
  });

  const officeAddress = CHROME_CONFIG.contact.address || "";
  /* NDT:region:contact_channels:end */

  if (container) {
    if (!channels.length) {
      container.hidden = true;
    } else {
      const fragment = document.createDocumentFragment();
      channels.forEach((channel) => {
        const row = document.createElement("div");
        row.className = "contact-line";

        const label = document.createElement("span");
        label.className = "contact-line-label";
        label.textContent = channel.label;

        const end = document.createElement("div");
        end.className = "contact-line-end";

        const link = document.createElement("a");
        link.className = "contact-line-num";
        link.href = channel.href;
        link.dir = "ltr";
        link.textContent = channel.text;

        const copyBtn = document.createElement("button");
        copyBtn.type = "button";
        copyBtn.className = "contact-copy-btn";
        copyBtn.textContent = "کپی";
        copyBtn.setAttribute("aria-label", `کپی شماره ${channel.label}`);
        copyBtn.addEventListener("click", () => {
          copyTextWithFeedback(channel.copyValue, copyBtn, "کپی");
        });

        end.append(link, copyBtn);
        row.append(label, end);
        fragment.append(row);
      });
      container.replaceChildren(fragment);
      container.hidden = false;
    }
  }

  if (addressEl && officeAddress) {
    addressEl.textContent = officeAddress;
  }

  if (copyAddressBtn) {
    copyAddressBtn.addEventListener("click", () => {
      const value = officeAddress || addressEl?.textContent?.trim() || "";
      copyTextWithFeedback(value, copyAddressBtn, "کپی نشانی");
    });
  }
}

function setFieldError(input, errorEl, message) {
  if (!input || !errorEl) return;
  if (message) {
    input.setAttribute("aria-invalid", "true");
    errorEl.textContent = message;
    errorEl.hidden = false;
  } else {
    input.removeAttribute("aria-invalid");
    errorEl.textContent = "";
    errorEl.hidden = true;
  }
}

function initContactForm() {
  const form = qs("#quote-form");
  const fullNameInput = qs("#full-name");
  const phoneInput = qs("#phone");
  const serviceSelect = qs("#service-type");
  const requestKindSelect = qs("#request-kind");
  const districtInput = qs("#district");
  const preferredTimeSelect = qs("#preferred-time");
  const dimensionsInput = qs("#dimensions");
  const descriptionInput = qs("#description");
  const honeypotInput = qs('input[name="website"]', form);
  const submitBtn = qs("#submit-request");

  const nameError = qs("#name-error");
  const phoneError = qs("#phone-error");
  const serviceError = qs("#service-error");

  const requestResult = qs("#request-result");
  const requestRefBanner = qs("#request-ref-banner");
  const requestRefEl = qs("#request-ref");
  const copyRefBtn = qs("#copy-ref");
  const requestText = qs("#request-text");
  const whatsappBtn = qs("#whatsapp-request");
  const formStatus = qs("#form-status");
  const copyBtn = qs("#copy-request");
  const resetBtn = qs("#reset-request");

  if (!form || !fullNameInput || !phoneInput || !serviceSelect) return;

  let startedAt = Date.now();
  let isSubmitting = false;

  const params = new URLSearchParams(window.location.search);
  const preselectedService = params.get("service");
  if (
    preselectedService &&
    [...serviceSelect.options].some((opt) => opt.value === preselectedService)
  ) {
    serviceSelect.value = preselectedService;
  }

  /* NDT:region:contact_validation:start */
  const validateName = () => {
    const ok = fullNameInput.value.trim().length >= 2;
    setFieldError(
      fullNameInput,
      nameError,
      ok ? "" : "لطفاً نام خود را وارد کنید."
    );
    return ok;
  };

  const validatePhone = () => {
    const raw = phoneInput.value.trim();
    if (!raw) {
      setFieldError(phoneInput, phoneError, "شمارهٔ تماس را وارد کنید.");
      return false;
    }
    const ok = isValidIranPhone(cleanPhone(raw));
    setFieldError(
      phoneInput,
      phoneError,
      ok ? "" : "شمارهٔ معتبر ایران را وارد کنید (مثلاً 09123456789)."
    );
    return ok;
  };

  const validateService = () => {
    const ok = Boolean(serviceSelect.value);
    setFieldError(
      serviceSelect,
      serviceError,
      ok ? "" : "سیستم مورد نظر را انتخاب کنید."
    );
    return ok;
  };
  /* NDT:region:contact_validation:end */

  const setStatus = (message, isError = false) => {
    if (!formStatus) return;
    formStatus.textContent = message;
    formStatus.classList.toggle("is-error", isError);
    formStatus.hidden = !message;
  };

  fullNameInput.addEventListener("blur", () => {
    if (fullNameInput.value || fullNameInput.getAttribute("aria-invalid") === "true") {
      validateName();
    }
  });
  fullNameInput.addEventListener("input", () => {
    if (fullNameInput.getAttribute("aria-invalid") === "true") validateName();
  });

  phoneInput.addEventListener("blur", () => {
    if (phoneInput.value || phoneInput.getAttribute("aria-invalid") === "true") {
      validatePhone();
    }
  });
  phoneInput.addEventListener("input", () => {
    if (phoneInput.getAttribute("aria-invalid") === "true") validatePhone();
  });

  serviceSelect.addEventListener("change", () => {
    if (serviceSelect.getAttribute("aria-invalid") === "true") validateService();
  });

  form.addEventListener("input", () => {
    if (requestResult) requestResult.hidden = true;
    if (requestRefBanner) requestRefBanner.hidden = true;
    setStatus("");
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (isSubmitting) return;

    const checks = [
      { input: fullNameInput, valid: validateName() },
      { input: phoneInput, valid: validatePhone() },
      { input: serviceSelect, valid: validateService() },
    ];

    const firstInvalid = checks.find((item) => !item.valid);
    if (firstInvalid) {
      setStatus("لطفاً موارد مشخص‌شده در فرم را بررسی و تکمیل کنید.", true);
      firstInvalid.input.focus();
      return;
    }

    const selectedServiceLabel =
      serviceSelect.selectedOptions[0]?.textContent || "";
    const selectedKindLabel =
      requestKindSelect?.value && requestKindSelect.selectedOptions[0]
        ? requestKindSelect.selectedOptions[0].textContent
        : "";
    const preferredTimeLabel =
      preferredTimeSelect?.value && preferredTimeSelect.selectedOptions[0]
        ? preferredTimeSelect.selectedOptions[0].textContent
        : "";
    const district = districtInput?.value.trim() || "";
    const dimensions = dimensionsInput?.value.trim() || "";
    const description = descriptionInput?.value.trim() || "";
    const normalizedPhone = cleanPhone(phoneInput.value);

    const payload = {
      lang: "fa",
      source_page: "contact",
      started_at: startedAt,
      website: honeypotInput?.value || "",
      name: fullNameInput.value.trim(),
      phone: normalizedPhone,
      service: serviceSelect.value,
      service_label: selectedServiceLabel,
      kind: requestKindSelect?.value || "",
      preferred_time: preferredTimeSelect?.value || "",
      district,
      dimensions,
      description,
    };

    const rawAction = form.getAttribute("action");
    let submitUrl = INQUIRY_ENDPOINT;
    if (rawAction) {
      try {
        submitUrl = new URL(rawAction, window.location.href).href;
      } catch {
        submitUrl = INQUIRY_ENDPOINT;
      }
    }

    isSubmitting = true;
    if (submitBtn) submitBtn.disabled = true;
    setStatus("در حال ثبت درخواست...");

    let savedRefCode = "";
    let backendHandled = false;
    let serverError = "";

    try {
      const response = await fetch(submitUrl, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify(payload),
      });

      const contentType = response.headers.get("content-type") || "";
      if (contentType.includes("application/json")) {
        const data = await response.json();
        backendHandled = true;
        if (response.ok && data?.ok && data?.ref_code) {
          savedRefCode = String(data.ref_code);
        } else {
          serverError = String(
            data?.error || "امکان ثبت درخواست وجود نداشت؛ لطفاً ورودی‌ها را بررسی کنید."
          );
        }
      }
    } catch {
      backendHandled = false;
    } finally {
      isSubmitting = false;
      if (submitBtn) submitBtn.disabled = false;
    }

    if (backendHandled && serverError) {
      setStatus(serverError, true);
      return;
    }

    /* NDT:region:contact_status:start */
    const summaryText = [
      savedRefCode
        ? `درخواست مشاوره — نوین درب تهران (${savedRefCode})`
        : "درخواست مشاوره — نوین درب تهران",
      `نام: ${fullNameInput.value.trim()}`,
      `شمارهٔ تماس: ${normalizedPhone}`,
      `سیستم: ${selectedServiceLabel}`,
      selectedKindLabel ? `نوع درخواست: ${selectedKindLabel}` : "",
      district ? `محدوده: ${district}` : "",
      preferredTimeLabel ? `زمان تماس: ${preferredTimeLabel}` : "",
      dimensions ? `ابعاد: ${dimensions}` : "",
      description ? `توضیح: ${description}` : "",
    ]
      .filter(Boolean)
      .join("\n");

    if (requestText) {
      requestText.value = summaryText;
    }

    if (whatsappBtn) {
      whatsappBtn.href = buildWhatsAppUrl(summaryText);
    }

    if (requestRefBanner && requestRefEl) {
      if (savedRefCode) {
        requestRefEl.textContent = savedRefCode;
        requestRefBanner.hidden = false;
      } else {
        requestRefEl.textContent = "";
        requestRefBanner.hidden = true;
      }
    }

    if (requestResult) requestResult.hidden = false;

    if (savedRefCode) {
      setStatus(
        `درخواست شما با کد پیگیری ${savedRefCode} ثبت شد.`
      );
    } else {
      setStatus(
        "متن درخواست آماده شد؛ می‌توانید کپی کنید یا در واتساپ بفرستید."
      );
    }

    requestResult?.scrollIntoView({ behavior: "smooth", block: "nearest" });
  });

  copyRefBtn?.addEventListener("click", () => {
    if (!requestRefEl?.textContent) return;
    copyTextWithFeedback(requestRefEl.textContent, copyRefBtn, "کپی کد");
  });

  copyBtn?.addEventListener("click", async () => {
    if (!requestText) return;
    const copied = await copyTextWithFeedback(
      requestText.value,
      copyBtn,
      "کپی متن"
    );
    if (copied) {
      setStatus("متن کپی شد.");
    } else {
      requestText.focus();
      requestText.select();
      setStatus("متن انتخاب شد؛ با گزینهٔ کپی دستگاه خود آن را کپی کنید.");
    }
    /* NDT:region:contact_status:end */
  });

  resetBtn?.addEventListener("click", () => {
    form.reset();
    startedAt = Date.now();
    setFieldError(fullNameInput, nameError, "");
    setFieldError(phoneInput, phoneError, "");
    setFieldError(serviceSelect, serviceError, "");
    if (requestResult) requestResult.hidden = true;
    if (requestRefBanner) requestRefBanner.hidden = true;
    setStatus("");
    fullNameInput.focus();
  });
}

initVerifiedChannels();
initContactForm();
