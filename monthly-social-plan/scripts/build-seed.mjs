// Builds data/bundle.json and app/seed.json from data/demo-source.mjs.
// Only for the demo data. Real clients live in data/bundle.json, which the
// skills keep in sync with the page's database.
import path from "node:path";
import fs from "node:fs";
import { ROOT, writeJSON, planId } from "./lib.mjs";
import { settings, clients, plans } from "../data/demo-source.mjs";

const bundle = {
  version: 1,
  settings,
  clients,
  plans: plans.map((p) => ({
    ...p,
    id: p.id || planId(p.clientId, p.month),
    posts: p.posts.map((post) => ({
      shotList: [], audio: "", reelNotes: "", clips: [], feedOrder: null, actual: null,
      ...post,
      updatedAt: p.createdAt,
    })),
  })),
};

const force = process.argv.includes("--force");
const bundlePath = path.join(ROOT, "data", "bundle.json");
if (fs.existsSync(bundlePath) && !force) {
  console.log("data/bundle.json exists; leaving it alone (pass --force to overwrite with demo data).");
} else {
  writeJSON(bundlePath, bundle);
  console.log("Wrote data/bundle.json");
}
writeJSON(path.join(ROOT, "app", "seed.json"), bundle);
console.log(`Wrote app/seed.json: ${bundle.clients.length} clients, ${bundle.plans.length} plans, ${bundle.plans.reduce((n, p) => n + p.posts.length, 0)} posts`);
