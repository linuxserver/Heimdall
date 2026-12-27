import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { after, beforeEach, test } from "node:test";
import { JSDOM } from "jsdom";
import {
  setAppImage,
  showIconOptions,
  // Node needs the extension
  // eslint-disable-next-line import/extensions
} from "../../resources/assets/js/itemIcons.js";

const { window } = new JSDOM("", { runScripts: "outside-only" });
const { document } = window;

// The jQuery the pages load
window.eval(readFileSync("public/js/jquery.min.js", "utf8"));
global.$ = window.$;

after(() => window.close());

// The parts of items/form.blade.php and items/preview.blade.php these use
beforeEach(() => {
  document.body.innerHTML = `
    <div id="tile-preview"><img class="app-icon" src="/old.png"></div>
    <form>
      <div id="appimage"><img src="/old.png"><input type="hidden" name="icon" value="old.png"></div>
      <div id="websiteiconoptions"></div>
    </form>`;
});

/**
 * Every element inside the one matching the selector, with all its attributes.
 */
const contents = (selector) =>
  [...document.querySelectorAll(`${selector} *`)].map((element) => [
    element.localName,
    Object.fromEntries(
      [...element.attributes].map(({ name, value }) => [name, value])
    ),
  ]);

const addresses = {
  "an ordinary address": "https://example.com/img/icon.png",
  "an address with single quotes":
    "https://example.com/icon.png' data-extra='1",
  "an address with double quotes":
    'https://example.com/icon.png" data-extra="1',
  "an address with angle brackets":
    "https://example.com/icon.png'\"><b>icon.png",
  "an address with ampersands":
    "https://example.com/icon.png?a=1&b=2&amp;c=3&quot;",
};

Object.entries(addresses).forEach(([description, address]) => {
  test(`setAppImage() previews and saves ${description} unchanged`, () => {
    setAppImage(address);

    assert.deepEqual(contents("#appimage"), [
      ["img", { src: address }],
      ["input", { type: "hidden", name: "icon", value: address }],
    ]);
    assert.deepEqual(contents("#tile-preview"), [
      ["img", { class: "app-icon", src: address }],
    ]);
    assert.deepEqual(
      [...new window.FormData(document.querySelector("form"))],
      [["icon", address]]
    );
  });

  test(`showIconOptions() lists ${description} unchanged`, () => {
    showIconOptions([address]);

    assert.deepEqual(contents("#websiteiconoptions .results"), [
      ["div", { class: "iconbutton" }],
      ["img", { class: "selecticon", src: address }],
      ["span", { class: "icon-name" }],
    ]);
    assert.equal(
      document.querySelector(".icon-name").textContent,
      address.split("/").pop()
    );
  });
});

test("showIconOptions() shows the file name label as text", () => {
  showIconOptions(["https://example.com/img/<b>icon.png"]);

  const label = document.querySelector(".icon-name");
  assert.equal(label.textContent, "<b>icon.png");
  assert.equal(label.childElementCount, 0);
});

test("showIconOptions() replaces the previous list", () => {
  showIconOptions(["https://example.com/a.png"]);
  showIconOptions(["https://example.com/b.png", "https://example.com/c.png"]);

  assert.deepEqual(
    [...document.querySelectorAll(".icon-name")].map((el) => el.textContent),
    ["b.png", "c.png"]
  );
  assert.equal(document.querySelectorAll(".selectclose").length, 1);
});
