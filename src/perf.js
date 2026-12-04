const VALID_TIERS = ["high", "mid", "low", "ultra-low"];

const TIER_CONFIGS = {
  high: {
    tier: "high",
    enable3D: true,
    heroDprCap: 1.75,
    heroBlurTaps: 7,
    enableScrollBlur: true,
    scrollBlurMax: 12,
    fadeBlurMax: 14,
    enableReelBlur: true,
    enableHeroCssVars: true,
    enableBackdropBlur: true,
    modelDprCap: 1.75,
    modelAntialias: true,
    modelShadows: true,
    modelShadowSize: 1024,
    maxActiveModels: 7,
    splashStreamRows: 5,
    splashTraceStrokes: true,
  },
  mid: {
    tier: "mid",
    enable3D: true,
    heroDprCap: 1.35,
    heroBlurTaps: 5,
    enableScrollBlur: true,
    scrollBlurMax: 10,
    fadeBlurMax: 10,
    enableReelBlur: true,
    enableHeroCssVars: true,
    enableBackdropBlur: true,
    modelDprCap: 1.4,
    modelAntialias: true,
    modelShadows: true,
    modelShadowSize: 512,
    maxActiveModels: 4,
    splashStreamRows: 3,
    splashTraceStrokes: true,
  },
  low: {
    tier: "low",
    enable3D: true,
    heroDprCap: 1.1,
    heroBlurTaps: 3,
    enableScrollBlur: true,
    scrollBlurMax: 8,
    fadeBlurMax: 6,
    enableReelBlur: false,
    enableHeroCssVars: false,
    enableBackdropBlur: false,
    modelDprCap: 1.1,
    modelAntialias: false,
    modelShadows: false,
    modelShadowSize: 0,
    maxActiveModels: 3,
    splashStreamRows: 2,
    splashTraceStrokes: false,
  },
  "ultra-low": {
    tier: "ultra-low",
    enable3D: false,
    heroDprCap: 1.0,
    heroBlurTaps: 1,
    enableScrollBlur: true,
    scrollBlurMax: 6,
    fadeBlurMax: 0,
    enableReelBlur: false,
    enableHeroCssVars: false,
    enableBackdropBlur: false,
    modelDprCap: 1.0,
    modelAntialias: false,
    modelShadows: false,
    modelShadowSize: 0,
    maxActiveModels: 0,
    splashStreamRows: 0,
    splashTraceStrokes: false,
  },
};

let cachedGlInfo = null;
function probeWebGL() {
  if (cachedGlInfo) return cachedGlInfo;
  if (typeof document === "undefined") {
    cachedGlInfo = { supported: true, webgl2: true, software: false, renderer: "" };
    return cachedGlInfo;
  }

  const info = { supported: false, webgl2: false, software: false, renderer: "" };
  try {
    const canvas = document.createElement("canvas");
    canvas.width = 1;
    canvas.height = 1;
    let gl = canvas.getContext("webgl2", { failIfMajorPerformanceCaveat: true });
    if (gl) {
      info.supported = true;
      info.webgl2 = true;
    } else {
      gl = canvas.getContext("webgl2") || canvas.getContext("webgl", { failIfMajorPerformanceCaveat: true }) || canvas.getContext("webgl");
      if (gl) {
        info.supported = true;
        info.webgl2 = typeof WebGL2RenderingContext !== "undefined" && gl instanceof WebGL2RenderingContext;
      }
    }

    if (gl) {
      const dbg = gl.getExtension("WEBGL_debug_renderer_info");
      if (dbg) {
        const renderer = String(gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) || "");
        info.renderer = renderer;
        if (/swiftshader|llvmpipe|softpipe|software|mesa offscreen|microsoft basic render|subzero/i.test(renderer)) {
          info.software = true;
        }
      }
      const loseExt = gl.getExtension("WEBGL_lose_context");
      loseExt?.loseContext();
    }
  } catch {
    // Ignore probe errors
  }

  cachedGlInfo = info;
  return info;
}

function detectInitialTier() {
  if (typeof window === "undefined") return "mid";

  try {
    const param = new URLSearchParams(window.location.search).get("perf");
    if (param && VALID_TIERS.includes(param)) return param;
  } catch {
    // Ignore URL errors
  }

  const glInfo = probeWebGL();
  if (!glInfo.supported || glInfo.software) {
    return "ultra-low";
  }

  const nav = window.navigator || {};
  const conn = nav.connection || nav.mozConnection || nav.webkitConnection || null;
  const saveData = Boolean(conn?.saveData);
  const netType = String(conn?.effectiveType || "");
  const cores = Number(nav.hardwareConcurrency) || 4;
  const memKnown = typeof nav.deviceMemory === "number" && nav.deviceMemory > 0;
  const memory = memKnown ? nav.deviceMemory : 4;
  const isTouch = Boolean(window.matchMedia?.("(pointer: coarse)")?.matches);

  if ((cores <= 2 && memKnown && memory <= 2) || (memKnown && memory <= 1) || (saveData && /2g/i.test(netType))) {
    return "ultra-low";
  }

  if ((cores <= 4 && memKnown && memory <= 3) || saveData || (isTouch && cores <= 4)) {
    return "low";
  }

  if (cores < 10 || (memKnown && memory < 8) || isTouch) {
    return "mid";
  }

  return "high";
}

