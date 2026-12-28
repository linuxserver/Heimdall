import { readFileSync } from "node:fs";

// The scripts of a page, as the last `npm run dev` built them.
const manifest = JSON.parse(readFileSync("public/build/manifest.json"));

const built = (source) =>
  readFileSync(`public/build/${manifest[source].file}`, "utf8");

export const jquery = built("node_modules/jquery/dist/jquery.min.js");
export const select2 = built("node_modules/select2/dist/js/select2.min.js");

// A module, so it runs after the inline scripts and keeps its own scope
export const bundle = `(() => {${built("resources/assets/js/index.js")}\n})()`;
