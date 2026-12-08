// heimdall-gusgato: Appearance panel. Previews live on the dashboard and saves
// the current user's background, phone background, focus, darkening, blur and accent.
// Photos are shrunk to 3840 px and re-saved as JPEG in the browser before upload,
// which also drops their EXIF data (location included) and turns HEIC into JPEG
// wherever the browser can open HEIC.

const MAX_EDGE = 3840;
const PROPS = ["--accent", "--accent-ink", "--dim", "--blur", "--focus", "--bg-image", "--bg-image-phone"];

const hexToRgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));

const luminance = (hex) => {
  const [r, g, b] = hexToRgb(hex).map((c) => {
    const v = c / 255;
    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

const inkFor = (hex) => (luminance(hex) > 0.4 ? "#0B0F14" : "#FFFFFF");

const hslToHex = (h, s, l) => {
  const a = s * Math.min(l, 1 - l);
  const f = (n) => {
    const k = (n + h / 30) % 12;
    const c = l - a * Math.max(Math.min(k - 3, 9 - k, 1), -1);
    return Math.round(c * 255).toString(16).padStart(2, "0");
  };
  return `#${f(0)}${f(8)}${f(4)}`.toUpperCase();
};

// The most common strong hue in the picture, made light enough to read dark text on.
const suggestAccent = (img) => {
  const size = 48;
  const canvas = document.createElement("canvas");
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext("2d", { willReadFrequently: true });
  ctx.drawImage(img, 0, 0, size, size);
  const { data } = ctx.getImageData(0, 0, size, size);
  const buckets = new Array(24).fill(0);
  const sums = new Array(24).fill(0);
  for (let i = 0; i < data.length; i += 4) {
    const r = data[i] / 255;
    const g = data[i + 1] / 255;
    const b = data[i + 2] / 255;
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const l = (max + min) / 2;
    const d = max - min;
    if (d === 0) continue;
    const s = d / (1 - Math.abs(2 * l - 1));
    if (s < 0.25 || l < 0.15 || l > 0.9) continue;
    let h;
    if (max === r) h = ((g - b) / d) % 6;
    else if (max === g) h = (b - r) / d + 2;
    else h = (r - g) / d + 4;
    h = (h * 60 + 360) % 360;
    const bucket = Math.floor(h / 15);
    buckets[bucket] += s;
    sums[bucket] += h * s;
  }
  const best = buckets.indexOf(Math.max(...buckets));
  if (buckets[best] === 0) return null;
  return hslToHex(sums[best] / buckets[best], 0.8, 0.74);
};

const loadImage = (url) =>
  new Promise((resolve, reject) => {
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error("This browser can't open that picture. Try a JPEG or PNG."));
    img.src = url;
  });

// Returns { blob, url, img } for a resized JPEG copy of the chosen file.
const prepareImage = async (file) => {
  const source = URL.createObjectURL(file);
  try {
    const img = await loadImage(source);
    const scale = Math.min(1, MAX_EDGE / Math.max(img.naturalWidth, img.naturalHeight));
    const canvas = document.createElement("canvas");
    canvas.width = Math.round(img.naturalWidth * scale);
    canvas.height = Math.round(img.naturalHeight * scale);
    canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve, reject) => {
      canvas.toBlob((b) => (b ? resolve(b) : reject(new Error("Couldn't re-save the picture."))), "image/jpeg", 0.86);
    });
    return { blob, url: URL.createObjectURL(blob), img };
  } finally {
    URL.revokeObjectURL(source);
  }
};

