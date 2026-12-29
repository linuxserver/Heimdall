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
    t,
    `<a id="item-export"></a>
    <div id="export-modal" data-error="Try again" data-error-session="Log in">
      <button data-export="json"></button>
    </div>`
  );
  window.fetch = (url, { headers } = {}) => {
    requests.push([url, new Headers(headers).get("Accept")]);
    return answer();
  };
  window.alert = (message) => alerts.push(message);
  window.URL.createObjectURL = (blob) => blob;
  window.HTMLAnchorElement.prototype.click = function click() {
    files.push(this.download);
  };

  window.document.querySelector("[data-export]").click();
  await settle();

  return { files, alerts, requests };
};

test("the item list is saved as a file", async (t) => {
  const { files, alerts, requests } = await exportWith(t, async () =>
    Response.json([{ title: "Plex" }])
  );

  assert.deepEqual(files, ["HeimdallExport.json"]);
  assert.deepEqual(alerts, []);
  // Otherwise an ended session is answered with the login page
  assert.deepEqual(requests, [["api/item", "application/json"]]);
});

test("an empty item list is saved as a file", async (t) => {
  const { files, alerts } = await exportWith(t, async () => Response.json([]));

  assert.deepEqual(files, ["HeimdallExport.json"]);
  assert.deepEqual(alerts, []);
});

Object.entries({
  "an ended session": [
    async () => Response.json({ message: "Unauthenticated." }, { status: 401 }),
    "Log in",
  ],
  "a login page": [async () => new Response("<!doctype html>"), "Try again"],
  "a server error": [
    async () => Response.json([], { status: 500 }),
    "Try again",
  ],
  "an answer that is not a list": [
    async () => Response.json({ error: 1 }),
    "Try again",
  ],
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
