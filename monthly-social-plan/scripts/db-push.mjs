// Turns data/bundle.json (or part of it) into ArtifactData batch writes.
// Writes one JSON file per document under .live/push/ and prints the
// `writes` array (≤50 per batch) to pass to ArtifactData action "batch".
//
// Usage:
//   node scripts/db-push.mjs                         # everything
//   node scripts/db-push.mjs --client diya-dusk      # one client + its plans
//   node scripts/db-push.mjs --client diya-dusk --client-only   # just the client doc
//   node scripts/db-push.mjs --client diya-dusk --month 2027-01 [--posts p-0103,p-0110] [--no-client]
//   node scripts/db-push.mjs --versions .live/versions.json   # add if_version pins (from db-pull)
//
// Every write to an existing document needs its last-read version
// (if_version). Run db-pull.mjs first: it records versions in
// .live/versions.json, which this script reads automatically.
import fs from "node:fs";
import path from "node:path";
import { ROOT, args, loadBundle, bundleToDocs, writeJSON, parseMonthArg } from "./lib.mjs";

const a = args();
const bundle = loadBundle(a.bundle ? path.resolve(a.bundle) : undefined);
const month = parseMonthArg(a.month);
let docs = bundleToDocs(bundle, { clientId: a.client, month });
if (a.client && month && a["no-client"]) docs = docs.filter((d) => d.collection !== "clients");
if (a.client && month && !a["with-client"] && a["plan-only"]) docs = docs.filter((d) => d.collection !== "clients");
if (a["client-only"]) docs = docs.filter((d) => d.collection === "clients");
if (a.posts) {
  const keep = new Set(String(a.posts).split(","));
  docs = docs.filter((d) => !d.collection.endsWith("/posts") || keep.has(d.doc_id));
  if (a["posts-only"]) docs = docs.filter((d) => d.collection.endsWith("/posts"));
}
const settingsPatch = a["artifact-url"] ? { artifactUrl: a["artifact-url"] } : null;
for (const d of docs) if (d.collection === "settings" && settingsPatch) Object.assign(d.data, settingsPatch);

const versionsFile = a.versions ? path.resolve(a.versions) : path.join(ROOT, ".live", "versions.json");
const versions = fs.existsSync(versionsFile) ? JSON.parse(fs.readFileSync(versionsFile, "utf8")) : {};
const outDir = path.join(ROOT, ".live", "push");
fs.rmSync(outDir, { recursive: true, force: true });

const writes = docs.map((d) => {
  const file = path.join(outDir, d.collection.replace(/\//g, "__") + "__" + d.doc_id + ".json");
  writeJSON(file, d.data);
  const w = { op: "set", collection: d.collection, doc_id: d.doc_id, file_path: file };
  const v = versions[`${d.collection}/${d.doc_id}`];
  if (v) w.if_version = v;
  return w;
});

// Deletions: posts present in the db (per versions.json) but gone from the bundle.
if (a.client && month && !a.posts) {
  const planId = `${a.client}--${month}`;
  const keep = new Set(docs.map((d) => `${d.collection}/${d.doc_id}`));
  for (const key of Object.keys(versions)) {
    if (key.startsWith(`plans/${planId}/posts/`) && !keep.has(key)) {
      const idx = key.lastIndexOf("/");
      writes.push({ op: "delete", collection: key.slice(0, idx), doc_id: key.slice(idx + 1), if_version: versions[key] });
    }
  }
}

for (const f of fs.existsSync(path.join(ROOT, ".live")) ? fs.readdirSync(path.join(ROOT, ".live")) : []) if (/^batch-\d+\.json$/.test(f)) fs.rmSync(path.join(ROOT, ".live", f));
const batches = [];
for (let i = 0; i < writes.length; i += 50) batches.push(writes.slice(i, i + 50));
batches.forEach((b, i) => writeJSON(path.join(ROOT, ".live", `batch-${i + 1}.json`), b));
console.log(`${writes.length} write(s) in ${batches.length} batch(es). Pass each .live/batch-N.json array as \`writes\` to ArtifactData action "batch".`);
if (a.print) console.log(JSON.stringify(batches, null, 2));
