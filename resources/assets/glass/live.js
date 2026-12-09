// heimdall-gusgato: live widgets (weather, internet, calendar).
// Data comes only from GET /widgets/data, which serves what the server-side
// scheduler cached. The browser never talks to Open-Meteo, UniFi or Google.
// Everything from the server is written with textContent, never as HTML.

const POLL_MS = 60 * 1000;

const SETUP = {
  weather: "Set WEATHER_LAT and WEATHER_LON in the stack settings to show the weather.",
  internet: "Set UNIFI_API_KEY in the stack settings to show the internet status.",
  calendar: "Set CALENDAR_ICS_URL in the stack settings to show the shared calendar.",
};

// Small fixed icons (static markup, no server data).
const ICONS = {
  sun: '<circle cx="12" cy="12" r="4.5"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8"/>',
  moon: '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5Z"/>',
  partly: '<path d="M8 3.5v1.5M3.5 8H5M4.8 4.8l1 1M12.2 4.8l-1 1"/><path d="M5.6 10.4A3.5 3.5 0 1 1 11.5 7"/><path d="M8 20h9.5a4 4 0 0 0 .4-8 5.5 5.5 0 0 0-10.6 1.6A3.2 3.2 0 0 0 8 20Z"/>',
  cloud: '<path d="M7 19h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 19Z"/>',
  fog: '<path d="M7 14h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 14Z"/><path d="M4 18h16M6 21h12"/>',
  rain: '<path d="M7 15h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 15Z"/><path d="M8 18l-1 3M12 18l-1 3M16 18l-1 3"/>',
  snow: '<path d="M7 15h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 15Z"/><path d="M8 19h.01M12 21h.01M16 19h.01M10 22h.01M14 22h.01"/>',
  storm: '<path d="M7 15h10.5a4.5 4.5 0 0 0 .5-9 6 6 0 0 0-11.6 1.8A3.6 3.6 0 0 0 7 15Z"/><path d="m12.5 15-2 4h3l-2 4"/>',
};

function iconFor(code, isDay = true) {
  if (code === 0 || code === 1) return isDay ? "sun" : "moon";
  if (code === 2) return "partly";
  if (code === 3) return "cloud";
  if (code === 45 || code === 48) return "fog";
  if ((code >= 71 && code <= 77) || code === 85 || code === 86) return "snow";
  if (code >= 95) return "storm";
  if (code >= 51) return "rain";
  return "cloud";
}

function icon(name, size = 20) {
  const span = document.createElement("span");
  span.className = `live-icon live-icon-${name}`;
  span.setAttribute("aria-hidden", "true");
  span.innerHTML = `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${ICONS[name] || ICONS.cloud}</svg>`;
  return span;
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined && text !== null) node.textContent = String(text);
  return node;
}

function note(text, className = "live-note") {
  return el("p", className, text);
}

function ago(iso, now = Date.now()) {
  if (!iso) return "";
  const seconds = Math.max(0, Math.round((now - Date.parse(iso)) / 1000));
  if (seconds < 90) return "just now";
  const minutes = Math.round(seconds / 60);
  if (minutes < 90) return `${minutes} min ago`;
  const hours = Math.round(minutes / 60);
  if (hours < 36) return `${hours} h ago`;
  return `${Math.round(hours / 24)} d ago`;
}

function duration(seconds) {
  if (seconds === null || seconds === undefined) return "";
  if (seconds < 3600) return `${Math.max(1, Math.round(seconds / 60))} min`;
  if (seconds < 172800) return `${Math.round(seconds / 3600)} h`;
  return `${Math.round(seconds / 86400)} days`;
}

function dayName(date, index) {
  if (index === 0) return "Today";
  if (index === 1) return "Tomorrow";
  // date is YYYY-MM-DD in the dashboard's time zone; read it as a plain date.
  const [y, m, d] = date.split("-").map(Number);
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { weekday: "short", month: "short", day: "numeric" });
}

function shortDay(date, index) {
  if (index === 0) return "Today";
  const [y, m, d] = date.split("-").map(Number);
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { weekday: "short" });
}

function row(label, value, className = "") {
  const r = el("div", `live-row ${className}`.trim());
  r.append(el("dt", "", label), el("dd", "", value));
  return r;
}

// --- renderers: each returns a DocumentFragment for [data-live-body] ---

function weather(data) {
  const f = document.createDocumentFragment();
  const now = data.now || {};
  const today = (data.days || [])[0] || {};
  const units = data.units || { temp: "°F", wind: "mph" };

  const top = el("div", "weather-now");
  top.append(icon(iconFor(now.code, now.is_day), 40));
  const temp = el("p", "weather-temp", now.temp !== null && now.temp !== undefined ? `${now.temp}°` : "–");
  const desc = el("div", "weather-desc");
  desc.append(el("p", "weather-label", now.label || ""));
  const bits = [];
  if (today.hi !== null && today.hi !== undefined) bits.push(`H ${today.hi}° · L ${today.lo}°`);
  if (now.feels !== null && now.feels !== undefined) bits.push(`Feels ${now.feels}°`);
  desc.append(el("p", "weather-sub", bits.join(" · ")));
  top.append(temp, desc);
  f.append(top);

  const facts = [];
  if (today.rain !== null && today.rain !== undefined) facts.push(`Rain ${today.rain}%`);
  if (now.wind !== null && now.wind !== undefined) facts.push(`Wind ${now.wind} ${units.wind}`);
  if (now.humidity !== null && now.humidity !== undefined) facts.push(`Humidity ${now.humidity}%`);
  if (data.sunset) facts.push(`Sunset ${data.sunset}`);
  if (facts.length) f.append(el("p", "weather-facts", facts.join(" · ")));

  const strip = el("ol", "weather-days");
  (data.days || []).forEach((day, i) => {
    const li = el("li", "weather-day");
    li.setAttribute("aria-label", `${dayName(day.date, i)}: ${day.label}, high ${day.hi}, low ${day.lo}, rain ${day.rain}%`);
    li.append(el("span", "weather-day-name", shortDay(day.date, i)), icon(iconFor(day.code), 22),
      el("span", "weather-day-hi", day.hi !== null ? `${day.hi}°` : "–"),
      el("span", "weather-day-lo", day.lo !== null ? `${day.lo}°` : "–"));
    if (day.rain) li.append(el("span", "weather-day-rain", `${day.rain}%`));
    strip.append(li);
  });
  f.append(strip);
  return f;
}

