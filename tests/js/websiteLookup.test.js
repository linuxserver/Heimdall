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

test("parseWebsite() lists only the links that are icons", () => {
  const { icons } = parseWebsite(
    `<link rel="stylesheet" href="style.css">
    <link href="no-rel.png">
    <link rel="icon">
    <link rel="icon" href="">
    <link rel="Shortcut ICON" href="a.png">
    <svg><link rel="icon" href="b.png"></link></svg>
    <link rel="apple-touch-icon" href="c.png">`,
    "https://example.com/"
  );

  assert.deepEqual(icons, [
    "https://example.com/a.png",
    "https://example.com/b.png",
    "https://example.com/c.png",
  ]);
});

test("parseWebsite() starts relative icons from the page's base address", () => {
  const iconWith = (base) =>
    parseWebsite(
      `${base}<link rel="icon" href="favicon.ico">`,
      "https://example.com/ui/login"
    ).icons;

  assert.deepEqual(iconWith('<base target="_blank"><base href="/">'), [
    "https://example.com/favicon.ico",
  ]);
  assert.deepEqual(iconWith('<base href="https://cdn.example.com/app/">'), [
    "https://cdn.example.com/app/favicon.ico",
  ]);
  // A browser ignores the first three; the last leaves it without any icon
  [
    '<base href="http://[">',
    '<base href="data:,x">',
    '<base href="javascript:void(0)">',
    '<base href="about:blank">',
  ].forEach((base) => {
    assert.deepEqual(
      iconWith(base),
      ["https://example.com/ui/favicon.ico"],
      base
    );
  });
});
