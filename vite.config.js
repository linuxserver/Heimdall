import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";

export default defineConfig(({ mode }) => ({
  plugins: [
    laravel({
      input: ["resources/assets/sass/app.scss", "resources/assets/js/index.js"],
      // Copied to public/build as they are. The pages load them with a plain
      // script tag (Vite::asset), as inline scripts use $ before the bundle runs.
      assets: [
        "node_modules/jquery/dist/jquery.min.js",
        "node_modules/select2/dist/js/select2.min.js",
      ],
    }),
  ],
  build: {
    // laravel-mix ran Babel over the bundle. The module script tag already
    // needs an ES2015 browser, so lower syntax (e.g. object spread) to that
    // rather than Vite's much newer default target.
    target: "es2015",
    // `npm run dev` output is committed, so keep it readable
    minify: mode !== "development",
    rolldownOptions: {
      // CSS url()s to public/img are written relative to the built CSS in
      // public/build/assets. Vite leaves them as-is; this hides its warning.
      external: [/^\.\.\/\.\.\/img\//],
    },
  },
}));
