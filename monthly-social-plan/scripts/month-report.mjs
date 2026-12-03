// Compares a finished month's planned posts with their real results.
// Actual numbers come from an export (--file, same formats as analyze-feed)
// matched to planned posts by date (and format when several share a day),
// or from post.actual already saved in the bundle.
//
// Usage: node scripts/month-report.mjs --client diya-dusk --month 2026-12 [--file export.csv] [--save]
// --save writes post.actual and plan.report into data/bundle.json.
import { parseExportFile } from "./parse-export.mjs";
import { args, loadBundle, findPlan, findClient, parseMonthArg, writeJSON, BUNDLE_PATH, monthLabel } from "./lib.mjs";

const a = args();
if (!a.client || !a.month) { console.error("Usage: node scripts/month-report.mjs --client <id> --month <YYYY-MM> [--file export.csv] [--save]"); process.exit(1); }
const bundle = loadBundle();
const month = parseMonthArg(a.month);
const client = findClient(bundle, a.client);
const plan = findPlan(bundle, a.client, month);

let actuals = [];
if (a.file) actuals = parseExportFile(a.file).filter((p) => p.date && p.date.startsWith(month));

const METRICS = ["reach", "saves", "shares", "comments", "likes"];
const matched = [], unmatched = [];
for (const post of plan.posts) {
  if (post.format === "story") continue;
  let act = post.actual && Object.values(post.actual).some((v) => v != null) ? post.actual : null;
  if (!act && actuals.length) {
    const sameDay = actuals.filter((x) => x.date === post.date);
    const hit = sameDay.find((x) => x.format === post.format) || (sameDay.length === 1 ? sameDay[0] : null);
    if (hit) act = Object.fromEntries(METRICS.map((m) => [m, hit[m]]));
  }
  if (act) { post.actual = act; matched.push(post); } else unmatched.push(post);
}

const baseline = {};
for (const f of ["carousel", "reel", "single"]) {
  const l = (client.recentPosts || []).filter((p) => p.format === f && p.date < `${month}-01`);
  if (l.length) baseline[f] = Object.fromEntries(METRICS.map((m) => { const v = l.map((p) => p[m]).filter((x) => x != null); return [m, v.length ? Math.round(v.reduce((s, x) => s + x, 0) / v.length) : null]; }));
}
const rows = matched.map((p) => {
  const b = baseline[p.format] || {};
  const vs = (m) => (p.actual[m] != null && b[m] ? Math.round((p.actual[m] / b[m] - 1) * 100) : null);
  return { id: p.id, date: p.date, format: p.format, pillar: p.pillar, title: p.title, ...p.actual, reachVsAvgPct: vs("reach"), savesVsAvgPct: vs("saves") };
});
const byPillar = {};
for (const r of rows) { const k = r.pillar; byPillar[k] = byPillar[k] || { posts: 0, reach: 0, saves: 0 }; byPillar[k].posts++; byPillar[k].reach += r.reach || 0; byPillar[k].saves += r.saves || 0; }
const planned = plan.posts.filter((p) => p.format !== "story").length;
const posted = plan.posts.filter((p) => p.status === "posted").length;
const report = {
  month, label: monthLabel(month), generatedAt: new Date().toISOString(),
  planned, markedPosted: posted, withResults: rows.length, missingResults: unmatched.map((p) => ({ id: p.id, date: p.date, title: p.title })),
  baselineSource: client.dataSource || "client.recentPosts", baseline, posts: rows.sort((x, y) => (y.reachVsAvgPct ?? -999) - (x.reachVsAvgPct ?? -999)), byPillar,
  note: rows.length ? "Percentages compare each post with the average of the same format before this month." : "No real results available. Add an export with --file, or post.actual values, before drawing conclusions.",
};
console.log(JSON.stringify(report, null, 2));
if (a.save) { plan.report = report; writeJSON(BUNDLE_PATH, bundle); console.error(`Saved report and ${rows.length} actual result(s) to data/bundle.json`); }
