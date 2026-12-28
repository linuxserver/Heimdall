import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.js";

const pressEnter = async (t, provider) => {
  const opened = [];
  const window = await openPage(
    `<div id="search-container">
      <select name="provider"><option>${provider}</option></select>
      <input name="q">
    </div>
    <div id="sortable">
      <section class="item-container" style="display: none;" data-name="Emby">
        <a href="https://emby.test/"></a>
      </section>
      <section class="item-container" data-name="Plex">
        <a href="https://plex.test/"></a>
      </section>
    </div>`,
    (page) => Object.assign(page, { open: (...args) => opened.push(args) })
  );
  t.after(() => window.close());

  // The page shows every tile when it opens, so search for one
  const input = window.document.querySelector("input");
  window.$(input).val("plex").trigger("input");
  input.dispatchEvent(
    new window.KeyboardEvent("keydown", { key: "Enter", bubbles: true })
  );
  return opened;
};

test("Enter opens the first tile found, as a click on it does", async (t) => {
  // The features stand for the rel attribute of the tile's own link
  assert.deepEqual(await pressEnter(t, "tiles"), [
    ["https://plex.test/", "_blank", "noopener,noreferrer"],
  ]);
});

test("Enter leaves a web search to its form", async (t) => {
  assert.deepEqual(await pressEnter(t, "google"), []);
});
