// Syncs data/bundle.json with the WordPress plugin (Finomes Social Plan).
//
//   node scripts/wp-sync.mjs pull                       # site → data/bundle.json (+ .live/wp-versions.json)
//   node scripts/wp-sync.mjs push --client <id> [--month YYYY-MM] [--posts id,id] [--posts-only] [--client-only] [--no-client]
//   node scripts/wp-sync.mjs status                     # who am I, how many docs
//
// Connection (first match wins):
//   --url / --user / --password
//   env MSP_WP_URL, MSP_WP_USER, MSP_WP_APP_PASSWORD
//   config.json { "wpUrl", "wpUser" } + .live/wp-credentials.json { "password" } (git-ignored)
// The password is a WordPress Application Password (Users → Profile). With no
// password the request is sent without credentials, for setups where a proxy
// adds the Authorization header.
//
// Every write is pinned to the version last pulled, so a change someone made
// on the page since then is never overwritten: the push stops, you pull again,
// re-apply, and push.
import fs from "node:fs";
import path from "node:path";
import { ROOT, args, loadBundle, bundleToDocs, writeJSON, readJSON, parseMonthArg, BUNDLE_PATH } from "./lib.mjs";

const a = args();
const cmd = a._[0] || "status";
const cfg = fs.existsSync(path.join(ROOT, "config.json")) ? readJSON(path.join(ROOT, "config.json")) : {};
const credFile = path.join(ROOT, ".live", "wp-credentials.json");
const cred = fs.existsSync(credFile) ? readJSON(credFile) : {};
const url = String(a.url || process.env.MSP_WP_URL || cfg.wpUrl || "").replace(/\/+$/, "");
const user = a.user || process.env.MSP_WP_USER || cfg.wpUser || cred.user || "";
const pass = a.password || process.env.MSP_WP_APP_PASSWORD || cred.password || "";
if (!url) { console.error("No site URL. Pass --url https://plan.finomes.com or set wpUrl in config.json."); process.exit(1); }
const VERSIONS = path.join(ROOT, ".live", "wp-versions.json");
const PULLED = path.join(ROOT, ".live", "wp-pulled.json");
const stable = (v) => Array.isArray(v) ? "[" + v.map(stable).join(",") + "]" : v && typeof v === "object" ? "{" + Object.keys(v).sort().map((k) => JSON.stringify(k) + ":" + stable(v[k])).join(",") + "}" : JSON.stringify(v);

async function call(method, route, body) {
  const headers = { "Content-Type": "application/json" };
  if (user && pass) headers.Authorization = "Basic " + Buffer.from(`${user}:${pass}`).toString("base64");
  const r = await fetch(`${url}/wp-json/msp/v1${route}`, { method, headers, body: body ? JSON.stringify(body) : undefined });
  const text = await r.text();
  let j = null;
  try { j = JSON.parse(text); } catch { /* not JSON */ }
  if (!r.ok) {
    const msg = (j && j.message) || text.slice(0, 200);
    const e = new Error(`${method} ${route} → ${r.status}: ${msg}`);
    e.status = r.status; e.data = j && j.data;
    throw e;
  }
  return j;
}

function toBundle(docs) {
  const settings = (docs.find((d) => d.path === "settings/app") || {}).data || {};
  const clients = docs.filter((d) => /^clients\/[^/]+$/.test(d.path)).map((d) => d.data).sort((x, y) => x.id.localeCompare(y.id));
  const plans = docs.filter((d) => /^plans\/[^/]+$/.test(d.path)).map((d) => {
    const posts = docs.filter((x) => x.path.startsWith(d.path + "/posts/")).map((x) => { const { planId, ...rest } = x.data; return rest; });
    posts.sort((x, y) => (x.date + (x.time || "")).localeCompare(y.date + (y.time || "")) || x.id.localeCompare(y.id));
    return { ...d.data, posts };
  }).sort((x, y) => x.id.localeCompare(y.id));
  return { version: 1, settings, clients, plans };
}

