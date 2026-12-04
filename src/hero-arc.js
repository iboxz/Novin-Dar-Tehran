import { getPerfConfig, getWebGLInfo, markReadyMilestone } from "./perf.js";

// ▼ مسیر تصاویر خودتان را اینجا بنویسید (هر تعداد که خواستید)
const RAW_IMAGES = [
  /* NDT:region:hero_arc_images:start */
  "assets/projects-images/jack-1.webp",
  "assets/projects-images/glass-1.webp",
  "assets/projects-images/shutter-1.webp",
  "assets/projects-images/barrier-1.webp",
  "assets/projects-images/balcony-1.webp",
  "assets/projects-images/folding-1.webp",
  "assets/projects-images/sectional-1.webp",
  "assets/projects-images/jack-2.webp",
  "assets/projects-images/glass-2.webp",
  "assets/projects-images/shutter-2.webp",
  "assets/projects-images/barrier-2.webp",
  "assets/projects-images/balcony-2.webp",
  "assets/projects-images/sectional-2.webp",
  "assets/projects-images/jack-3.webp",
  "assets/projects-images/glass-3.webp",
  "assets/projects-images/shutter-3.webp",
  "assets/projects-images/barrier-3.webp",
  "assets/projects-images/balcony-3.webp",
  "assets/projects-images/sectional-3.webp",
  "assets/projects-images/jack-4.webp",
  "assets/projects-images/shutter-4.webp",
  "assets/projects-images/jack-5.webp",
  "assets/projects-images/shutter-5.webp",
  /* NDT:region:hero_arc_images:end */
];

const IMAGES = RAW_IMAGES.map((src) => new URL(`../${src}`, import.meta.url).href);
const THUMB_IMAGES = RAW_IMAGES.map((src) => {
  const thumbSrc = src.replace(
    /assets\/projects-images\/([^/]+)\.webp$/i,
    "assets/projects-images/thumbs/$1.webp"
  );
  return new URL(`../${thumbSrc}`, import.meta.url).href;
});

// تنظیمات اصلی موتور اسلایدر تونلی (WebGL2)
const AR = 1.15;            // نسبت متعادل کارت‌ها (عرض به ارتفاع) با ارتفاع بیشتر و بدون کشیدگی تصویر
const DRIFT_SPEED = 0.44;   // سرعت ثابت و پیوستهٔ سایکل حرکت کارت‌ها (کارت در ثانیه)
const MOTION_GHOST = 0.075; // مقدار ثابت گوست حرکتی ملایم در لبه‌ها (بدون نویز)

const splitWords = (node) => {
  [...node.childNodes].forEach((n) => {
    if (n.nodeType === 3) {
      const f = document.createDocumentFragment();
      n.textContent.split(/(\s+)/).forEach((t) => {
        if (!t) return;
        if (/^\s+$/.test(t)) f.append(t);
        else {
          const s = document.createElement("span");
          s.className = "w";
          s.textContent = t;
          f.append(s);
        }
      });
      n.replaceWith(f);
    } else if (n.nodeType === 1) {
      splitWords(n);
    }
  });
};

const ENTRY_UNITS = 3.6;  // مدت (در تایم‌لاین) ورود کارت‌ها؛ باید با tween مربوطه یکی باشد
const DRIVE_FACTOR = 0.6; // سرعت حرکت وابسته به اسکرول بعد از ورود، نسبت به سرعت ورود (۰ = خاموش)

const clampN = (v, a, b) => Math.min(b, Math.max(a, v));

function parseBgRgb(el) {
  const stage = el.closest(".hero-stage") || document.body;
  const raw = getComputedStyle(stage).backgroundColor || "";
  const m = raw.match(/rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/i);
  if (!m) return [247 / 255, 247 / 255, 243 / 255];
  return [Number(m[1]) / 255, Number(m[2]) / 255, Number(m[3]) / 255];
}

function initFallbackArc(el) {
  const ring = el.querySelector(".hero-arc__ring");
  if (!ring) {
    markReadyMilestone("heroArc");
    return;
  }

  const list = THUMB_IMAGES.length ? THUMB_IMAGES : Array(8).fill(null);
  const fullList = IMAGES.length ? IMAGES : list;
  const count = list.length * Math.max(1, Math.ceil(24 / list.length));
  const step = 360 / count;
  const arcK = Math.max(1, count / 30);
  el.style.setProperty("--arc-k", arcK.toFixed(3));
  const frag = document.createDocumentFragment();
  let settled = 0;
  const eagerGoal = Math.min(4, list.length);
  const bumpReady = () => {
    settled += 1;
    if (settled >= eagerGoal) markReadyMilestone("heroArc");
  };

  for (let i = 0; i < count; i++) {
    const idx = i % list.length;
    const src = list[idx];
    const card = document.createElement("div");
    card.className = "hero-arc__card";
    card.style.setProperty("--a", (i * step).toFixed(3) + "deg");
    if (src) {
      const img = new Image();
      img.alt = "";
      img.decoding = "async";
      img.loading = i < 6 ? "eager" : "lazy";
      img.draggable = false;
      if (i < eagerGoal) {
        img.addEventListener("load", bumpReady, { once: true });
      }
      img.onerror = () => {
        if (img.dataset.fb !== "1" && fullList[idx] && fullList[idx] !== src) {
          img.dataset.fb = "1";
          img.src = fullList[idx];
          return;
        }
        img.remove();
        card.classList.add("is-ph");
        if (i < eagerGoal) bumpReady();
      };
      img.src = src;
      card.append(img);
    } else {
      card.classList.add("is-ph");
      if (i < eagerGoal) bumpReady();
    }
    frag.append(card);
  }
  ring.replaceChildren(frag);
  if (!list[0]) markReadyMilestone("heroArc");
  setTimeout(() => markReadyMilestone("heroArc"), 900);
}

