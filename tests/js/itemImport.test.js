import assert from "node:assert/strict";
import { test } from "node:test";
import { setTimeout as wait } from "node:timers/promises";
import { openPage } from "./page.js";

/**
 * Import one item, which the server answers with the given response.
 *
 * @param {Response} appDetails the answer about the app of the item, if it has one
 * @returns {Promise<Element>} the line about the item in the import status
 */
const importWith = async (t, response, appDetails = null) => {
  const field = (name) => `<p data-field="${name}"></p>`;
  const window = await openPage(
    t,
    `<meta name="csrf-token" content="token">
    <input name="import" type="file">
    <ul class="import-status"></ul>
    <div id="import-modal">
      ${"loading counts note error name kind items icons icons-row"
        .split(" ")
        .map(field)
        .join("")}
      <button data-confirm></button>
    </div>`
  );
  window.fetch = async (url) => (url === "appload" ? appDetails : response);
  window.console.log = () => {};
  // jsdom has no Blob.arrayBuffer()
  window.Blob.prototype.arrayBuffer = async () => new ArrayBuffer(4);

  const { document } = window;
  const input = document.querySelector("input");
  const item = {
    title: "<b>Plex</b>",
    url: "https://plex.test",
    appid: appDetails && "plex",
  };
  Object.defineProperty(input, "files", {
    value: [new window.File([JSON.stringify([item])], "export.json")],
  });
  input.dispatchEvent(new window.Event("change"));

  const button = document.querySelector("[data-confirm]");
  while (button.disabled) await wait(5); // eslint-disable-line no-await-in-loop
  button.click();
  while (!document.querySelector("li")) await wait(5); // eslint-disable-line no-await-in-loop

  return document.querySelector("li");
};

const text = (line) => line.textContent.trim().replace(/\s+/g, " ");

test("an item that is stored is listed as imported", async (t) => {
  const line = await importWith(t, new Response('{"status":"OK"}'));

  assert.equal(line.className, "success");
  assert.equal(text(line), "Imported: <b>Plex</b>");
});

test("an item that is refused is listed with every reason, as text", async (t) => {
  const line = await importWith(
    t,
    Response.json(
      {
        message: "The url field is required. (and 1 more error)",
        errors: {
          url: ["The url field is required."],
          file: ["Icon <i>must</i> be an image."],
        },
      },
      { status: 422 }
    )
  );

  assert.equal(line.className, "fail");
  assert.equal(
    text(line),
    "Failed: <b>Plex</b> - The url field is required. Icon <i>must</i> be an image."
  );
  assert.equal(line.querySelector("b, i:not(.fas)"), null);
});

Object.entries({
  "a server error": () =>
    Response.json({ message: "Server Error" }, { status: 500 }),
  "a refusal that is not JSON": () => new Response("<html>", { status: 422 }),
  "a refusal without reasons": () => Response.json({}, { status: 422 }),
}).forEach(([description, response]) => {
  test(`${description} is listed as a failure`, async (t) => {
    const line = await importWith(t, response());

    assert.equal(line.className, "fail");
    assert.equal(
      text(line),
      "Failed: <b>Plex</b> - Failed to create item: <b>Plex</b>"
    );
  });
});

Object.entries({
  "and refused": [
    () => Response.json({ errors: { url: ["No url."] } }, { status: 422 }),
    "Failed to find app id: plex No url.",
  ],
  "and fails": [
    () => Response.json({}, { status: 500 }),
    "Failed to find app id: plex",
  ],
}).forEach(([description, [response, reasons]]) => {
  test(`an item whose app is missing ${description} is listed with why`, async (t) => {
    const appDetails = Response.json({}, { status: 404 });
    const line = await importWith(t, response(), appDetails);

    assert.equal(line.className, "fail");
    assert.equal(text(line), `Failed: <b>Plex</b> - ${reasons}`);
  });
});
