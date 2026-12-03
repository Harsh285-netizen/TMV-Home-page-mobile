// Ranks a client's recent posts and summarises what works. Input is a CSV or
// JSON export (Meta Business Suite, Instagram Insights, Later, Planoly, or a
// table typed from screenshots). Only numbers present in the file are used;
// missing metrics stay null and are reported as missing.
//
// Usage:
//   node scripts/analyze-feed.mjs --file export.csv [--client diya-dusk] [--days 90] [--save] [--source "Meta Business Suite export, 3 Dec 2026"]
//   node scripts/analyze-feed.mjs --client diya-dusk            # re-analyse posts already saved on the client
// --save writes the parsed posts to client.recentPosts in data/bundle.json.
import { parseExportFile } from "./parse-export.mjs";
import { args, loadBundle, findClient, writeJSON, BUNDLE_PATH, DAYS } from "./lib.mjs";

const a = args();

let posts, client, bundle;
if (a.file) {
  posts = parseExportFile(a.file);
} else if (a.client) {
  bundle = loadBundle(); client = findClient(bundle, a.client); posts = client.recentPosts || [];
} else { console.error("Give --file <export.csv|json> or --client <id>"); process.exit(1); }

const days = Number(a.days || 90);
const latest = posts.reduce((m, p) => (p.date > m ? p.date : m), "");
const cutoff = latest ? new Date(new Date(latest).getTime() - days * 864e5).toISOString().slice(0, 10) : "";
posts = posts.filter((p) => p.date >= cutoff && p.format !== "story").sort((x, y) => y.date.localeCompare(x.date));

const METRICS = ["reach", "saves", "shares", "comments", "likes"];
const has = Object.fromEntries(METRICS.map((m) => [m, posts.filter((p) => p[m] != null).length]));
const avg = (list, m) => { const v = list.map((p) => p[m]).filter((x) => x != null); return v.length ? Math.round(v.reduce((s, x) => s + x, 0) / v.length) : null; };
// Engagement score weights saves and shares highest (they predict reach on Instagram), then comments, then likes. Normalised by reach when reach exists.
const score = (p) => { const e = 3 * (p.saves || 0) + 3 * (p.shares || 0) + 2 * (p.comments || 0) + (p.likes || 0); return p.reach ? +(e / p.reach * 100).toFixed(2) : e; };
const ranked = posts.map((p) => ({ ...p, score: score(p) })).sort((x, y) => y.score - x.score);
const byFormat = {};
for (const f of ["carousel", "reel", "single"]) { const l = posts.filter((p) => p.format === f); if (l.length) byFormat[f] = { posts: l.length, ...Object.fromEntries(METRICS.map((m) => [m, avg(l, m)])) }; }
const bucket = (p) => { if (!p.time) return "unknown"; const h = Number(p.time.slice(0, 2)); return h < 11 ? "morning (before 11)" : h < 15 ? "midday (11–15)" : h < 18 ? "afternoon (15–18)" : "evening (18+)"; };
const byTime = {}; for (const p of posts) { const k = bucket(p); (byTime[k] = byTime[k] || []).push(p); }
const byWeekday = {}; for (const p of posts) { const k = DAYS[new Date(p.date + "T12:00:00").getDay()]; (byWeekday[k] = byWeekday[k] || []).push(p); }
const summarise = (o) => Object.fromEntries(Object.entries(o).map(([k, l]) => [k, { posts: l.length, reach: avg(l, "reach"), saves: avg(l, "saves"), shares: avg(l, "shares") }]));

const result = {
  window: posts.length ? { from: posts[posts.length - 1].date, to: posts[0].date, days } : null,
  postsAnalysed: posts.length, metricsAvailable: has,
  missingMetrics: METRICS.filter((m) => has[m] === 0),
  byFormat, byTimeOfDay: summarise(byTime), byWeekday: summarise(byWeekday),
  top5: ranked.slice(0, 5).map(({ id, date, time, format, title, reach, saves, shares, comments, score }) => ({ id, date, time, format, title, reach, saves, shares, comments, score })),
  bottom3: ranked.slice(-3).map(({ id, date, format, title, reach, saves, score }) => ({ id, date, format, title, reach, saves, score })),
  note: "score = (3×saves + 3×shares + 2×comments + likes) / reach × 100 when reach is known. Small samples (under 5 posts in a group) are unreliable: say so in the insights.",
};
console.log(JSON.stringify(result, null, 2));

if (a.save) {
  if (!a.client) { console.error("--save needs --client"); process.exit(1); }
  bundle = bundle || loadBundle(); client = findClient(bundle, a.client);
  client.recentPosts = posts;
  client.dataSource = a.source || client.dataSource || "Imported export";
  client.analyzedAt = new Date().toISOString().slice(0, 10);
  client.demo = false;
  writeJSON(BUNDLE_PATH, bundle);
  console.error(`Saved ${posts.length} posts to ${client.id}.recentPosts in data/bundle.json`);
}
