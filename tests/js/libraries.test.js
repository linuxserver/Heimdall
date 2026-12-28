import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { after, test } from "node:test";
import { JSDOM } from "jsdom";
import { jquery, select2 } from "./page.js";

const { packages } = JSON.parse(readFileSync("package-lock.json"));
const locked = (name) => packages[`node_modules/${name}`].version;

const { window } = new JSDOM(
  '<select class="tags" multiple><option selected>Media</option></select>',
  { runScripts: "outside-only" }
);

after(() => window.close());

test("the pages get the jQuery and Select2 of the package lock", () => {
  window.eval(jquery);
  window.eval(select2);

  assert.equal(window.$.fn.jquery, locked("jquery"));
  assert.match(select2, new RegExp(`^/\\*! Select2 ${locked("select2")} `));
});

test("Select2 works on the jQuery of the page", () => {
  window.$(".tags").select2();

  assert.equal(
    window.document.querySelector(".select2-selection__choice").title,
    "Media"
  );
});
