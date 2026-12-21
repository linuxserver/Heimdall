// Minimal modal used by export and import: open/close, Escape, a click on the
// backdrop or on any [data-close] closes it, and focus returns to the opener.

/**
 * @param {HTMLElement} modal
 * @returns {{open: Function, close: Function, element: HTMLElement}}
 */
export default function createModal(modal) {
  let opener = null;

  const onKeydown = (event) => {
    if (event.key === "Escape") {
      event.stopPropagation();
      // eslint-disable-next-line no-use-before-define
      close();
    }
  };

  function close() {
    modal.toggleAttribute("hidden", true);
    document.removeEventListener("keydown", onKeydown, true);
    if (opener) opener.focus();
  }

  function open() {
    opener = document.activeElement;
    modal.toggleAttribute("hidden", false);
    document.addEventListener("keydown", onKeydown, true);
    const focusTarget =
      modal.querySelector("[data-autofocus]:not([disabled])") ||
      modal.querySelector("button:not([disabled])");
    if (focusTarget) focusTarget.focus();
  }

  modal.addEventListener("click", (event) => {
    if (event.target === modal || event.target.closest("[data-close]")) {
      close();
    }
  });

  return { open, close, element: modal };
}
