import assert from "node:assert/strict";
import { test } from "node:test";
import { setImmediate as settle } from "node:timers/promises";
import { openPage } from "./page.js";

/**
 * Click "Data only" with the given answer from the server.
 *
 * @param {function(): Promise<Response>} answer
 */
const exportWith = async (t, answer) => {
  const files = [];
  const alerts = [];
  const requests = [];
  const window = await openPage(
    `<a id="item-export"></a>
    <div id="export-modal" data-error="Try again" data-error-session="Log in">
      <button data-export="json"></button>
    </div>`,
    (page) => {
      Object.assign(page, {
        fetch: (url, { headers } = {}) => {
          requests.push([url, new Headers(headers).get("Accept")]);
          return answer();
        },
        alert: (message) => alerts.push(message),
      });
      Object.assign(page.URL, { createObjectURL: (blob) => blob });
      Object.assign(page.HTMLAnchorElement.prototype, {
        click() {
          files.push(this.download);
        },
      });
    }
  );
  t.after(() => window.close());

  window.document.querySelector("[data-export]").click();
  await settle();

  return { files, alerts, requests };
};

const json = (data, status = 200) =>
  new Response(JSON.stringify(data), { status });

test("the item list is saved as a file", async (t) => {
  const { files, alerts, requests } = await exportWith(t, async () =>
    json([{ title: "Plex" }])
  );

  assert.deepEqual(files, ["HeimdallExport.json"]);
  assert.deepEqual(alerts, []);
  // Otherwise an ended session is answered with the login page
  assert.deepEqual(requests, [["api/item", "application/json"]]);
});

test("an empty item list is saved as a file", async (t) => {
  const { files, alerts } = await exportWith(t, async () => json([]));

  assert.deepEqual(files, ["HeimdallExport.json"]);
  assert.deepEqual(alerts, []);
});

Object.entries({
  "an ended session": [
    async () => json({ message: "Unauthenticated." }, 401),
    "Log in",
  ],
  "a login page": [async () => new Response("<!doctype html>"), "Try again"],
  "a server error": [async () => json([], 500), "Try again"],
  "an answer that is not a list": [async () => json({ error: 1 }), "Try again"],
  "a lost connection": [
    async () => {
      throw new TypeError("Failed to fetch");
    },
    "Try again",
  ],
}).forEach(([description, [answer, message]]) => {
  test(`${description} saves no file and says what to do`, async (t) => {
    const { files, alerts } = await exportWith(t, answer);

    assert.deepEqual(files, []);
    assert.deepEqual(alerts, [message]);
  });
});
