// The website search of the item form (resources/views/items/scripts.blade.php).

/**
 * The full address of what was typed, with everything outside ASCII encoded.
 *
 * @param {string} input
 * @returns {?string} null when it is not an address, e.g. without a scheme
 */
export function parseAddress(input) {
  try {
    return new URL(input).href;
  } catch (error) {
    return null;
  }
}

/**
 * Encode an address from parseAddress() as a single path segment: URL-safe
 * base64, because standard base64 may contain a "/".
 *
 * @param {string} address
 * @returns {string}
 */
export function encodeAddress(address) {
  return btoa(address)
    .replace(/\+/g, "-")
    .replace(/\//g, "_")
    .replace(/=+$/, "");
}

/**
 * Read the title and the icon links from the source of a web page.
 *
 * @param {string} html
 * @returns {{title: string, iconLinks: string[]}} title is empty when the page
 *   has none; iconLinks are the addresses as the page wrote them
 */
export function parseWebsite(html) {
  const page = new DOMParser().parseFromString(html, "text/html");

  return {
    title: page.title,
    iconLinks: [...page.querySelectorAll("link[rel][href]")]
      .filter((link) => link.getAttribute("rel").toLowerCase().includes("icon"))
      .map((link) => link.getAttribute("href"))
      .filter((href) => href !== ""),
  };
}
