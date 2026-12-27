import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { after, before, test } from "node:test";
import { JSDOM } from "jsdom";

// Runs the item form's own script with the built bundle (`npm run dev`), as the
// page does: that script reaches the bundle's functions through window.
const { window } = new JSDOM(
  `<base href="https://heimdall.test/">
  <div id="tile-preview"><img class="app-icon" src="/old.png"></div>
  <input id="appname"><input id="appurl"><input class="color-picker">
  <select id="apptype"><option value="app">App</option></select>
  <button id="optdetails-button"></button>
  <div id="searchwebsite">
    <input id="website" value="https://example.com/"><button class="btn"></button>
  </div>
  <div id="websiteiconoptions"></div>
  <div id="appimage"></div>`,
  { url: "https://heimdall.test/items/create", runScripts: "outside-only" }
);
const { document } = window;

const formScript = () => {
  const blade = readFileSync("resources/views/items/scripts.blade.php", "utf8");
  return blade
    .slice(blade.indexOf("<script>") + 8, blade.lastIndexOf("</script>"))
    .replace(/@json\(.*\);/g, "[];")
    .replace(/\{\{ route\('(\w+)'\) \}\}/g, "/$1");
};

const builtBundle = () => {
  const manifest = JSON.parse(readFileSync("public/build/manifest.json"));
  const { file } = manifest["resources/assets/js/index.js"];
  return `(() => {${readFileSync(`public/build/${file}`, "utf8")}\n})()`;
};

const address = "https://example.com/icon.png'data-extra='1";

// The page the next website lookup finds
let page;

before(async () => {
  window.eval(readFileSync("public/js/jquery.min.js", "utf8"));
  const { $ } = window;
  $.fn.select2 = () => {};
  $.get = (url, ...args) => {
    if (url.includes("items/websitelookup/")) {
      args.at(-1)(page);
    }
  };
  $.post = (url, data, callback) => {
    callback({ iconview: address });
    return { fail() {} };
  };
  window.console.log = () => {};

  // The bundle is a module, so the page runs it after the inline script and
  // before jQuery's ready callbacks.
  window.eval(formScript());
  window.eval(builtBundle());
  window.Huebee = function Huebee() {
    this.on = () => {};
    this.setColor = () => {};
  };
  await new Promise((resolve) => {
    $(resolve);
  });
});

after(() => window.close());

const attributes = (selector) =>
  [...document.querySelectorAll(selector)].map((element) =>
    Object.fromEntries(
      [...element.attributes].map(({ name, value }) => [name, value])
    )
  );

const assertIconSet = () => {
  assert.deepEqual(attributes("#appimage *"), [
    { src: address },
    { type: "hidden", name: "icon", value: address },
  ]);
  assert.deepEqual(attributes("#tile-preview *"), [
    { class: "app-icon", src: address },
  ]);
};

const search = (html) => {
  page = html;
  window.$("#appname, #appurl").val("");
  window.$("#websiteiconoptions").empty();
  window.$("#searchwebsite button").trigger("click");
};

const listedIcons = () =>
  attributes("#websiteiconoptions .selecticon").map(({ src }) => src);

test("an icon found on a website is listed and picked unchanged", () => {
  search(`<title>Example</title><link rel="icon" href="${address}">`);

  assert.deepEqual(attributes("#websiteiconoptions .results *"), [
    { class: "iconbutton" },
    { class: "selecticon", src: address },
    { class: "icon-name" },
  ]);

  window.$("#websiteiconoptions .iconbutton").trigger("click");
  assertIconSet();
});

test("the title of a website becomes the name", () => {
  search("<title>Example</title>");

  assert.equal(document.querySelector("#appname").value, "Example");
});

test("a website without a title has its icons listed and no name", () => {
  search(`<link rel="icon" href="https://example.com/icon.png">`);

  assert.deepEqual(listedIcons(), ["https://example.com/icon.png"]);
  assert.equal(document.querySelector("#appname").value, "");
});

test("the icon of a chosen app type is set unchanged", () => {
  window.$("#appimage").empty();
  window.$("#tile-preview .app-icon").attr("src", "/old.png");

  window.$("#apptype").trigger("change");
  assertIconSet();
});
