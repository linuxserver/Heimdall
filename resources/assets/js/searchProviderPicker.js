// Styled search provider dropdown. The plain <select name="provider"> stays in
// the form (hidden) so submitting, the tile filter and the key bindings keep
// reading it; this menu only drives it, and adds the pin buttons.

const picker = document.querySelector("#search-container .provider-picker");

if (picker) {
  const select = document.querySelector(
    "#search-container select[name=provider]"
  );
  const toggle = picker.querySelector(".provider-toggle");
  const current = picker.querySelector(".provider-current");
  const menu = picker.querySelector(".provider-menu");
  const options = () => [...menu.querySelectorAll("li[role=option]")];

  const isOpen = () => picker.classList.contains("open");

  const open = (focusSelected = false) => {
    picker.classList.add("open");
    toggle.setAttribute("aria-expanded", "true");
    if (focusSelected) {
      const target =
        menu.querySelector("li.selected") ||
        menu.querySelector("li[role=option]");
      if (target) target.focus();
    }
  };

  const close = (focusToggle = false) => {
    picker.classList.remove("open");
    toggle.setAttribute("aria-expanded", "false");
    if (focusToggle) toggle.focus();
  };

  const choose = (li) => {
    const { value } = li.dataset;
    options().forEach((option) => {
      const selected = option === li;
      option.classList.toggle("selected", selected);
      option.setAttribute("aria-selected", selected ? "true" : "false");
    });
    current.textContent = li.querySelector(".provider-name").textContent;

    if (select.value !== value) {
      select.value = value;
      select.dispatchEvent(new Event("change", { bubbles: true }));
    }
  };

  const markPinned = (value) => {
    options().forEach((option) => {
      const pinned = option.dataset.value === value;
      option.classList.toggle("pinned", pinned);
      const pin = option.querySelector(".provider-pin");
      if (pin) pin.setAttribute("aria-pressed", pinned ? "true" : "false");
    });
  };

  const pin = (li) => {
    const url = picker.dataset.pinUrl;
    if (!url) return;

    const body = new FormData();
    body.append("provider", li.dataset.value);
    body.append("tag", picker.dataset.tag || "0");
    body.append("_token", picker.dataset.csrf);

    li.classList.add("pinning");
    fetch(url, {
      method: "POST",
      body,
      headers: { Accept: "application/json" },
    })
      .then((response) => {
        if (!response.ok) throw new Error(`Pin failed: ${response.status}`);
        return response.json();
      })
      .then((data) => {
        markPinned(data.pinned);
        // A new favourite becomes the current choice too
        if (data.pinned === li.dataset.value) choose(li);
      })
      .catch((error) => {
        // eslint-disable-next-line no-console
        console.error(error);
      })
      .finally(() => li.classList.remove("pinning"));
  };

  toggle.addEventListener("click", () => {
    if (isOpen()) close();
    else open();
  });

  toggle.addEventListener("keydown", (event) => {
    if (["ArrowDown", "ArrowUp", "Enter", " "].includes(event.key)) {
      event.preventDefault();
      open(true);
    }
  });

  menu.addEventListener("click", (event) => {
    const li = event.target.closest("li[role=option]");
    if (!li) return;

    if (event.target.closest(".provider-pin")) {
      event.stopPropagation();
      pin(li);
      return;
    }

    choose(li);
    close();
    const input = document.querySelector("#search-container input[name=q]");
    if (input) input.focus();
  });

  menu.addEventListener("keydown", (event) => {
    const items = options();
    const index = items.indexOf(document.activeElement);

    switch (event.key) {
      case "ArrowDown":
        event.preventDefault();
        items[Math.min(index + 1, items.length - 1)].focus();
        break;
      case "ArrowUp":
        event.preventDefault();
        items[Math.max(index - 1, 0)].focus();
        break;
      case "Enter":
      case " ":
        event.preventDefault();
        if (index >= 0) {
          choose(items[index]);
          close(true);
        }
        break;
      case "p":
      case "P":
        if (index >= 0) {
          event.preventDefault();
          pin(items[index]);
        }
        break;
      case "Escape":
        event.preventDefault();
        close(true);
        break;
      case "Tab":
        close();
        break;
      default:
    }
  });

  document.addEventListener("click", (event) => {
    if (isOpen() && !picker.contains(event.target)) close();
  });
}
