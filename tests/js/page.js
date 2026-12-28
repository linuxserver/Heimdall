import { readFileSync } from "node:fs";
import { JSDOM } from "jsdom";

// The scripts of a page, as the last `npm run dev` built them.
const manifest = JSON.parse(readFileSync("public/build/manifest.json"));

const built = (source) =>
  readFileSync(`public/build/${manifest[source].file}`, "utf8");

export const jquery = built("node_modules/jquery/dist/jquery.min.js");
export const select2 = built("node_modules/select2/dist/js/select2.min.js");

// A module, so it runs after the inline scripts and keeps its own scope
export const bundle = `(() => {${built("resources/assets/js/index.js")}\n})()`;

/**
 * Open a page with the given body and run jQuery and the bundle on it.
 *
 * @param {string} body
 * @param {function(Window): void} prepare called before any script runs
 * @returns {Promise<Window>} once jQuery's ready callbacks have run
 */
export const openPage = async (body, prepare = () => {}) => {
  const { window } = new JSDOM(`<base href="https://heimdall.test/">${body}`, {
    url: "https://heimdall.test/",
    runScripts: "outside-only",
  });
  prepare(window);
  window.eval(jquery);
  window.eval(bundle);
  // The way app.js waits, so this comes after it
  await new Promise((resolve) => {
    window.$.when(window.$.ready).then(resolve);
  });
  return window;
};
