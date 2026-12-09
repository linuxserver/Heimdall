// heimdall-gusgato: Glass dashboard behaviour. Snap grid (gridstack), clock,
// app tabs and search, and the edit mode that saves a user's layout.
import "@fontsource-variable/manrope";
import "gridstack/dist/gridstack.min.css";
import { GridStack } from "gridstack";
import initAppearance from "./appearance";
import initLive from "./live";

const page = document.getElementById("glass");
const gridEl = document.getElementById("glass-grid");

if (page && gridEl) {
  const grid = GridStack.init(
    {
      column: 12,
      cellHeight: 72,
      margin: 8,
      float: false,
      animate: true,
      staticGrid: true,
      handle: ".widget-handle",
      resizable: { handles: "se" },
      // Phones get one column in saved order; layouts are edited on wider screens.
      columnOpts: {
        breakpointForWindow: true,
        breakpoints: [{ w: 768, c: 1 }],
        layout: "list",
      },
    },
    gridEl,
  );

  // Clock

  const greetingFor = (hour) => {
    if (hour < 12) return "Good morning";
    if (hour < 18) return "Good afternoon";
    return "Good evening";
  };

  const tickClocks = () => {
    const now = new Date();
    document.querySelectorAll("[data-clock]").forEach((clock) => {
      const time = clock.querySelector("[data-clock-time]");
      const date = clock.querySelector("[data-clock-date]");
      const greeting = clock.querySelector("[data-clock-greeting]");
      if (time) time.textContent = now.toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });
      if (date) date.textContent = now.toLocaleDateString([], { weekday: "long", month: "long", day: "numeric" });
      if (greeting) greeting.textContent = `${greetingFor(now.getHours())}, ${clock.dataset.name}`;
    });
  };
  tickClocks();
  setInterval(tickClocks, 15000);

  // Web fonts change text height; refit the apps widgets once they have loaded.
  const fitAll = () => gridEl.querySelectorAll(".w-apps, [data-type='apps']").forEach((item) => {
    if (item.gridstackNode) grid.resizeToContent(item);
  });
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitAll);
  window.addEventListener("load", fitAll);

  // Tabs and search: both hide tiles, then the apps widget is resized to fit.

  const fitWidget = (item) => {
    if (item && item.gridstackNode) grid.resizeToContent(item);
  };

  const applyTab = (apps, filter) => {
    apps.querySelectorAll(".apps-tab").forEach((tab) => {
      tab.setAttribute("aria-pressed", String(tab.dataset.filter === filter));
    });
    apps.querySelectorAll(".tile-cell").forEach((cell) => {
      cell.hidden = filter !== "all" && !cell.dataset.tags.includes(` ${filter} `);
    });
  };

  gridEl.addEventListener("click", (event) => {
    const tab = event.target.closest(".apps-tab");
    if (!tab) return;
    applyTab(tab.closest(".apps"), tab.dataset.filter);
    fitWidget(tab.closest(".grid-stack-item"));
  });

  const search = document.getElementById("glass-q");
  const visibleTiles = () =>
    [...gridEl.querySelectorAll(".tile-cell")].filter((cell) => !cell.hidden).map((cell) => cell.querySelector(".tile"));

  if (search) {
    search.addEventListener("input", () => {
      const q = search.value.trim().toLowerCase();
      gridEl.querySelectorAll(".apps").forEach((apps) => {
        if (q === "") {
          const pressed = apps.querySelector('.apps-tab[aria-pressed="true"]');
          applyTab(apps, pressed ? pressed.dataset.filter : "all");
        } else {
          apps.querySelectorAll(".tile-cell").forEach((cell) => {
            cell.hidden = !cell.dataset.title.includes(q);
          });
        }
        fitWidget(apps.closest(".grid-stack-item"));
      });
    });

    // Without a web search provider, Enter opens the first matching app.
    search.form.addEventListener("submit", (event) => {
      if (search.form.getAttribute("action")) return;
      event.preventDefault();
      const first = visibleTiles()[0];
      if (first && search.value.trim() !== "") first.click();
    });

    document.addEventListener("keydown", (event) => {
      if (event.key !== "/" || event.metaKey || event.ctrlKey || event.altKey) return;
      const tag = (document.activeElement && document.activeElement.tagName) || "";
      if (["INPUT", "TEXTAREA", "SELECT"].includes(tag) || document.activeElement.isContentEditable) return;
      event.preventDefault();
      search.focus();
    });
  }

  // Edit mode

  const editBtn = document.getElementById("glass-edit");
  const editbar = document.getElementById("glass-editbar");
  const status = document.getElementById("glass-status");
  let dirty = false;

  const closeMenus = () => document.querySelectorAll(".glass-menu[open]").forEach((menu) => menu.removeAttribute("open"));

  const setEditing = (on) => {
    page.classList.toggle("editing", on);
    if (editbar) editbar.hidden = !on;
    if (editBtn) editBtn.hidden = on;
    grid.setStatic(!on);
    if (!on) status.textContent = "";
  };

  grid.on("change added removed", () => {
    dirty = true;
  });

  window.addEventListener("beforeunload", (event) => {
    if (dirty && page.classList.contains("editing")) event.preventDefault();
  });

  if (editBtn && editbar) {
    editBtn.addEventListener("click", () => {
      dirty = false;
      setEditing(true);
      editbar.querySelector("#glass-save").focus();
    });

    document.getElementById("glass-cancel").addEventListener("click", () => {
      dirty = false;
      window.location.reload();
    });

    editbar.querySelectorAll("[data-add]").forEach((button) => {
      button.addEventListener("click", () => {
        const tpl = document.getElementById(button.dataset.add);
        if (!tpl) return;
        const el = tpl.content.firstElementChild.cloneNode(true);
        gridEl.appendChild(el);
        grid.makeWidget(el);
        if (el.dataset.type === "apps") grid.resizeToContent(el);
        document.dispatchEvent(new CustomEvent("glass:widget-added", { detail: el }));
        closeMenus();
        el.scrollIntoView({ behavior: "smooth", block: "nearest" });
        status.textContent = `Added. Drag it into place, then save.`;
      });
    });

    gridEl.addEventListener("click", (event) => {
      const remove = event.target.closest(".widget-remove");
      if (!remove || !page.classList.contains("editing")) return;
      grid.removeWidget(remove.closest(".grid-stack-item"));
      status.textContent = "Removed. Save to keep the change, or Cancel to undo.";
    });

    document.getElementById("glass-save").addEventListener("click", async () => {
      const widgets = grid.getGridItems().map((el) => {
        const node = el.gridstackNode;
        const widget = { type: el.dataset.type, x: node.x, y: node.y, w: node.w, h: node.h, config: {} };
        if (el.dataset.tag) widget.config.tag = el.dataset.tag;
        return widget;
      });

      status.textContent = "Saving…";
      try {
        const token = document.querySelector('meta[name="csrf-token"]').getAttribute("content");
        const response = await fetch(page.dataset.saveUrl, {
          method: "PUT",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": token },
          credentials: "same-origin",
          body: JSON.stringify({ widgets }),
        });
        if (!response.ok) {
          const body = await response.json().catch(() => ({}));
          throw new Error(body.message || `The server answered ${response.status}.`);
        }
        dirty = false;
        setEditing(false);
        editBtn.focus();
      } catch (error) {
        status.textContent = `Not saved: ${error.message}`;
      }
    });
  }

  document.addEventListener("click", (event) => {
    if (!event.target.closest(".glass-menu")) closeMenus();
  });

  initAppearance();
  initLive();
}
