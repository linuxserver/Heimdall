import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.js";

test("messages fade, except one that has to be dismissed", async (t) => {
  const window = await openPage(
    t,
    `<div class="message-container" id="success">Saved</div>
    <div class="message-container" id="question">
      Enter the password again <button class="message-close"></button>
    </div>`
  );
  const message = (id) => window.document.getElementById(id);
  assert.equal(message("success").style.display, "");

  // Skips the wait and the fading
  window.$(".message-container").finish();
  assert.equal(message("success").style.display, "none");
  assert.equal(message("question").style.display, "");

  window.document.querySelector(".message-close").click();
  assert.equal(message("question"), null);
});
