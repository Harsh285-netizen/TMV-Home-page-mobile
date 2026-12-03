// Shared helpers for the Monthly Social Plan scripts.
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
export const BUNDLE_PATH = path.join(ROOT, "data", "bundle.json");

export function readJSON(p) {
  return JSON.parse(fs.readFileSync(p, "utf8"));
}
export function writeJSON(p, data) {
  fs.mkdirSync(path.dirname(p), { recursive: true });
  fs.writeFileSync(p, JSON.stringify(data, null, 2) + "\n");
}
export function loadBundle(p = BUNDLE_PATH) {
  return readJSON(p);
}

export const planId = (clientId, month) => `${clientId}--${month}`;

/** Parse "--flag value" and "--flag=value" style args. */
export function args(argv = process.argv.slice(2)) {
  const out = { _: [] };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a.startsWith("--")) {
      const [k, v] = a.slice(2).split("=");
      if (v !== undefined) out[k] = v;
      else if (argv[i + 1] && !argv[i + 1].startsWith("--")) out[k] = argv[++i];
      else out[k] = true;
    } else out._.push(a);
  }
  return out;
}

export function findPlan(bundle, clientId, month) {
  const plan = bundle.plans.find((p) => p.clientId === clientId && p.month === month);
  if (!plan) throw new Error(`No plan for ${clientId} ${month}. Plans: ${bundle.plans.map((p) => p.id).join(", ")}`);
  return plan;
}
export function findClient(bundle, clientId) {
  const c = bundle.clients.find((x) => x.id === clientId);
  if (!c) throw new Error(`No client "${clientId}". Clients: ${bundle.clients.map((x) => x.id).join(", ")}`);
  return c;
}

/** Bundle -> list of database documents {collection, doc_id, data}. */
export function bundleToDocs(bundle, { clientId, month } = {}) {
  const docs = [];
  if (bundle.settings && !clientId) docs.push({ collection: "settings", doc_id: "app", data: bundle.settings });
  for (const c of bundle.clients) {
    if (clientId && c.id !== clientId) continue;
    docs.push({ collection: "clients", doc_id: c.id, data: c });
  }
  for (const p of bundle.plans) {
    if (clientId && p.clientId !== clientId) continue;
    if (month && p.month !== month) continue;
    const id = p.id || planId(p.clientId, p.month);
    const { posts, ...meta } = p;
    docs.push({ collection: "plans", doc_id: id, data: { ...meta, id } });
    for (const post of posts) docs.push({ collection: `plans/${id}/posts`, doc_id: post.id, data: { ...post, planId: id } });
  }
  return docs;
}

/** Database dump directory (ArtifactData out_dir layout) -> bundle. */
export function dumpToBundle(dir) {
  const read = (sub) => {
    const d = path.join(dir, sub);
    if (!fs.existsSync(d)) return [];
    return fs.readdirSync(d).filter((f) => f.endsWith(".json")).map((f) => unwrap(readJSON(path.join(d, f))));
  };
  const settings = read("settings")[0] || {};
  const clients = read("clients");
  const plans = read("plans").map((p) => {
    const posts = read(path.join("plans", p.id, "posts")).map(({ planId: _x, ...rest }) => rest);
    posts.sort((a, b) => (a.date + (a.time || "")).localeCompare(b.date + (b.time || "")));
    return { ...p, posts };
  });
  return { version: 1, settings, clients, plans };
}
// ArtifactData may save either the bare document or {data, version, ...}.
function unwrap(x) {
  if (x && typeof x === "object" && x.data && typeof x.data === "object" && ("version" in x || "id" in x === false)) return x.data;
  return x;
}

export const MONTHS = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
export const DAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
export function monthLabel(month) {
  const [y, m] = month.split("-").map(Number);
  return `${MONTHS[m - 1]} ${y}`;
}
export function parseMonthArg(s) {
  if (!s) return null;
  if (/^\d{4}-\d{2}$/.test(s)) return s;
  const m = s.trim().match(/^([A-Za-z]+)\s+(\d{4})$/);
  if (!m) throw new Error(`Month must look like "2027-01" or "January 2027", got "${s}"`);
  const idx = MONTHS.findIndex((x) => x.toLowerCase().startsWith(m[1].toLowerCase().slice(0, 3)));
  if (idx < 0) throw new Error(`Unknown month "${m[1]}"`);
  return `${m[2]}-${String(idx + 1).padStart(2, "0")}`;
}
export const slug = (s) => String(s).toLowerCase().replace(/&/g, "and").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "").slice(0, 40);