let activeTier = detectInitialTier();

function applyTierAttribute(tier) {
  if (typeof document === "undefined") return;
  document.documentElement.setAttribute("data-perf-tier", tier);
  document.documentElement.dataset.enable3d = TIER_CONFIGS[tier].enable3D ? "on" : "off";
}

applyTierAttribute(activeTier);

export function getPerfTier() {
  return activeTier;
}

export function getPerfConfig() {
  return TIER_CONFIGS[activeTier] || TIER_CONFIGS.mid;
}

export function getWebGLInfo() {
  return probeWebGL();
}

export function setPerfTier(nextTier) {
  if (!VALID_TIERS.includes(nextTier) || nextTier === activeTier) return activeTier;
  activeTier = nextTier;
  applyTierAttribute(activeTier);
  if (typeof window !== "undefined") {
    window.dispatchEvent(new CustomEvent("ndt:perftierchange", { detail: getPerfConfig() }));
  }
  return activeTier;
}

export function downgradePerfTier({ allowUltraLow = false } = {}) {
  const order = allowUltraLow ? ["high", "mid", "low", "ultra-low"] : ["high", "mid", "low"];
  const idx = order.indexOf(activeTier);
  if (idx >= 0 && idx < order.length - 1) {
    return setPerfTier(order[idx + 1]);
  }
  return activeTier;
}

let monitorStarted = false;
export function startFrameBudgetMonitor() {
  if (monitorStarted || typeof window === "undefined") return;
  monitorStarted = true;

  // Respect explicit ?perf= query overrides during testing/debugging
  try {
    const param = new URLSearchParams(window.location.search).get("perf");
    if (param && VALID_TIERS.includes(param)) return;
  } catch {
    // Ignore
  }

  let monitoring = false;
  let idleTimer = 0;
  let lastTs = 0;
  let slowFrames = 0;
  let totalFrames = 0;
  let rafId = 0;

  const stopSample = () => {
    monitoring = false;
    if (rafId) {
      cancelAnimationFrame(rafId);
      rafId = 0;
    }
    slowFrames = 0;
    totalFrames = 0;
    lastTs = 0;
  };

  const sample = (now) => {
    if (!monitoring) return;
    if (document.hidden || document.documentElement.classList.contains("is-loading")) {
      lastTs = now;
      rafId = requestAnimationFrame(sample);
      return;
    }

    if (lastTs > 0) {
      const dt = now - lastTs;
      // Ignore tab switches / huge debugger pauses (> 450ms)
      if (dt < 450) {
        totalFrames++;
        if (dt > 44) {
          slowFrames++;
        }
        if (totalFrames >= 36) {
          if (slowFrames >= 14) {
            downgradePerfTier({ allowUltraLow: slowFrames >= 26 && activeTier === "low" });
          }
          totalFrames = 0;
          slowFrames = 0;
        }
      }
    }
    lastTs = now;
    rafId = requestAnimationFrame(sample);
  };

  const bumpActivity = () => {
    if (document.documentElement.classList.contains("is-loading")) return;
    clearTimeout(idleTimer);
    if (!monitoring) {
      monitoring = true;
      lastTs = 0;
      rafId = requestAnimationFrame(sample);
    }
    idleTimer = window.setTimeout(stopSample, 1800);
  };

  window.addEventListener("scroll", bumpActivity, { passive: true });
  window.addEventListener("wheel", bumpActivity, { passive: true });
  window.addEventListener("touchmove", bumpActivity, { passive: true });
}

// =========================================================================
// Shared App Readiness Bus (synchronizes splash screen with Chrome / Hero / 3D)
// =========================================================================
const DEFAULT_MILESTONES = {
  chrome: false,
  heroArc: false,
  firstStage: false,
};

const readyState = (() => {
  if (typeof window === "undefined") {
    return {
      milestones: { ...DEFAULT_MILESTONES },
      listeners: new Set(),
    };
  }
  if (!window.__ndtReadyState) {
    window.__ndtReadyState = {
      milestones: { ...DEFAULT_MILESTONES },
      listeners: new Set(),
    };
  }
  return window.__ndtReadyState;
})();

export function markReadyMilestone(name) {
  if (!name || readyState.milestones[name]) return;
  readyState.milestones[name] = true;
  const snapshot = { ...readyState.milestones };
  readyState.listeners.forEach((cb) => {
    try {
      cb(snapshot);
    } catch {
      // Ignore subscriber errors
    }
  });
}

export function getReadyMilestones() {
  return { ...readyState.milestones };
}

export function areCoreMilestonesReady() {
  const m = readyState.milestones;
  return Boolean(m.chrome && m.heroArc && m.firstStage);
}

export function onReadyChange(callback) {
  if (typeof callback !== "function") return () => {};
  readyState.listeners.add(callback);
  return () => readyState.listeners.delete(callback);
}
