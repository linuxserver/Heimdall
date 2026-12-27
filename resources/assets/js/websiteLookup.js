// The website search of the item form (resources/views/items/scripts.blade.php).

/**
 * Read the title and the icon links from the source of a web page.
 *
 * @param {string} html
 * @returns {{title: string, iconLinks: string[]}} title is empty when the page
 *   has none; iconLinks are the addresses as the page wrote them
 */
export default function parseWebsite(html) {
  const page = new DOMParser().parseFromString(html, "text/html");

  return {
    title: page.title,
    iconLinks: [...page.querySelectorAll("link[rel][href]")]
      .filter((link) => link.getAttribute("rel").toLowerCase().includes("icon"))
      .map((link) => link.getAttribute("href"))
      .filter((href) => href !== ""),
  };
}