function createTunnelSlider(el, list, fallbackList = list) {
  let perfCfg = getPerfConfig();
  const glProbe = getWebGLInfo();
  if (perfCfg.tier === "ultra-low" && (!glProbe.supported || glProbe.software)) {
    return false;
  }

  const N = Math.max(1, list.length);
  const canvas = document.createElement("canvas");
  canvas.className = "hero-arc__canvas";
  canvas.setAttribute("aria-hidden", "true");

  const gl = canvas.getContext("webgl2", {
    antialias: false,
    alpha: false,
    powerPreference: perfCfg.tier === "low" || perfCfg.tier === "ultra-low" ? "default" : "high-performance",
  });
  if (!gl) return false;

  const maxT = gl.getParameter(gl.MAX_TEXTURE_SIZE) || 4096;
  const CW = Math.min(perfCfg.tier === "low" || perfCfg.tier === "ultra-low" ? 360 : 480, maxT);
  const CH = Math.round(CW / AR);
  const BASE_W = 460;
  const BASE_H = Math.round(BASE_W / AR);
  const PAD = 10;
  const CARD_W = BASE_W - PAD * 2;
  const CARD_H = BASE_H - PAD * 2;
  const RADIUS = 14;
  const sc = CW / BASE_W;

  const tc = document.createElement("canvas");
  tc.width = CW;
  tc.height = CH;
  const g = tc.getContext("2d");
  if (!g) return false;

  const rr = (x, y, w, h, r) => {
    g.beginPath();
    g.moveTo(x + r, y);
    g.arcTo(x + w, y, x + w, y + h, r);
    g.arcTo(x + w, y + h, x, y + h, r);
    g.arcTo(x, y + h, x, y, r);
    g.arcTo(x, y, x + w, y, r);
    g.closePath();
  };

  const loadedImgs = new Array(N).fill(null);

  const drawCardToCanvas = (i) => {
    const img = loadedImgs[i];
    g.clearRect(0, 0, CW, CH);
    g.save();
    g.scale(sc, sc);
    g.save();
    rr(PAD, PAD, CARD_W, CARD_H, RADIUS);
    g.clip();

    if (img && img.naturalWidth > 0 && img.naturalHeight > 0) {
      g.fillStyle = "#e3e3d9";
      g.fillRect(PAD, PAD, CARD_W, CARD_H);
      const fit = Math.max((CARD_W + 2) / img.naturalWidth, (CARD_H + 2) / img.naturalHeight);
      const dw = img.naturalWidth * fit;
      const dh = img.naturalHeight * fit;
      g.drawImage(img, BASE_W * 0.5 - dw * 0.5, BASE_H * 0.5 - dh * 0.5, dw, dh);
    } else {
      const ph = g.createLinearGradient(0, 0, BASE_W, BASE_H);
      ph.addColorStop(0, "#e3e3d9");
      ph.addColorStop(1, "#cecec1");
      g.fillStyle = ph;
      g.fillRect(PAD, PAD, CARD_W, CARD_H);
    }

    const h = g.createLinearGradient(0, 0, 0, BASE_H);
    h.addColorStop(0, "rgba(255,255,255,.14)");
    h.addColorStop(0.25, "rgba(255,255,255,0)");
    g.fillStyle = h;
    g.fillRect(0, 0, BASE_W, BASE_H);
    g.restore();

    g.strokeStyle = "rgba(23,37,29,.10)";
    g.lineWidth = 2;
    rr(PAD + 1, PAD + 1, CARD_W - 2, CARD_H - 2, RADIUS - 1);
    g.stroke();

    g.strokeStyle = "rgba(255,255,255,.35)";
    g.lineWidth = 2;
    rr(PAD + 2, PAD + 2, CARD_W - 4, CARD_H - 4, RADIUS - 2);
    g.stroke();
    g.restore();
  };

  const vs = `#version 300 es
in vec2 a;
void main(){
  gl_Position=vec4(a,0.,1.);
}`;

  const fs = `#version 300 es
precision highp float;
precision highp sampler2DArray;
uniform sampler2DArray tex;
uniform vec2 res,ptr;
uniform float S,vel,blurAmt,CHt,x0u,h0u,tiltU,ptrPow,tapsU;
uniform vec3 bg;
out vec4 o;
const float AR=${AR};
vec4 samp(float q,float v,float lod){
  int qi=int(floor(q));
  int idx=((qi%${N})+${N})%${N};
  float f=clamp(fract(q),0.,.999999);
  return textureLod(tex,vec3(f,v,float(idx)),lod);
}
void main(){
  vec2 px=gl_FragCoord.xy;
  float asp=res.x/res.y;
  float xn=(px.x-.5*res.x)/(.5*res.x);
  bool left=xn<0.;
  float ax=abs(xn);
  float y=px.y/res.y-.5;
  float x0=x0u,h0=h0u;
  float yDip=clamp((.62-x0)*.38,0.,.085);
  float yc=y+yDip*(1.-ax*ax);
  float H=h0*(1.+(ax/x0)*(ax/x0));
  float dy=yc/H;
  float ady=abs(dy);
  float K=(asp*.5)*x0/(2.*AR*h0);
  float Q=(left?-1.:1.)*K*atan(ax/x0)+.109-S+7.;
  dy-=tiltU*(fract(Q)-.5)*2.*(.35+ax);
  ady=abs(dy);
  float edgeBlur=clamp((1.1-x0)/.7,.28,1.)*.045;
  float soft=1.5/(res.y*H)+edgeBlur*ax*ax*ax;
  float a=1.-smoothstep(1.-soft,1.+soft,ady);
  float lod=log2(max(1.,CHt/(2.*H*res.y)))+1.25*smoothstep(.80,1.,ax);
  float ambientDist=length(vec2((xn-ptr.x)*.75,(y-.18-ptr.y)*1.25));
  float ambientGlow=exp(-ambientDist*ambientDist*2.6)*(.018+.030*ptrPow);
  vec3 baseBg=mix(bg,vec3(.604,.776,.325),ambientGlow);
  vec3 col=baseBg;
  if(ady<1.+soft){
    float v=clamp(dy,-1.,1.)*.5+.5;
    float sp=vel*blurAmt*smoothstep(.68,1.,ax)*smoothstep(.68,1.,ax);
    int taps=clamp(int(tapsU+.5),1,7);
    if(taps<=1||sp<.0008){
      vec4 acc=samp(Q,v,lod);
      col=baseBg*(1.-acc.a*a)+acc.rgb*a;
    }else{
      vec4 acc=vec4(0.);
      float denom=max(1.,float(taps-1));
      for(int i=0;i<7;i++){
        if(i>=taps) break;
        float t=float(i)/denom-.5;
        acc+=samp(Q+t*sp,v,lod);
      }
      acc/=float(taps);
      col=baseBg*(1.-acc.a*a)+acc.rgb*a;
    }
  }
  if(ady>1.){
    float v=dy>0.?.995:.005;
    vec4 e=samp(Q,v,lod+1.);
    vec3 ec=e.rgb/max(e.a,.001);
    float dpx=(ady-1.)*H*res.y;
    float halo=exp(-dpx/14.)*.26*smoothstep(.35,1.,ax)*e.a;
    col=mix(col,ec,halo*(1.-a));
  }
  float vFade=smoothstep(.49,.26,abs(y));
  col*=1.-.05*smoothstep(.9,1.,ax)*(1.-a)*vFade;
  o=vec4(col,1.);
}`;

  const compileShader = (type, src) => {
    const sh = gl.createShader(type);
    if (!sh) return null;
    gl.shaderSource(sh, src);
    gl.compileShader(sh);
    if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) {
      gl.deleteShader(sh);
      return null;
    }
    return sh;
  };

  const vsh = compileShader(gl.VERTEX_SHADER, vs);
  const fsh = compileShader(gl.FRAGMENT_SHADER, fs);
  if (!vsh || !fsh) return false;

  const prog = gl.createProgram();
  if (!prog) return false;
  gl.attachShader(prog, vsh);
  gl.attachShader(prog, fsh);
  gl.linkProgram(prog);
  if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) return false;
  gl.useProgram(prog);

  const buf = gl.createBuffer();
  gl.bindBuffer(gl.ARRAY_BUFFER, buf);
  gl.bufferData(
    gl.ARRAY_BUFFER,
    new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]),
    gl.STATIC_DRAW
  );
  const locA = gl.getAttribLocation(prog, "a");
  gl.enableVertexAttribArray(locA);
  gl.vertexAttribPointer(locA, 2, gl.FLOAT, false, 0, 0);

  const tex = gl.createTexture();
  gl.bindTexture(gl.TEXTURE_2D_ARRAY, tex);
  gl.texParameteri(gl.TEXTURE_2D_ARRAY, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
  gl.texParameteri(gl.TEXTURE_2D_ARRAY, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D_ARRAY, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
  gl.texParameteri(gl.TEXTURE_2D_ARRAY, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);

  const mipLevels = Math.floor(Math.log2(Math.max(CW, CH))) + 1;
  gl.texStorage3D(gl.TEXTURE_2D_ARRAY, mipLevels, gl.RGBA8, CW, CH, N);

  const uploadSingleCanvasToLayer = (i) => {
    if (gl.isContextLost()) return;
    gl.bindTexture(gl.TEXTURE_2D_ARRAY, tex);
    gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, true);
    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
    gl.texSubImage3D(gl.TEXTURE_2D_ARRAY, 0, 0, 0, i, CW, CH, 1, gl.RGBA, gl.UNSIGNED_BYTE, tc);
  };

  const uploadLayer = (i, regenMipmap = true) => {
    if (gl.isContextLost()) return;
    drawCardToCanvas(i);
    uploadSingleCanvasToLayer(i);
    if (regenMipmap) gl.generateMipmap(gl.TEXTURE_2D_ARRAY);
  };

  const uploadAllLayers = () => {
    if (gl.isContextLost()) return;
    // Draw the shared placeholder once if no images have decoded yet to avoid 22 redundant 2D draws
    const anyLoaded = loadedImgs.some(Boolean);
    if (!anyLoaded) {
      drawCardToCanvas(0);
      gl.bindTexture(gl.TEXTURE_2D_ARRAY, tex);
      gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, true);
      gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
      for (let i = 0; i < N; i++) {
        gl.texSubImage3D(gl.TEXTURE_2D_ARRAY, 0, 0, 0, i, CW, CH, 1, gl.RGBA, gl.UNSIGNED_BYTE, tc);
      }
    } else {
      for (let i = 0; i < N; i++) uploadLayer(i, false);
    }
    gl.bindTexture(gl.TEXTURE_2D_ARRAY, tex);
    gl.generateMipmap(gl.TEXTURE_2D_ARRAY);
  };
  uploadAllLayers();

  const uTex = gl.getUniformLocation(prog, "tex");
  const uRes = gl.getUniformLocation(prog, "res");
  const uPtr = gl.getUniformLocation(prog, "ptr");
  const uPtrPow = gl.getUniformLocation(prog, "ptrPow");
  const uS = gl.getUniformLocation(prog, "S");
  const uVel = gl.getUniformLocation(prog, "vel");
  const uBlur = gl.getUniformLocation(prog, "blurAmt");
  const uCHt = gl.getUniformLocation(prog, "CHt");
  const uX0 = gl.getUniformLocation(prog, "x0u");
  const uH0 = gl.getUniformLocation(prog, "h0u");
  const uTilt = gl.getUniformLocation(prog, "tiltU");
  const uTaps = gl.getUniformLocation(prog, "tapsU");
  const uBg = gl.getUniformLocation(prog, "bg");
  gl.uniform1i(uTex, 0);

  // جایگزینی رینگِ قبلی با بوم WebGL2
  el.classList.add("hero-arc--tunnel");
  el.replaceChildren(canvas);

  let cssW = Math.max(1, el.clientWidth || innerWidth);
  let cssH = Math.max(1, el.clientHeight || 340);
  let bg = parseBgRgb(el);

  const resize = () => {
    perfCfg = getPerfConfig();
    const r = el.getBoundingClientRect();
    cssW = Math.max(1, Math.round(r.width || el.clientWidth || innerWidth));
    cssH = Math.max(1, Math.round(r.height || el.clientHeight || 340));
    const dpr = Math.min(window.devicePixelRatio || 1, perfCfg.heroDprCap);
    const pw = Math.max(1, Math.round(cssW * dpr));
    const ph = Math.max(1, Math.round(cssH * dpr));
    if (canvas.width !== pw || canvas.height !== ph) {
      canvas.width = pw;
      canvas.height = ph;
    }
    gl.viewport(0, 0, canvas.width, canvas.height);
    bg = parseBgRgb(el);
  };

  let S = 0;
  let vel = DRIFT_SPEED;
  let targetVel = DRIFT_SPEED;
  let tiltPos = 0;
  let tiltVel = 0;
  let targetTilt = 0;

  let dragging = false;
  let pointerActive = false;
  let pointerId = -1;
  let startX = 0;
  let startY = 0;
  let lastX = 0;
  let lastMoveT = 0;
  let dragVel = 0;
  let dragSamples = [];
  let coasting = false;
  let coastVel = DRIFT_SPEED;

  let ptrTargetX = 0;
  let ptrTargetY = 0;
  let ptrTargetPow = 0;
  let ptrX = 0;
  let ptrY = 0;
  let ptrPow = 0;
  let shinePhase = 0.6;
  let breathPhase = 0;

  const drawFrame = () => {
    if (gl.isContextLost() || !canvas.width || !canvas.height) return;
    const asp = cssW / Math.max(1, cssH);
    const wNarrow = clampN((1200 - cssW) / (1200 - 360), 0, 1);
    const sNarrow = wNarrow * wNarrow * (3 - 2 * wNarrow);
    const aNarrow = clampN(1 - (asp - 1.3) / 0.85, 0, 1);
    const depthMix = Math.max(sNarrow, aNarrow);
    const tiltDamp = 1 + Math.abs(tiltPos) * 1.0;

    // هر چه عرض صفحه کمتر می‌شود، عمق تونل کاهش می‌یابد و کارت‌ها متناسب باقی می‌مانند
    const x0u = 0.40 + 0.62 * depthMix;
    const maxV = (0.475 - 0.035 * depthMix) / tiltDamp;
    const maxFromW = (asp * 0.56) / (2 * AR * tiltDamp);
    const maxH = Math.min(maxV, maxFromW);
    const h0u = maxH / (1 + 1 / (x0u * x0u));
    const Smod = ((S % N) + N) % N;

    gl.uniform2f(uRes, canvas.width, canvas.height);
    gl.uniform2f(uPtr, ptrX, ptrY);
    gl.uniform1f(uPtrPow, ptrPow);
    gl.uniform1f(uS, Smod);
    gl.uniform1f(uVel, vel);
    gl.uniform1f(uBlur, MOTION_GHOST);
    gl.uniform1f(uCHt, CH);
    gl.uniform1f(uX0, x0u);
    gl.uniform1f(uH0, h0u);
    gl.uniform1f(uTilt, tiltPos);
    gl.uniform1f(uTaps, perfCfg.heroBlurTaps);
    gl.uniform3f(uBg, bg[0], bg[1], bg[2]);
    gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
  };

  let raf = 0;
  let last = performance.now();
  let isVisible = true;
  const reducedMq = window.matchMedia("(prefers-reduced-motion: reduce)");
  const isPaused = () =>
    reducedMq.matches ||
    document.documentElement.classList.contains("motion-paused");

  const introLayer = el.closest(".hero-intro");
  const heroStage = el.closest(".hero-stage");

  if (heroStage) {
    heroStage.addEventListener(
      "pointermove",
      (e) => {
        if (e.pointerType === "touch" || isPaused() || !perfCfg.enableHeroCssVars) return;
        const r = heroStage.getBoundingClientRect();
        if (!r.width || !r.height) return;
        ptrTargetX = clampN(((e.clientX - r.left) / r.width) * 2 - 1, -1, 1);
        ptrTargetY = clampN(1 - ((e.clientY - r.top) / r.height) * 2, -1, 1);
        ptrTargetPow = 1;
      },
      { passive: true }
    );
    heroStage.addEventListener("pointerleave", () => {
      ptrTargetX = 0;
      ptrTargetY = 0;
      ptrTargetPow = 0;
    });
  }

  let cssVarsCleared = false;
  let lastShineTick = 0;
  const syncTitleFx = (reset = false) => {
    if (!introLayer) return;
    if (reset || !perfCfg.enableHeroCssVars) {
      if (!cssVarsCleared) {
        introLayer.style.removeProperty("--ht-x");
        introLayer.style.removeProperty("--ht-y");
        introLayer.style.removeProperty("--ht-shine");
        introLayer.style.removeProperty("--ndt-x");
        introLayer.style.removeProperty("--ndt-y");
        introLayer.style.removeProperty("--ndt-s");
        introLayer.style.removeProperty("--ndt-op");
        introLayer.style.removeProperty("--ndt-glow");
        cssVarsCleared = true;
      }
      return;
    }
    // On mid tier, throttle CSS custom property shine updates to ~24Hz to reduce text clip repaints
    const now = performance.now();
    if (perfCfg.tier !== "high" && now - lastShineTick < 40) return;
    lastShineTick = now;
    cssVarsCleared = false;

    const dragEnergy = clampN(Math.abs(vel - DRIFT_SPEED) / 5.5, 0, 1);
    const dragShift = clampN((vel - DRIFT_SPEED) / 6, -1, 1);
    const htX = -ptrX * 5.5 + dragShift * 4.5;
    const htY = -ptrY * 3.0;
    const ndtX = ptrX * 11.5 - dragShift * 8.5;
    const ndtY = ptrY * 6.0;
    const ndtScale = 1 + 0.012 * Math.sin(breathPhase) + dragEnergy * 0.02;
    const ndtOp = 0.25 + 0.035 * (0.5 + 0.5 * Math.sin(breathPhase)) + dragEnergy * 0.08;
    const shinePct = 50 - 50 * Math.cos(shinePhase);
    const ndtGlow = 0.22 + 0.24 * dragEnergy + 0.16 * ptrPow;

    introLayer.style.setProperty("--ht-x", htX.toFixed(2) + "px");
    introLayer.style.setProperty("--ht-y", htY.toFixed(2) + "px");
    introLayer.style.setProperty("--ht-shine", shinePct.toFixed(2) + "%");
    introLayer.style.setProperty("--ndt-x", ndtX.toFixed(2) + "px");
    introLayer.style.setProperty("--ndt-y", ndtY.toFixed(2) + "px");
    introLayer.style.setProperty("--ndt-s", ndtScale.toFixed(4));
    introLayer.style.setProperty("--ndt-op", ndtOp.toFixed(3));
    introLayer.style.setProperty("--ndt-glow", ndtGlow.toFixed(3));
  };

  const stepPhysics = (dt) => {
    if (dragging) {
      targetVel = clampN(dragVel, -14, 14);
      targetTilt = clampN(dragVel * 0.022, -0.165, 0.165);
      dragVel *= Math.exp(-9 * dt);
    } else if (coasting) {
      coastVel += (DRIFT_SPEED - coastVel) * Math.min(1, dt * 3.2);
      S += coastVel * dt;
      targetVel = coastVel;
      targetTilt = clampN((coastVel - DRIFT_SPEED) * 0.022, -0.165, 0.165);
      if (Math.abs(coastVel - DRIFT_SPEED) < 0.015) {
        coasting = false;
        targetVel = DRIFT_SPEED;
        targetTilt = 0;
      }
    } else {
      S += DRIFT_SPEED * dt;
      targetVel = DRIFT_SPEED;
      targetTilt = 0;
    }

    vel += (targetVel - vel) * Math.min(1, dt * 12);

    // فنر نرم و متعادل برای توییست کارت‌ها هنگام کشیدن و پرتاب با دست
    const tiltAcc = (targetTilt - tiltPos) * 130 - tiltVel * 16;
    tiltVel += tiltAcc * dt;
    tiltPos += tiltVel * dt;

    const dragEnergy = clampN(Math.abs(vel - DRIFT_SPEED) / 5.5, 0, 1);
    const kPtr = 1 - Math.exp(-5.5 * dt);
    ptrX += (ptrTargetX - ptrX) * kPtr;
    ptrY += (ptrTargetY - ptrY) * kPtr;
    const goalPow = Math.max(ptrTargetPow, dragEnergy * 0.9);
    ptrPow += (goalPow - ptrPow) * (1 - Math.exp(-4.5 * dt));

    breathPhase += dt * 0.9;
    shinePhase += dt * 0.45 + (vel - DRIFT_SPEED) * dt * 0.16;
  };

  const tick = (now) => {
    raf = 0;
    if (!isVisible || document.hidden || isPaused()) {
      vel = 0;
      tiltPos = 0;
      tiltVel = 0;
      ptrX = 0;
      ptrY = 0;
      ptrPow = 0;
      syncTitleFx(true);
      drawFrame();
      return;
    }
    const dt = Math.min(0.05, Math.max(0.001, (now - last) / 1000));
    last = now;

    // Track intro visibility via dataset flag instead of forcing getComputedStyle every RAF frame
    if (!introLayer || introLayer.dataset.introHidden !== "true") {
      stepPhysics(dt);
      syncTitleFx(false);
      drawFrame();
    }
    raf = requestAnimationFrame(tick);
  };

  const syncRun = () => {
    if (isVisible && !document.hidden && !isPaused()) {
      if (!raf) {
        last = performance.now();
        raf = requestAnimationFrame(tick);
      }
    } else {
      if (raf) {
        cancelAnimationFrame(raf);
        raf = 0;
      }
      vel = 0;
      tiltPos = 0;
      tiltVel = 0;
      ptrX = 0;
      ptrY = 0;
      ptrPow = 0;
      syncTitleFx(true);
      drawFrame();
    }
  };

  // Priority batched loading & mipmap generation: avoids 23 synchronous mipmap stalls at startup
  const prioritySet = new Set([0, 1, 2, 3, 4, N - 1, N - 2].filter((idx) => idx >= 0 && idx < N));
  let priorityResolved = 0;
  const priorityGoal = prioritySet.size;
  const pendingUploadIndices = [];
  let flushScheduled = 0;
  let readyNotified = false;

  const notifyHeroReady = () => {
    if (readyNotified) return;
    readyNotified = true;
    markReadyMilestone("heroArc");
  };

  const flushLayerBatch = () => {
    flushScheduled = 0;
    if (!pendingUploadIndices.length || gl.isContextLost()) return;
    // Process up to 4 layers per frame so main thread never blocks
    const batch = pendingUploadIndices.splice(0, 4);
    for (const idx of batch) {
      uploadLayer(idx, false);
    }
    gl.bindTexture(gl.TEXTURE_2D_ARRAY, tex);
    gl.generateMipmap(gl.TEXTURE_2D_ARRAY);
    drawFrame();
    if (pendingUploadIndices.length) {
      flushScheduled = requestAnimationFrame(flushLayerBatch);
    } else if (!readyNotified && priorityResolved >= priorityGoal) {
      notifyHeroReady();
    }
  };

  const scheduleLayerUpload = (idx) => {
    pendingUploadIndices.push(idx);
    if (!flushScheduled) {
      flushScheduled = requestAnimationFrame(flushLayerBatch);
    }
  };

  const loadSlide = (i, isPriority) => {
    const img = new Image();
    img.decoding = "async";
    const done = (ok) => {
      if (ok && img.naturalWidth > 0) {
        loadedImgs[i] = img;
        scheduleLayerUpload(i);
      }
      if (isPriority) {
        priorityResolved++;
        if (priorityResolved >= priorityGoal) {
          // Flush any priority uploads immediately then signal hero readiness
          if (flushScheduled) {
            cancelAnimationFrame(flushScheduled);
            flushScheduled = 0;
          }
          if (pendingUploadIndices.length && !gl.isContextLost()) {
            const batch = pendingUploadIndices.splice(0, pendingUploadIndices.length);
            for (const idx of batch) uploadLayer(idx, false);
            gl.bindTexture(gl.TEXTURE_2D_ARRAY, tex);
            gl.generateMipmap(gl.TEXTURE_2D_ARRAY);
            drawFrame();
          }
          notifyHeroReady();
        }
      }
    };
    img.onload = () => done(true);
    img.onerror = () => {
      if (img.dataset.fb !== "1" && fallbackList[i] && fallbackList[i] !== list[i]) {
        img.dataset.fb = "1";
        img.src = fallbackList[i];
        return;
      }
      done(false);
    };
    img.src = list[i];
  };

  prioritySet.forEach((idx) => loadSlide(idx, true));

  const remaining = [];
  for (let i = 0; i < N; i++) {
    if (!prioritySet.has(i)) remaining.push(i);
  }
  const loadRemainingBatch = () => {
    const chunk = remaining.splice(0, 4);
    chunk.forEach((idx) => loadSlide(idx, false));
    if (remaining.length) {
      if (typeof requestIdleCallback === "function") {
        requestIdleCallback(loadRemainingBatch, { timeout: 600 });
      } else {
        setTimeout(loadRemainingBatch, 80);
      }
    }
  };
  if (remaining.length) {
    setTimeout(loadRemainingBatch, 180);
  }
  // Safety guarantee: never block splash beyond 1.4s on slow networks
  setTimeout(notifyHeroReady, 1400);

  // تعامل لمسی و ماوس بدون مسدود کردن اسکرول عمودی صفحه
  canvas.addEventListener("pointerdown", (e) => {
    if (e.button !== 0 || isPaused()) return;
    const now = performance.now();
    pointerActive = true;
    dragging = false;
    pointerId = e.pointerId;
    startX = e.clientX;
    startY = e.clientY;
    lastX = e.clientX;
    lastMoveT = now;
    dragVel = 0;
    dragSamples = [{ t: now, s: S }];
    coasting = false;
  });

  canvas.addEventListener("pointermove", (e) => {
    if (!pointerActive || e.pointerId !== pointerId) return;
    const dxStart = e.clientX - startX;
    const dyStart = e.clientY - startY;
    if (!dragging) {
      if (Math.hypot(dxStart, dyStart) < 5) return;
      if (Math.abs(dyStart) > Math.abs(dxStart) * 1.1) {
        pointerActive = false;
        return;
      }
      dragging = true;
      canvas.classList.add("is-dragging");
      try {
        canvas.setPointerCapture(pointerId);
      } catch {
        /* ignore */
      }
    }
    const now = performance.now();
    const dt = Math.max(0.004, (now - lastMoveT) / 1000);
    const dx = e.clientX - lastX;
    lastX = e.clientX;
    lastMoveT = now;

    const asp = cssW / Math.max(1, cssH);
    const sens = clampN(asp * 0.72, 1.8, 3.8) / Math.max(1, cssW);
    const dS = dx * sens;
    S += dS;
    dragVel = dragVel * 0.45 + (dS / dt) * 0.55;
    dragSamples.push({ t: now, s: S });
    const cutoff = now - 100;
    while (dragSamples.length > 2 && dragSamples[0].t < cutoff) {
      dragSamples.shift();
    }
  });

  const endDrag = (e) => {
    if (!pointerActive || e.pointerId !== pointerId) return;
    pointerActive = false;
    if (dragging) {
      dragging = false;
      canvas.classList.remove("is-dragging");
      try {
        canvas.releasePointerCapture(pointerId);
      } catch {
        /* ignore */
      }
      const now = performance.now();
      const first = dragSamples.find((p) => now - p.t <= 110) || dragSamples[0];
      const span = first ? (now - first.t) / 1000 : 0;
      const flickVel = span > 0.012 ? (S - first.s) / span : dragVel;
      coastVel = clampN(flickVel, -15, 15);
      coasting = true;
    }
  };

  canvas.addEventListener("pointerup", endDrag);
  canvas.addEventListener("pointercancel", endDrag);

  // اسکرول افقی ترک‌پد روی اسلایدر (بدون اختلال در اسکرول عمودی صفحه)
  canvas.addEventListener(
    "wheel",
    (e) => {
      if (isPaused()) return;
      if (Math.abs(e.deltaX) > Math.abs(e.deltaY) && Math.abs(e.deltaX) > 2) {
        e.preventDefault();
        const asp = cssW / Math.max(1, cssH);
        const sens = clampN(asp * 0.72, 1.8, 3.8) / Math.max(1, cssW);
        const dS = -e.deltaX * sens;
        S += dS;
        coastVel = clampN((coasting ? coastVel : DRIFT_SPEED) * 0.4 + dS * 12, -14, 14);
        coasting = true;
      }
    },
    { passive: false }
  );

  canvas.addEventListener("webglcontextlost", (e) => {
    e.preventDefault();
    if (raf) {
      cancelAnimationFrame(raf);
      raf = 0;
    }
  });

  canvas.addEventListener("webglcontextrestored", () => {
    uploadAllLayers();
    resize();
    drawFrame();
    syncRun();
  });

  let rt = 0;
  const ro = new ResizeObserver(() => {
    clearTimeout(rt);
    rt = setTimeout(() => {
      resize();
      drawFrame();
    }, 60);
  });
  ro.observe(el);

  const io = new IntersectionObserver(
    (entries) => {
      isVisible = entries[0]?.isIntersecting ?? true;
      syncRun();
    },
    { rootMargin: "120px" }
  );
  io.observe(el);

  const classObs = new MutationObserver(syncRun);
  classObs.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ["class"],
  });

  document.addEventListener("visibilitychange", syncRun);
  reducedMq.addEventListener?.("change", syncRun);
  window.addEventListener("ndt:perftierchange", () => {
    resize();
    if (!perfCfg.enableHeroCssVars) syncTitleFx(true);
    drawFrame();
  });

  resize();
  drawFrame();
  syncRun();
  return true;
}