function internet(data, nowMs) {
  const f = document.createDocumentFragment();
  const up = data.status === "up";

  const top = el("div", `net-status ${up ? "is-up" : "is-down"}`);
  top.append(el("span", "net-dot"));
  const text = el("div", "");
  text.append(el("p", "net-state", up ? "Online" : "Offline"));
  const sub = [];
  if (data.isp) sub.push(data.isp);
  if (up && data.up_seconds) sub.push(`up ${duration(data.up_seconds)}`);
  text.append(el("p", "net-sub", sub.join(" · ")));
  top.append(text);
  f.append(top);

  const dl = el("dl", "live-rows");
  if (data.latency_ms !== null && data.latency_ms !== undefined) dl.append(row("Latency", `${data.latency_ms} ms`));
  if (data.speedtest) {
    const s = data.speedtest;
    const speeds = `↓ ${s.down_mbps ?? "–"}  ↑ ${s.up_mbps ?? "–"} Mbps`;
    dl.append(row("Last speed test", speeds));
    dl.append(row("", ago(s.at, nowMs), "live-row-sub"));
  }
  const outages = data.outages || [];
  const minutes = outages.reduce((sum, o) => {
    const end = o.end ? Date.parse(o.end) : nowMs;
    return sum + Math.max(1, Math.round((end - Date.parse(o.start)) / 60000));
  }, 0);
  dl.append(row("Outages, 24 h", outages.length ? `${outages.length} · ${minutes} min` : "None seen", outages.length ? "is-warn" : ""));
  if (data.availability !== null && data.availability !== undefined) dl.append(row("Availability", `${data.availability}%`));
  if (data.drops) dl.append(row("Drops (UniFi)", data.drops));
  f.append(dl);
  return f;
}

function calendar(data) {
  const f = document.createDocumentFragment();
  const days = data.days || [];
  const list = el("ol", "cal-days");
  let any = false;
  days.forEach((day, i) => {
    if (!day.events.length && i !== 0) return;
    const li = el("li", "cal-day");
    li.append(el("h3", "cal-day-name", dayName(day.date, i)));
    if (!day.events.length) {
      li.append(note("Nothing today", "cal-empty"));
    } else {
      const ul = el("ul", "cal-events");
      day.events.forEach((event) => {
        const e = el("li", `cal-event${event.all_day ? " is-all-day" : ""}`);
        e.append(el("span", "cal-time", event.all_day ? "All day" : event.time), el("span", "cal-title", event.title));
        ul.append(e);
      });
      li.append(ul);
      any = true;
    }
    list.append(li);
  });
  f.append(list);
  if (!any && days.length > 1) f.append(note(`Nothing else in the next ${days.length} days.`));
  return f;
}

const RENDER = { weather, internet, calendar };

export default function initLive() {
  const page = document.getElementById("glass");
  if (!page) return;
  let latest = null;

  try {
    latest = JSON.parse(document.getElementById("live-data")?.textContent || "null");
  } catch {
    latest = null;
  }

  function draw() {
    if (!latest) return;
    const nowMs = Date.now();
    document.querySelectorAll("[data-live]").forEach((widget) => {
      const type = widget.dataset.live;
      const feed = latest.feeds?.[type];
      const body = widget.querySelector("[data-live-body]");
      const meta = widget.querySelector("[data-live-meta]");
      if (!body || !feed || !RENDER[type]) return;

      body.replaceChildren();
      meta.textContent = "";
      widget.classList.remove("is-stale", "is-error");

      if (!feed.configured) {
        body.append(note(SETUP[type]));
        return;
      }
      if (!feed.data) {
        body.append(note(feed.error || "Waiting for the first update…", feed.error ? "live-note is-error" : "live-note"));
        if (feed.error) widget.classList.add("is-error");
        return;
      }

      body.append(RENDER[type](feed.data, nowMs));
      const age = feed.fetched_at ? (nowMs - Date.parse(feed.fetched_at)) / 1000 : Infinity;
      const stale = age > feed.stale_after;
      meta.textContent = feed.fetched_at ? `Updated ${ago(feed.fetched_at, nowMs)}` : "";
      if (stale || feed.error) {
        widget.classList.add("is-stale");
        if (feed.error) body.append(note(feed.error, "live-note is-error"));
      }
    });
  }

  async function poll() {
    if (document.visibilityState === "hidden" || !page.dataset.liveUrl) return;
    try {
      const response = await fetch(page.dataset.liveUrl, { headers: { Accept: "application/json" }, credentials: "same-origin" });
      if (response.ok) latest = await response.json();
    } catch {
      // Keep showing what we have; the "Updated … ago" line tells the age.
    }
    draw();
  }

  draw();
  setInterval(poll, POLL_MS);
  document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible") poll();
  });
  document.addEventListener("glass:widget-added", draw);
}
