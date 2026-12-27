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

// The page the next website lookup finds, the address it was found at according
// to the server, and the address each lookup asked for
let page;
let foundAt;
const lookups = [];

before(async () => {
  window.eval(readFileSync("public/js/jquery.min.js", "utf8"));
  const { $ } = window;
  $.fn.select2 = () => {};
  $.get = (url, ...args) => {
    if (url.includes("items/websitelookup/")) {
      lookups.push(url);
      args.at(-1)(page, "success", {
        getResponseHeader: (name) => (name === "X-Lookup-Url" ? foundAt : null),
      });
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

const search = (html, website = "https://example.com/", url = null) => {
  page = html;
  foundAt = url;
  lookups.length = 0;
  window.$("#website").val(website);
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

Object.entries({
  "https://example.com/?q=???": "https://example.com/?q=???",
  "https://例え.jp/パス": "https://xn--r8jz45g.jp/%E3%83%91%E3%82%B9",
}).forEach(([website, asked]) => {
  test(`${website} is looked up as one path segment`, () => {
    search("<title>Example</title>", website);

    assert.equal(lookups.length, 1);
    const [, encoded] = lookups[0].split("items/websitelookup/");
    assert.match(encoded, /^[\w-]+$/);
    assert.equal(Buffer.from(encoded, "base64url").toString(), asked);
    assert.equal(document.querySelector("#appurl").value, website);
  });
});

["", "example.com", "nas:8080", "nas.local:8080/app", "https:e.com"].forEach(
  (website) => {
    test(`"${website}" is not an address, so it is not looked up`, () => {
      search("<title>Example</title>", website);

      assert.deepEqual(lookups, []);
      assert.equal(document.querySelector("#appurl").value, "");
    });
  }
);

const iconLinks = (...hrefs) =>
  hrefs.map((href) => `<link rel="icon" href="${href}">`).join("");

Object.entries({
  "https://e.com": "https://e.com/img/a.png",
  "https://e.com/": "https://e.com/img/a.png",
  "https://e.com/app": "https://e.com/img/a.png",
  "https://e.com/app/": "https://e.com/app/img/a.png",
  "https://e.com/app/index.html": "https://e.com/app/img/a.png",
}).forEach(([website, relative]) => {
  test(`the icons of ${website} are listed by their full address`, () => {
    search(
      iconLinks(
        "http://cdn.e.com/a.png",
        "https://e.com/my%20icon.png",
        "/my icon.png",
        "//cdn.e.com/a.png",
        "/img/a.png",
        "img/a.png",
        "../a.png"
      ),
      website
    );

    assert.deepEqual(listedIcons(), [
      "http://cdn.e.com/a.png",
      "https://e.com/my%20icon.png",
      "https://e.com/my%20icon.png",
      "https://cdn.e.com/a.png",
      "https://e.com/img/a.png",
      relative,
      "https://e.com/a.png",
    ]);
  });
});

test("icons are resolved against the address a redirect ended on", () => {
  search(iconLinks("a.png"), "https://e.com/app", "https://cdn.e.com/app/");

  assert.deepEqual(listedIcons(), ["https://cdn.e.com/app/a.png"]);
  assert.equal(document.querySelector("#appurl").value, "https://e.com/app");
});

test("icons are resolved against the website when the server's address is not one", () => {
  search(iconLinks("a.png"), "https://e.com/app/", "http://[");

  assert.deepEqual(listedIcons(), ["https://e.com/app/a.png"]);
});

test("icons that are not web addresses are left out", () => {
  search(
    iconLinks(
      "data:image/png;base64,AAAA",
      // eslint-disable-next-line no-script-url
      "javascript:alert('http:')",
      "blob:https://e.com/1",
      "http://[",
      "a.png"
    ),
    "https://e.com/"
  );

  assert.deepEqual(listedIcons(), ["https://e.com/a.png"]);
});

test("the icon of a chosen app type is set unchanged", () => {
  window.$("#appimage").empty();
  window.$("#tile-preview .app-icon").attr("src", "/old.png");

  window.$("#apptype").trigger("change");
  assertIconSet();
});