/**
 * قوس تصاویر سکشن «خدمات ما».
 * - به‌صورت پیش‌فرض هیچ کارتی دیده نمی‌شود.
 * - با شروع اسکرول در این سکشن (setProgress 0→1) کارت‌ها یکی‌یکی از لبهٔ چپ صفحه وارد می‌شوند
 *   و روی قوس به سمت راست ادامه می‌دهند؛ بعد از ورود هم به آرامی (و با اسکرول سریع‌تر) می‌چرخند.
 */
function createReelArc(el) {
  const ring = el.querySelector(".hero-arc__ring");
  if (!ring) return { stop() {}, setProgress() {} };

  const BASE_PX_PER_SEC = 30;   // سرعت پایه وقتی اسکرول نمی‌شود (px/s روی قوس)
  const SCROLL_RATIO = 0.015;   // هر px اسکرول چند px حرکت اضافه به قوس بدهد
  const MAX_BOOST_PX = 50;      // سقف سرعت اضافهٔ ناشی از اسکرول (px/s)
  const SMOOTH = 6;             // نرمی اعمال حرکت اسکرول (بیشتر = سریع‌تر دنبال اسکرول)
  const RAD = 180 / Math.PI;

  let cards = [];
  let period = 360;
  let step = 20, R = 1500, spawn = -70, rightLim = 12, entryDeg = 90;
  let drive = 0;     // مدت اسکرول‌شده بعد از پایان ورود (واحد تایم‌لاین)
  let prog = 0;      // پیشرفت ورود (0..1) که از اسکرول می‌آید
  let tTime = 0;     // حرکت زمانی بعد از ورود (درجه)
  let queue = 0;     // مسافت اسکرول‌شده‌ای که هنوز به حرکت قوس تبدیل نشده
  let raf = 0;
  let last = performance.now();
  let lastY = window.scrollY;
  let isVisible = true;

  const ensureTick = () => {
    if (!raf && isVisible && !document.hidden && prog > 0.001) {
      last = performance.now();
      lastY = window.scrollY;
      raf = requestAnimationFrame(tick);
    }
  };

  const layout = () => {
    const W = el.clientWidth || innerWidth;
    const mobile = W < 768;
    const cw = mobile ? clampN(W * 0.36, 118, 170) : clampN(W * 0.165, 160, 280);
    R = mobile ? W * 1.0 : W * 0.78;
    const cx = mobile ? W * 0.5 : W * 0.74;
    el.style.setProperty("--cw", cw.toFixed(1) + "px");
    el.style.setProperty("--R", R.toFixed(1) + "px");
    el.style.setProperty("--cx", cx.toFixed(1) + "px");
    el.style.setProperty("--crest", mobile ? ".62" : "-.42");

    const half = (cw / 2 / R) * RAD * 1.7; // نیم‌عرض کارت به درجه (با حاشیه)
    spawn = -(Math.asin(Math.min(0.98, cx / R)) * RAD + half);
    rightLim = mobile ? Math.asin(Math.min(0.98, (W - cx) / R)) * RAD + half : half * 0.5;

    const base = Math.max(12, Math.ceil((2 * Math.PI * R) / (cw * 1.3)));
    step = 360 / base;
    entryDeg = rightLim - spawn + step * 0.6;
    const n = Math.max(1, IMAGES.length);
    const needed = Math.ceil((rightLim - spawn) / step) + 2;
    const count = Math.ceil(needed / n) * n;
    period = count * step;

    if (count === cards.length) return;
    const frag = document.createDocumentFragment();
    cards = [];
    for (let i = 0; i < count; i++) {
      const idx = (i + 3) % Math.max(1, THUMB_IMAGES.length);
      const thumbSrc = THUMB_IMAGES[idx];
      const fullSrc = IMAGES[idx];
      const card = document.createElement("div");
      card.className = "hero-arc__card";
      card.style.visibility = "hidden";
      const img = new Image();
      img.alt = "";
      img.loading = "lazy";
      img.decoding = "async";
      img.draggable = false;
      img.onerror = () => {
        if (img.dataset.fb !== "1" && fullSrc && fullSrc !== thumbSrc) {
          img.dataset.fb = "1";
          img.src = fullSrc;
          return;
        }
        img.remove();
        card.classList.add("is-ph");
      };
      img.src = thumbSrc;
      card.append(img);
      cards.push(card);
      frag.append(card);
    }
    ring.replaceChildren(frag);
  };

  const place = () => {
    const T = prog * entryDeg + tTime + drive * (entryDeg / ENTRY_UNITS) * DRIVE_FACTOR;
    const started = prog > 0.002;
    for (let i = 0; i < cards.length; i++) {
      const c = cards[i];
      const raw = T - i * step;
      if (!started || raw <= 0) {
        if (c.style.visibility !== "hidden") c.style.visibility = "hidden";
        continue;
      }
      const th = (raw % period) + spawn;
      if (th > rightLim) {
        if (c.style.visibility !== "hidden") c.style.visibility = "hidden";
        continue;
      }
      c.style.visibility = "visible";
      c.style.transform = `rotate(${th.toFixed(3)}deg) translateY(${(-R).toFixed(1)}px)`;
    }
  };

  const tick = (now) => {
    raf = 0;
    if (!isVisible || document.hidden || prog <= 0.001) {
      if (prog <= 0.001) {
        tTime = 0;
        place();
      }
      return;
    }
    const dt = Math.min(0.05, Math.max(0.001, (now - last) / 1000));
    last = now;
    const y = window.scrollY;
    const dy = Math.abs(y - lastY);
    lastY = y;

    queue = Math.min(queue + dy * SCROLL_RATIO, MAX_BOOST_PX);
    const move = Math.min(queue * Math.min(1, dt * SMOOTH), MAX_BOOST_PX * dt);
    queue -= move;

    tTime += ((BASE_PX_PER_SEC * dt + move) / R) * RAD * Math.min(1, prog * 2);
    place();
    raf = requestAnimationFrame(tick);
  };

  layout();
  let rt;
  const ro = new ResizeObserver(() => { clearTimeout(rt); rt = setTimeout(layout, 120); });
  ro.observe(el);
  const io = new IntersectionObserver((entries) => {
    isVisible = entries[0]?.isIntersecting ?? true;
    ensureTick();
  }, { rootMargin: "100px" });
  io.observe(el.closest(".hero-stage") || el);
  document.addEventListener("visibilitychange", ensureTick);

  return {
    setProgress(p) {
      prog = clampN(p, 0, 1);
      if (prog <= 0.001) {
        tTime = 0;
        place();
      } else {
        ensureTick();
      }
    },
    setDrive(u) { drive = Math.max(0, u); },
    stop() {
      cancelAnimationFrame(raf);
      raf = 0;
      clearTimeout(rt);
      ro.disconnect();
      io.disconnect();
      document.removeEventListener("visibilitychange", ensureTick);
      ring.replaceChildren();
      cards = [];
    },
  };
}

