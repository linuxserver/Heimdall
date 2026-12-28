import assert from "node:assert/strict";
import { test } from "node:test";
import { openPage } from "./page.js";

test("messages fade, except one that has to be dismissed", async (t) => {
  const later = [];
  const window = await openPage(
    `<div class="message-container" id="success">Saved</div>
    <div class="message-container" id="question" data-stays>
      Enter the password again <button class="message-close"></button>
    </div>`,
    (page) => {
      const { setTimeout } = page;
      Object.assign(page, {
        setTimeout: (callback, delay) =>
          delay > 1000 ? later.push(callback) : setTimeout(callback, delay),
      });
    }
  );
  t.after(() => window.close());
  const message = (id) => window.document.getElementById(id);

  later.forEach((callback) => callback());
  await window.$(".message-container").promise();
  assert.equal(message("success").style.display, "none");
  assert.equal(message("question").style.display, "");

  window.document.querySelector(".message-close").click();
  assert.equal(message("question"), null);
});