try {
  if (cmd === "status") {
    const j = await call("GET", "/bootstrap");
    console.log(JSON.stringify({ site: url, me: j.me, documents: j.docs.length, appUrl: j.appUrl }, null, 2));
  } else if (cmd === "pull") {
    const j = await call("GET", "/bootstrap");
    if (j.me.role !== "team") throw new Error("This login is a client login. Use a team member's Application Password.");
    const docs = j.docs.filter((d) => !d.deleted);
    const out = path.resolve(a.out || BUNDLE_PATH);
    writeJSON(out, toBundle(docs));
    writeJSON(VERSIONS, Object.fromEntries(docs.map((d) => [d.path, d.version])));
    writeJSON(PULLED, Object.fromEntries(docs.map((d) => [d.path, d.data])));
    const b = toBundle(docs);
    console.log(`Pulled ${docs.length} documents from ${url} into ${path.relative(process.cwd(), out)}: ${b.clients.length} clients, ${b.plans.length} plans, ${b.plans.reduce((n, p) => n + p.posts.length, 0)} posts.`);
  } else if (cmd === "push") {
    if (!fs.existsSync(VERSIONS)) throw new Error("Pull first (node scripts/wp-sync.mjs pull): pushes are pinned to the versions you pulled.");
    const versions = readJSON(VERSIONS);
    const bundle = loadBundle(a.bundle ? path.resolve(a.bundle) : undefined);
    const month = parseMonthArg(a.month);
    let docs = bundleToDocs(bundle, { clientId: a.client, month });
    if (a["client-only"]) docs = docs.filter((d) => d.collection === "clients");
    if (a["no-client"]) docs = docs.filter((d) => d.collection !== "clients");
    if (a.posts) {
      const keep = new Set(String(a.posts).split(","));
      docs = docs.filter((d) => !d.collection.endsWith("/posts") || keep.has(d.doc_id));
      if (a["posts-only"]) docs = docs.filter((d) => d.collection.endsWith("/posts"));
    }
    const writes = docs.map((d) => {
      const p = `${d.collection}/${d.doc_id}`;
      return { op: "set", path: p, data: d.data, if_version: versions[p] || 0 };
    });
    if (a.client && month && !a.posts && !a["client-only"]) {
      const prefix = `plans/${a.client}--${month}/posts/`;
      const keep = new Set(writes.map((w) => w.path));
      for (const p of Object.keys(versions)) if (p.startsWith(prefix) && !keep.has(p)) writes.push({ op: "delete", path: p, if_version: versions[p] });
    }
    // Skip documents that are unchanged since the pull, so nobody's newer edit is touched needlessly.
    const pulled = fs.existsSync(PULLED) ? readJSON(PULLED) : {};
    const todo = writes.filter((w) => w.op === "delete" || !pulled[w.path] || stable(pulled[w.path]) !== stable(w.data));
    if (!todo.length) { console.log("Nothing to push: no changes since the last pull."); process.exit(0); }
    let n = 0;
    for (let i = 0; i < todo.length; i += 200) {
      const chunk = todo.slice(i, i + 200);
      const res = await call("POST", "/batch", { writes: chunk });
      for (const r of res.results) {
        if (r.deleted) { delete versions[r.path]; delete pulled[r.path]; }
        else { versions[r.path] = r.version; pulled[r.path] = chunk.find((w) => w.path === r.path).data; }
      }
      n += res.results.length;
    }
    writeJSON(VERSIONS, versions);
    writeJSON(PULLED, pulled);
    console.log(`Pushed ${n} change(s) to ${url}. Everyone sees them within a few seconds; clients and the team are notified of status changes.`);
  } else {
    console.error("Commands: pull | push | status");
    process.exit(1);
  }
} catch (e) {
  if (e.status === 409) console.error(`Conflict: ${e.data && e.data.path} was changed on the site after your pull (now version ${e.data && e.data.version}). Nothing was written. Pull again, re-apply your change, and push.`);
  else if (e.status === 401 || e.status === 403) console.error(`${e.message}\nCheck the username and Application Password, and that the user is on the agency team.`);
  else console.error(e.message);
  process.exit(1);
}
