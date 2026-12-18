// On the search provider settings page, show the extra fields a provider
// needs (the SearXNG URL) only while that provider is chosen.
const providerExtras = document.querySelectorAll(
  ".provider-extra[data-provider]"
);

if (providerExtras.length) {
  const select = document.querySelector("select[name=value]");

  const sync = () => {
    providerExtras.forEach((extra) => {
      const active = select.value === extra.dataset.provider;
      extra.toggleAttribute("hidden", !active);
      extra.querySelectorAll("input").forEach((input) => {
        input.toggleAttribute("required", active);
      });
      if (active) {
        const input = extra.querySelector("input");
        if (input && !input.value) input.focus();
      }
    });
  };

  select.addEventListener("change", sync);
}
