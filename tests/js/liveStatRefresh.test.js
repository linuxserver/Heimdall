import assert from "node:assert/strict";
import { test } from "node:test";
import { JSDOM } from "jsdom";

test("live stats are asked for as JSON", async (t) => {
  const { window } = new JSDOM(
    '<div class="livestats-container" data-id="3" data-dataonly="1"></div>'
  );
  const requests = [];
  global.document = window.document;
  t.mock.method(global, "setInterval", () => {});
  t.mock.method(console, "error", () => {});
  t.mock.method(global, "fetch", async (url, { headers } = {}) => {
    requests.push([url, new Headers(headers).get("Accept")]);
    return new Response("{}", { status: 401 });
  });

  await import("../../resources/assets/js/liveStatRefresh.js");

  // Otherwise a visitor who has to log in is redirected, and this address
  // becomes the page to return to afterwards.
  assert.deepEqual(requests, [["get_stats/3", "application/json"]]);
});
