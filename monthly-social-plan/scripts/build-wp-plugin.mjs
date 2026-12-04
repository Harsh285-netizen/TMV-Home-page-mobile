// Builds the WordPress plugin: copies the page (app/) into the plugin and
// zips it as dist/finomes-social-plan.zip, ready for
// WordPress → Plugins → Add New → Upload Plugin.
//
// Usage: node scripts/build-wp-plugin.mjs [--out dist]
import fs from "node:fs";
import path from "node:path";
import { createRequire } from "node:module";
import { ROOT, args } from "./lib.mjs";

const require = createRequire(import.meta.url);
const JSZip = require("jszip");
const a = args();
const SRC = path.join(ROOT, "wordpress", "finomes-social-plan");
const STAGE = path.join(ROOT, "out", "wp", "finomes-social-plan");
const OUT = path.resolve(a.out || path.join(ROOT, "dist"));

fs.rmSync(STAGE, { recursive: true, force: true });
fs.cpSync(SRC, STAGE, { recursive: true });
for (const f of ["index.html", "app.js", "renderer.js", "seed.json"]) fs.copyFileSync(path.join(ROOT, "app", f), path.join(STAGE, "app", f));
fs.writeFileSync(path.join(STAGE, "app", "index.php"), "<?php // Silence is golden.\n");
fs.writeFileSync(path.join(STAGE, "includes", "index.php"), "<?php // Silence is golden.\n");

const zip = new JSZip();
(function add(dir, rel) {
  for (const e of fs.readdirSync(dir, { withFileTypes: true }).sort((x, y) => x.name.localeCompare(y.name))) {
    const p = path.join(dir, e.name), r = rel + "/" + e.name;
    if (e.isDirectory()) add(p, r); else zip.file(r, fs.readFileSync(p));
  }
})(STAGE, "finomes-social-plan");
fs.mkdirSync(OUT, { recursive: true });
const file = path.join(OUT, "finomes-social-plan.zip");
fs.writeFileSync(file, await zip.generateAsync({ type: "nodebuffer", compression: "DEFLATE" }));
console.log(`Built ${path.relative(process.cwd(), file)} (${(fs.statSync(file).size / 1024).toFixed(0)} KB) and staged ${path.relative(process.cwd(), STAGE)}`);
