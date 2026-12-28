import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.js";

const STARS = "*****";
const NOTE = "Enter it again";

/**
 * The edit form of an item.
 *
 * @param {string} state what the server says about the password, as attributes
 * @param {string} value the password the server filled in
 * @param {string} override the override url the server filled in
 * @param {string} type of the password field
 */
const openForm = async (
  t,
  { state = "", value = "", override = "", type = "password" } = {}
) => {
  const posts = [];
  const window = await openPage(
    t,
    `<div id="app"><form id="itemform" data-item-id="3" ${state}>
      <div id="create"><input name="url" value="http://main.test"></div>
      <div id="sapconfig">
        <input name="config[override_url]" value="${override}">
        <input type="${type}" name="config[password]" class="config-item"
          data-config="password" value="${value}">
        <button id="test_config"></button>
      </div>
    </form></div>`
  );
  window.alert = () => {};

  const { $ } = window;
  $.post = (url, { data }) => {
    posts.push(data);
    return $.Deferred().resolve("").promise();
  };
  const field = window.document.querySelector('[name="config[password]"]');

  return {
    field,
    // What a user who types it leaves in the password field
    type(text) {
      field.value = text;
    },
    /** The data the Test button sends */
    tested() {
      window.document.querySelector("#test_config").click();
      return posts.at(-1);
    },
    /** The password that saving sends */
    saved() {
      const form = window.document.querySelector("form");
      form.addEventListener("submit", (event) => event.preventDefault());
      form.dispatchEvent(new window.Event("submit", { cancelable: true }));
      return new window.FormData(form).get("config[password]");
    },
  };
};

const stored = "data-password-stored";
const refused = `data-password-note="${NOTE}"`;

test("stars stand for a stored password, and leave it as it is", async (t) => {
  const form = await openForm(t, { state: stored });

  assert.equal(form.field.value, STARS);
  assert.equal(form.tested().password, "");
  assert.equal(form.saved(), "");
});

test("stars typed over with the same stars leave the password as it is", async (t) => {
  const form = await openForm(t, { state: stored });
  form.type(STARS);

  assert.equal(form.tested().password, "");
  assert.equal(form.saved(), "");
});

test("a new password replaces the stored one", async (t) => {
  const form = await openForm(t, { state: stored });
  form.type("new");

  assert.equal(form.tested().password, "new");
  assert.equal(form.saved(), "new");
});

test("the field is empty when no password is stored", async (t) => {
  const form = await openForm(t);

  assert.equal(form.field.value, "");
  assert.equal(form.field.nextElementSibling.id, "test_config");
});

test("a new password that comes back after a refused save is kept", async (t) => {
  const form = await openForm(t, {
    state: `${stored} ${refused}`,
    value: "new",
  });

  assert.equal(form.field.value, "new");
  assert.equal(form.field.nextElementSibling.id, "test_config");
  assert.equal(form.saved(), "new");
});

test("a new password that is gone after a refused save is asked for", async (t) => {
  const form = await openForm(t, { state: `${stored} ${refused}` });

  assert.equal(form.field.value, "");
  assert.equal(form.field.nextElementSibling.textContent, NOTE);
  assert.equal(form.saved(), "");
});

test("an app that hides its password field does not ask for the password", async (t) => {
  const form = await openForm(t, { state: refused, type: "hidden" });

  assert.equal(form.field.nextElementSibling.id, "test_config");
});

// The server trims every value it gets, so to a save these are no override
["", " ", "   "].forEach((override) => {
  test(`the url is tested when the override is "${override}"`, async (t) => {
    const form = await openForm(t, { override });

    assert.equal(form.tested().url, "http://main.test");
  });
});

test("an override is tested instead of the url", async (t) => {
  const form = await openForm(t, { override: " http://override.test " });

  assert.equal(form.tested().url, "http://override.test");
});
