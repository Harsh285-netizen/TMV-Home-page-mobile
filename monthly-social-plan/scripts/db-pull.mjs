// Rebuilds data/bundle.json from a database dump made with ArtifactData
// reads that used `out_dir` (one JSON file per document), and records each
// document's version in .live/versions.json for pinned writes.
//
// Dump layout expected (what ArtifactData writes with out_dir=.live/dump):
//   .live/dump/settings/app.json
//   .live/dump/clients/<id>.json
//   .live/dump/plans/<planId>.json
//   .live/dump/plans/<planId>/posts/<postId>.json
//
// Document versions (needed to pin later writes) are not inside the dump
// files: they are in the text ArtifactData prints for each read, lines like
//   - "p-0101"  1908 bytes  version 3  "/…/.live/dump/plans/x/posts/p-0101.json"
// Save that text (Write tool) as .live/listings/<anything>.txt and this
// script reads every listing there into .live/versions.json.
//
// Usage: node scripts/db-pull.mjs [--dump .live/dump] [--out data/bundle.json] [--listings .live/listings]
import fs from "node:fs";
import path from "node:path";
import { ROOT, args, readJSON, writeJSON } from "./lib.mjs";

const a = args();
const dump = path.resolve(a.dump || path.join(ROOT, ".live", "dump"));
const out = path.resolve(a.out || path.join(ROOT, "data", "bundle.json"));
if (!fs.existsSync(dump)) { console.error(`No dump at ${dump}. Read the database with ArtifactData (out_dir) first.`); process.exit(1); }

const versions = {};
function load(file, key) {
  const raw = readJSON(file);
  // ArtifactData files hold either the document itself or {id, version, data}
  let body = raw, version = null;
  if (raw && typeof raw === "object" && raw.data && typeof raw.data === "object" && ("version" in raw)) { body = raw.data; version = raw.version; }
  else if (raw && raw.__version) { version = raw.__version; }
  if (version) versions[key] = version;
  return body;
}
function list(sub) {
  const dir = path.join(dump, sub);
  if (!fs.existsSync(dir)) return [];
  return fs.readdirSync(dir).filter((f) => f.endsWith(".json")).map((f) => load(path.join(dir, f), `${sub}/${f.replace(/\.json$/, "")}`));
}

// versions from saved listings
const listingsDir = path.resolve(a.listings || path.join(ROOT, ".live", "listings"));
if (fs.existsSync(listingsDir)) {
  for (const f of fs.readdirSync(listingsDir).filter((x) => x.endsWith(".txt"))) {
    const text = fs.readFileSync(path.join(listingsDir, f), "utf8");
    const re = /version\s+(\d+)\s+"([^"]+\.json)"/g;
    let m;
    while ((m = re.exec(text))) {
      const rel = path.relative(dump, path.resolve(m[2])).split(path.sep).join("/").replace(/\.json$/, "");
      if (!rel.startsWith("..")) versions[rel] = Number(m[1]);
    }
  }
}
const settings = list("settings")[0] || {};
const clients = list("clients");
// A plan whose posts were not read keeps the posts from the previous working copy, so a partial pull never drops posts.
const previous = fs.existsSync(out) ? readJSON(out) : { plans: [] };
const kept = [];
const plans = list("plans").map((p) => {
  const sub = path.join("plans", p.id, "posts").split(path.sep).join("/");
  if (!fs.existsSync(path.join(dump, sub))) {
    const old = (previous.plans || []).find((x) => x.id === p.id);
    kept.push(p.id);
    return { ...p, posts: old ? old.posts : [] };
  }
  const posts = list(sub).map(({ planId, ...rest }) => rest);
  posts.sort((x, y) => (x.date + (x.time || "")).localeCompare(y.date + (y.time || "")));
  return { ...p, posts };
});
const bundle = { version: 1, settings, clients, plans };
writeJSON(out, bundle);
writeJSON(path.join(ROOT, ".live", "versions.json"), versions);
console.log(`Wrote ${path.relative(process.cwd(), out)}: ${clients.length} clients, ${plans.length} plans, ${plans.reduce((n, p) => n + p.posts.length, 0)} posts; ${Object.keys(versions).length} versions recorded.`);
if (kept.length) console.log(`Posts not read for ${kept.length} plan(s), kept from the previous copy: ${kept.join(", ")}. Do not push those plans.`);
