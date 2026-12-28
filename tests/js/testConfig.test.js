import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.js";

/** The data the Test button sends with the given override url in the form */
const testWith = async (t, override) => {
  let sent;
  const window = await openPage(
    `<div id="app">
      <div id="create"><input name="url" value="http://main.test"></div>
      <div id="sapconfig">
        <input name="config[override_url]" value="${override}">
        <button id="test_config"></button>
      </div>
    </div>`,
    (page) => Object.assign(page, { alert() {} })
  );
  t.after(() => window.close());

  const { $ } = window;
  $.post = (url, { data }) => {
    sent = data;
    return $.Deferred().resolve("").promise();
  };
  window.document.querySelector("#test_config").click();
  return sent;
};

// The server trims every value it gets, so to a save these are no override
["", " ", "   "].forEach((override) => {
  test(`the url is tested when the override is "${override}"`, async (t) => {
    const { url } = await testWith(t, override);

    assert.equal(url, "http://main.test");
  });
});

test("an override is tested instead of the url", async (t) => {
  const { url } = await testWith(t, " http://override.test ");

  assert.equal(url, "http://override.test");
});