export default function initAppearance() {
  const panel = document.getElementById("glass-appearance");
  const form = document.getElementById("appearance-form");
  const opener = document.getElementById("glass-appearance-open");
  if (!panel || !form || !opener) return;

  const body = document.body;
  const $ = (id) => document.getElementById(id);
  const status = $("appearance-status");
  const focusBox = $("appearance-focus");
  const focusDot = $("appearance-focus-dot");
  const desktopPreview = $("appearance-desktop-preview");
  const phonePreview = $("appearance-phone-preview");
  const dim = $("appearance-dim");
  const blur = $("appearance-blur");
  const custom = $("appearance-accent");
  const suggested = $("appearance-suggested");

  const saved = {
    desktop: form.dataset.desktop || "",
    phone: form.dataset.phone || "",
    accent: form.dataset.accent,
    dim: Number(form.dataset.dim),
    blur: Number(form.dataset.blur),
    fx: Number(form.dataset.focusX),
    fy: Number(form.dataset.focusY),
  };
  let state;
  let savedStyle = {};
  let savedClasses = "";

  const render = () => {
    body.style.setProperty("--accent", state.accent);
    body.style.setProperty("--accent-ink", inkFor(state.accent));
    body.style.setProperty("--dim", String(state.dim / 100));
    body.style.setProperty("--blur", `${state.blur}px`);
    body.style.setProperty("--focus", `${state.fx}% ${state.fy}%`);
    if (state.desktop) body.style.setProperty("--bg-image", `url("${state.desktop}")`);
    else body.style.removeProperty("--bg-image");
    if (state.phone) body.style.setProperty("--bg-image-phone", `url("${state.phone}")`);
    else body.style.removeProperty("--bg-image-phone");
    body.classList.toggle("has-bg", Boolean(state.desktop));
    body.classList.toggle("has-phone-bg", Boolean(state.phone));

    desktopPreview.style.backgroundImage = state.desktop ? `url("${state.desktop}")` : "";
    desktopPreview.style.backgroundPosition = `${state.fx}% ${state.fy}%`;
    focusDot.style.left = `${state.fx}%`;
    focusDot.style.top = `${state.fy}%`;
    focusDot.hidden = !state.desktop;
    focusBox.setAttribute("aria-label", `Focus point: ${state.fx}% across, ${state.fy}% down`);
    phonePreview.style.backgroundImage = state.phone ? `url("${state.phone}")` : state.desktop ? `url("${state.desktop}")` : "";

    dim.value = state.dim;
    blur.value = state.blur;
    $("appearance-dim-out").textContent = `${state.dim}%`;
    $("appearance-blur-out").textContent = `${state.blur} px`;
    form.querySelectorAll(".appearance-swatch[data-accent]").forEach((swatch) => {
      swatch.setAttribute("aria-pressed", String(swatch.dataset.accent.toUpperCase() === state.accent.toUpperCase()));
    });
    custom.value = state.accent.toLowerCase();
  };

  const open = () => {
    state = { ...saved, desktopBlob: null, phoneBlob: null, removeDesktop: false, removePhone: false };
    savedStyle = Object.fromEntries(PROPS.map((p) => [p, body.style.getPropertyValue(p)]));
    savedClasses = body.className;
    status.textContent = "";
    suggested.hidden = true;
    document.querySelectorAll(".glass-menu[open]").forEach((menu) => menu.removeAttribute("open"));
    panel.hidden = false;
    render();
    $("appearance-close").focus();
  };

  const close = (revert) => {
    if (revert) {
      PROPS.forEach((p) => (savedStyle[p] ? body.style.setProperty(p, savedStyle[p]) : body.style.removeProperty(p)));
      body.className = savedClasses;
    }
    panel.hidden = true;
    opener.closest(".glass-menu")?.querySelector("summary")?.focus();
  };

  opener.addEventListener("click", open);
  $("appearance-close").addEventListener("click", () => close(true));
  $("appearance-cancel").addEventListener("click", () => close(true));
  panel.addEventListener("keydown", (event) => {
    if (event.key === "Escape") close(true);
  });

  const pick = (which) => async (event) => {
    const file = event.target.files && event.target.files[0];
    event.target.value = "";
    if (!file) return;
    status.textContent = "Preparing picture…";
    try {
      const { blob, url, img } = await prepareImage(file);
      if (which === "desktop") {
        Object.assign(state, { desktop: url, desktopBlob: blob, removeDesktop: false, fx: 50, fy: 50 });
        const accent = suggestAccent(img);
        if (accent) {
          suggested.dataset.accent = accent;
          suggested.querySelector(".appearance-swatch-chip").style.background = accent;
          suggested.setAttribute("aria-label", `Accent from picture, ${accent}`);
          suggested.hidden = false;
        }
      } else {
        Object.assign(state, { phone: url, phoneBlob: blob, removePhone: false });
      }
      status.textContent = "";
      render();
    } catch (error) {
      status.textContent = error.message;
    }
  };
  $("appearance-desktop").addEventListener("change", pick("desktop"));
  $("appearance-phone").addEventListener("change", pick("phone"));

  $("appearance-desktop-remove").addEventListener("click", () => {
    Object.assign(state, { desktop: "", desktopBlob: null, removeDesktop: true });
    render();
  });
  $("appearance-phone-remove").addEventListener("click", () => {
    Object.assign(state, { phone: "", phoneBlob: null, removePhone: true });
    render();
  });

  focusBox.addEventListener("click", (event) => {
    if (!state.desktop || event.detail === 0) return; // keyboard "clicks" have detail 0
    const rect = focusBox.getBoundingClientRect();
    state.fx = Math.round(Math.min(100, Math.max(0, ((event.clientX - rect.left) / rect.width) * 100)));
    state.fy = Math.round(Math.min(100, Math.max(0, ((event.clientY - rect.top) / rect.height) * 100)));
    render();
  });
  focusBox.addEventListener("keydown", (event) => {
    const step = { ArrowLeft: [-5, 0], ArrowRight: [5, 0], ArrowUp: [0, -5], ArrowDown: [0, 5] }[event.key];
    if (!step || !state.desktop) return;
    event.preventDefault();
    state.fx = Math.min(100, Math.max(0, state.fx + step[0]));
    state.fy = Math.min(100, Math.max(0, state.fy + step[1]));
    render();
  });

  dim.addEventListener("input", () => {
    state.dim = Number(dim.value);
    render();
  });
  blur.addEventListener("input", () => {
    state.blur = Number(blur.value);
    render();
  });
  form.querySelectorAll(".appearance-swatch[data-accent], #appearance-suggested").forEach((swatch) => {
    swatch.addEventListener("click", () => {
      if (!swatch.dataset.accent) return;
      state.accent = swatch.dataset.accent.toUpperCase();
      render();
    });
  });
  custom.addEventListener("input", () => {
    state.accent = custom.value.toUpperCase();
    render();
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const data = new FormData();
    data.append("dim", String(state.dim));
    data.append("blur", String(state.blur));
    data.append("focus_x", String(state.fx));
    data.append("focus_y", String(state.fy));
    data.append("accent", state.accent);
    if (state.desktopBlob) data.append("desktop", state.desktopBlob, "background.jpg");
    else if (state.removeDesktop) data.append("remove_desktop", "1");
    if (state.phoneBlob) data.append("phone", state.phoneBlob, "background-phone.jpg");
    else if (state.removePhone) data.append("remove_phone", "1");

    status.textContent = "Saving…";
    $("appearance-save").disabled = true;
    try {
      const token = document.querySelector('meta[name="csrf-token"]').getAttribute("content");
      const response = await fetch(form.dataset.url, {
        method: "POST",
        headers: { Accept: "application/json", "X-CSRF-TOKEN": token },
        credentials: "same-origin",
        body: data,
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok) {
        const first = result.errors ? Object.values(result.errors)[0][0] : null;
        throw new Error(first || result.message || `The server answered ${response.status}.`);
      }
      Object.assign(saved, {
        desktop: result.desktop || "",
        phone: result.phone || "",
        accent: result.accent,
        dim: state.dim,
        blur: state.blur,
        fx: state.fx,
        fy: state.fy,
      });
      state = { ...saved };
      render();
      status.textContent = "";
      close(false);
    } catch (error) {
      status.textContent = `Not saved: ${error.message}`;
    } finally {
      $("appearance-save").disabled = false;
    }
  });
}
