import assert from "node:assert/strict";
import { after, test } from "node:test";
import { JSDOM } from "jsdom";
import { parseWebsite } from "../../resources/assets/js/websiteLookup.js";

const { window } = new JSDOM();
global.DOMParser = window.DOMParser;

after(() => window.close());

test("parseWebsite() reads the page's title, not that of an inline image", () => {
  const image = "<svg><title>Logo</title></svg>";

  assert.equal(parseWebsite(`<title> A &amp; B </title>`).title, "A & B");
  assert.equal(parseWebsite(`<body>${image}`).title, "");
  assert.equal(parseWebsite("").title, "");
});

test("parseWebsite() lists the addresses of icon links as written", () => {
  const { iconLinks } = parseWebsite(`
    <link rel="stylesheet" href="style.css">
    <link href="no-rel.png">
    <link rel="icon">
    <link rel="icon" href="">
    <link rel="Shortcut ICON" href="/a.png">
    <svg><link rel="icon" href="b%20c.png"></link></svg>
    <link rel="apple-touch-icon" href="//cdn.example.com/d.png">`);

  assert.deepEqual(iconLinks, [
    "/a.png",
    "b%20c.png",
    "//cdn.example.com/d.png",
  ]);
});