export function initHeroArc() {
  const el = document.getElementById("hero-arc");
  if (el) {
    const ok = createTunnelSlider(el, THUMB_IMAGES, IMAGES);
    if (!ok) initFallbackArc(el);
  } else {
    markReadyMilestone("heroArc");
  }

  const hero = document.getElementById("home");
  if (hero) hero.querySelectorAll("[data-split]").forEach(splitWords);
}

export function initHeroScroll(gsap, ST, reduced, opts = {}) {
  const hero = document.getElementById("home");
  const services = document.getElementById("services");

  const resetServices = () => {
    if (!services) return;
    services.classList.remove("is-under-hero");
    services.style.removeProperty("--services-pull");
    services.style.marginBlockStart = "";
    window.__servicesRevealY = null;
    window.__servicesUnpinY = null;
  };
  const extraPx = () => (opts.firstItemPinVh ?? 0.5) * innerHeight;

  if (!hero) {
    resetServices();
    return () => {};
  }
  if (reduced) {
    hero.classList.remove("is-pinned");
    resetServices();
    return () => {};
  }

  hero.classList.add("is-pinned");
  const q = (s) => hero.querySelector(s);
  const qa = (s) => [...hero.querySelectorAll(s)];
  const intro = q(".hero-intro");
  const stage = q(".hero-stage");
  const story = q(".hero-story");
  const stmt = q(".hero-statement");
  const reel = q(".hero-reel");
  const list = q(".hero-reel__list");
  const actions = q(".hero-actions");
  const words = qa(".hero-statement .w");
  const reelArc = q(".hero-arc--reel");
  const reelArcCtl = reelArc ? createReelArc(reelArc) : null;
  const arcState = { p: 0, u: 0 };
  const items = qa(".hero-reel__list li");

  const perfCfg = getPerfConfig();
  const useScrollBlur = perfCfg.enableScrollBlur !== false;
  const wordBlurPx = perfCfg.scrollBlurMax ?? 10;
  const fadeBlurPx = perfCfg.fadeBlurMax ?? 0;
  const useReelBlur = perfCfg.enableReelBlur;

  gsap.set(
    words,
    useScrollBlur && wordBlurPx > 0
      ? { opacity: 0.12, filter: `blur(${wordBlurPx}px)` }
      : { opacity: 0.12, y: 10 }
  );
  gsap.set(actions, { autoAlpha: 0, y: 14 });
  // Keep statement hidden at t=0 so words never bleed over the hero intro before dissolve
  gsap.set(stmt, { autoAlpha: 0 });
  gsap.set(reel, { autoAlpha: 0 });
  if (intro) intro.dataset.introHidden = "false";

  const st = { p: 0 };
  const render = () => {
    const lh = list.clientHeight / 3;
    items.forEach((li, i) => {
      const d = i - st.p;
      const a = Math.abs(d);
      const g = 24 + Math.min(a, 1) * 150;
      li.style.transform = `translate3d(0,${(d * lh).toFixed(1)}px,0)`;
      li.style.opacity = Math.max(0, 1 - a * 0.55).toFixed(3);
      li.style.color = `rgb(${g},${g},${g})`;
      if (useReelBlur) {
        li.style.filter = a < 0.05 ? "none" : `blur(${(Math.min(a, 2) * 1.5).toFixed(1)}px)`;
      } else if (li.style.filter) {
        li.style.filter = "";
      }
    });
  };
  render();

  let approachedServices = false;
  const tl = gsap.timeline({
    defaults: { ease: "none" },
    scrollTrigger: {
      trigger: hero,
      start: "top top",
      end: () => "+=" + innerHeight * 5.2,
      pin: q(".hero-stage"),
      scrub: 0.25,
      anticipatePin: opts.anticipatePin ?? 1,
      invalidateOnRefresh: true,
      onRefresh: render,
      onUpdate(self) {
        if (!approachedServices && self.progress >= 0.25) {
          approachedServices = true;
          opts.onApproachServices?.();
        }
      },
    },
  });

  // 1) intro (title + tunnel slider) dissolves
  tl.to(
    intro,
    {
      opacity: 0,
      ...(fadeBlurPx > 0 ? { filter: `blur(${fadeBlurPx}px)` } : {}),
      y: -40,
      scale: 0.97,
      duration: 0.8,
      ease: "power1.in",
      onUpdate() {
        if (intro) {
          intro.dataset.introHidden = Number(gsap.getProperty(intro, "opacity")) <= 0.015 ? "true" : "false";
        }
      },
    },
    0.2
  );
  // 2) statement fades into view once intro clears, then reveals word-by-word with blur
  tl.to(stmt, { autoAlpha: 1, duration: 0.22 }, 0.78);
  tl.to(
    words,
    useScrollBlur && wordBlurPx > 0
      ? { opacity: 1, filter: "blur(0px)", duration: 0.32, stagger: 0.045 }
      : { opacity: 1, y: 0, duration: 0.32, stagger: 0.045 },
    0.92
  );
  tl.to(actions, { autoAlpha: 1, y: 0, duration: 0.3 }, 1.8);
  tl.to(
    stmt,
    {
      autoAlpha: 0,
      ...(fadeBlurPx > 0 ? { filter: `blur(${fadeBlurPx}px)` } : {}),
      y: -30,
      duration: 0.5,
      ease: "power1.in",
    },
    2.6
  );
  // 3) reel: "خدمات ما:"
  tl.fromTo(
    reel,
    useScrollBlur && wordBlurPx > 0
      ? { autoAlpha: 0, filter: `blur(${Math.min(10, wordBlurPx)}px)` }
      : { autoAlpha: 0, y: 18 },
    useScrollBlur && wordBlurPx > 0
      ? { autoAlpha: 1, filter: "blur(0px)", duration: 0.45 }
      : { autoAlpha: 1, y: 0, duration: 0.45 },
    3.0
  );
  if (reelArcCtl) {
    tl.fromTo(
      arcState,
      { p: 0 },
      { p: 1, duration: ENTRY_UNITS, ease: "none", onUpdate: () => reelArcCtl.setProgress(arcState.p) },
      3.0
    );
  }
  const t0 = 3.6;
  const gap = 1.0;
  const swap = 0.55;
  for (let i = 1; i < items.length; i++) {
    tl.to(st, { p: i, duration: swap, ease: "power2.inOut", onUpdate: render }, t0 + (i - 1) * gap);
  }
  // 4) the reel fades out while the services section is already pinned at the top underneath it
  const FADE = 1.0;
  const tLast = t0 + (items.length - 2) * gap + swap + 0.4;
  tl.to(
    story,
    { opacity: 0, ...(fadeBlurPx > 0 ? { filter: `blur(${fadeBlurPx}px)` } : {}), duration: FADE * 0.5, ease: "power1.in" },
    tLast + 0.1
  );
  tl.to(stage, {
    autoAlpha: 0,
    duration: FADE * 0.5,
    ease: "power1.out",
    onUpdate() {
      const pointerEvents =
        Number(gsap.getProperty(stage, "opacity")) < 0.99 ? "none" : "";
      stage.style.pointerEvents = pointerEvents;
      const pinSpacer = stage.closest(".pin-spacer");
      if (pinSpacer) pinSpacer.style.pointerEvents = pointerEvents;
    },
  }, tLast + 0.1 + FADE * 0.5);

  if (reelArcCtl) {
    const driveStart = 3.0 + ENTRY_UNITS;
    const driveEnd = tLast + 0.1 + FADE * 0.5;
    tl.fromTo(
      arcState,
      { u: 0 },
      { u: driveEnd - driveStart, duration: driveEnd - driveStart, ease: "none", onUpdate: () => reelArcCtl.setDrive(arcState.u) },
      driveStart
    );
  }

  let onRefreshInit = null;
  if (services) {
    services.classList.add("is-under-hero");
    const tailPx = () => innerHeight * 5.2 * (FADE / tl.duration());
    onRefreshInit = () => {
      const stageH = q(".hero-stage").offsetHeight || innerHeight;
      services.style.setProperty("--services-pull", -(stageH + tailPx()) + "px");
    };
    ST.addEventListener("refreshInit", onRefreshInit);
    onRefreshInit();

    const servicesPin = ST.create({
      trigger: services,
      start: "top top",
      end: () => "+=" + (tailPx() + extraPx()),
      pin: true,
      pinSpacing: true,
      anticipatePin: opts.anticipatePin ?? 1,
      invalidateOnRefresh: true,
      onUpdate(self) {
        const startExtra = self.end - extraPx();
        const p = clampN((self.scroll() - startExtra) / extraPx(), 0, 1);
        opts.onFirstItemProgress?.(p);
      },
    });
    window.__servicesRevealY = () => servicesPin.end - extraPx();
    window.__servicesUnpinY = () => servicesPin.end;

    const aside = services.querySelector(".catalog-aside");
    const pages = services.querySelector(".catalog-pages");
    const isDesktop = opts.desktop ?? innerWidth >= 1024;
    // Only use GSAP transform pinning for .catalog-aside when ScrollSmoother is active
    // (#smooth-content has a CSS transform). When smoother is OFF, native CSS position: sticky
    // runs on the compositor thread with zero JS scroll lag.
    if (isDesktop && opts.smootherActive && aside && pages) {
      ST.create({
        trigger: aside,
        pinnedContainer: services,
        start: () => servicesPin.end,
        end: () => servicesPin.end + Math.max(0, pages.offsetHeight - aside.offsetHeight),
        pin: aside,
        pinType: "transform",
        pinSpacing: false,
        pinReparent: false,
        invalidateOnRefresh: true,
      });
    }
  }

  return () => {
    reelArcCtl?.stop();
    if (onRefreshInit) ST.removeEventListener("refreshInit", onRefreshInit);
    if (intro) intro.dataset.introHidden = "false";
    stage.style.pointerEvents = "";
    const pinSpacer = stage.closest(".pin-spacer");
    if (pinSpacer) pinSpacer.style.pointerEvents = "";
    resetServices();
  };
}