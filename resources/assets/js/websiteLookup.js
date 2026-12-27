// The website search of the item form (resources/views/items/scripts.blade.php).

/**
 * The full address of an input, with everything outside ASCII encoded.
 *
 * @param {string} input
 * @param {string} [base] address of the page a relative input is on
 * @returns {?string} null when it is not an address, e.g. without a scheme or
 *   a base
 */
export function parseAddress(input, base) {
  try {
    return new URL(input, base).href;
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
 * @param {?string} address from parseAddress()
 * @returns {boolean}
 */
const isWebAddress = (address) => /^https?:/.test(address);

/**
 * Read the title and the icons from the source of a web page.
 *
 * @param {string} html
 * @param {string} pageUrl the address the page was found at
 * @returns {{title: string, icons: string[]}} title is empty when the page has
 *   none; icons are full http(s) addresses
 */
export function parseWebsite(html, pageUrl) {
  const page = new DOMParser().parseFromString(html, "text/html");
  const base = page.querySelector("base[href]");
  const baseUrl = base && parseAddress(base.getAttribute("href"), pageUrl);
  // Icons cannot start from any other base, e.g. a data: one
  const iconsUrl = isWebAddress(baseUrl) ? baseUrl : pageUrl;

  return {
    title: page.title,
    // The href property would resolve against Heimdall's address instead
    icons: [
      ...page.querySelectorAll('link[rel*="icon" i][href]:not([href=""])'),
    ]
      .map((link) => parseAddress(link.getAttribute("href"), iconsUrl))
      .filter(isWebAddress),
  };
}
