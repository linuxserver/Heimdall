import assert from "node:assert/strict";
import { test } from "node:test";
import { setImmediate as settle } from "node:timers/promises";
import { JSDOM } from "jsdom";

let pages = 0;

/**
 * Open a page with one tile, whose live stats get the given answers in turn,
 * the last one over and over.
 */
const openTile = async (t, ...answers) => {
  const { window } = new JSDOM(
    '<div class="livestats-container" data-id="3" data-dataonly="0"></div>'
  );
  const requests = [];
  global.document = window.document;
  t.mock.timers.enable({ apis: ["setTimeout", "setInterval"] });
  t.mock.method(console, "error", () => {});
  t.mock.method(global, "fetch", async (url, { headers } = {}) => {
    requests.push([url, new Headers(headers).get("Accept")]);
    return (answers.length > 1 ? answers.shift() : answers[0])();
  });

  // The module starts when it is imported, so every page needs its own
  pages += 1;
  await import(`../../resources/assets/js/liveStatRefresh.js?page=${pages}`);
  await settle();

  return {
    container: window.document.querySelector("div"),
    requests,
    /** How many seconds pass until the next request, or null after an hour */
    async next() {
      const before = requests.length;
      for (let seconds = 1; seconds <= 3600; seconds += 1) {
        t.mock.timers.tick(1000);
        await settle(); // eslint-disable-line no-await-in-loop
        if (requests.length > before) return seconds;
      }
      return null;
    },
  };
};

const stats = (html) => () => Response.json({ status: "active", html });
const failure = () => new Response("", { status: 502 });
const ended = () => new Response("{}", { status: 401 });

/** Allow for the queue, which starts one request a second */
const assertAbout = (actual, expected) =>
  assert.ok(
    actual >= expected && actual <= expected + 1,
    `${actual} instead of ${expected} seconds`
  );

test("live stats are asked for as JSON, and no more once the session has ended", async (t) => {
  const tile = await openTile(t, ended);

  // Otherwise a visitor who has to log in is redirected, and this address
  // becomes the page to return to afterwards.
  assert.deepEqual(tile.requests, [["get_stats/3", "application/json"]]);
  assert.equal(await tile.next(), null);
});

test("live stats are refreshed until the session has ended", async (t) => {
  const tile = await openTile(t, stats("1"), stats("2"), ended);
  assert.equal(tile.container.innerHTML, "1");

  assertAbout(await tile.next(), 5);
  assert.equal(tile.container.innerHTML, "2");

  assertAbout(await tile.next(), 5);
  assert.equal(await tile.next(), null);
});

Object.entries({
  "a server error": failure,
  "a lost connection": () => {
    throw new TypeError("Failed to fetch");
  },
  "an answer that is not JSON": () => new Response("<html>"),
}).forEach(([description, answer]) => {
  test(`${description} does not stop the live stats`, async (t) => {
    const tile = await openTile(t, stats("1"), answer, stats("2"));

    await tile.next();
    assert.equal(tile.container.innerHTML, "1");

    assertAbout(await tile.next(), 30);
    assert.equal(tile.container.innerHTML, "2");
    assertAbout(await tile.next(), 5);
  });
});

test("live stats that keep failing are asked for less and less often", async (t) => {
  const tile = await openTile(t, failure);

  assertAbout(await tile.next(), 30);
  assertAbout(await tile.next(), 60);
  assertAbout(await tile.next(), 120);
  assertAbout(await tile.next(), 240);
  assertAbout(await tile.next(), 300);
  assertAbout(await tile.next(), 300);
});

test("an answer ends the slower pace", async (t) => {
  const tile = await openTile(t, failure, failure, stats("1"), failure);

  assertAbout(await tile.next(), 30);
  assertAbout(await tile.next(), 60);
  assertAbout(await tile.next(), 5);
  assertAbout(await tile.next(), 30);
});

Object.entries({ shown: stats("1"), failing: failure }).forEach(
  ([state, answer]) => {
    test(`a tile with ${state} live stats asks for no more once it is removed`, async (t) => {
      const tile = await openTile(t, answer);
      await tile.next();
      tile.container.remove();

      assert.equal(await tile.next(), null);
    });
  }
);
