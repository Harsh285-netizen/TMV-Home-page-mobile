// Parses an Instagram performance export (CSV or JSON from Meta Business Suite,
// Instagram Insights, Later, Planoly, or a hand-typed table) into RecentPost
// objects. Only numbers present in the file are used; missing metrics are null.
//
// Usage: node scripts/parse-export.mjs export.csv   → prints JSON array
import fs from "node:fs";
import path from "node:path";

export function parseCsv(text) {
  const rows = []; let row = [], cur = "", q = false;
  text = text.replace(/^\ufeff/, "");
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (q) { if (c === '"' && text[i + 1] === '"') { cur += '"'; i++; } else if (c === '"') q = false; else cur += c; continue; }
    if (c === '"') q = true; else if (c === ",") { row.push(cur); cur = ""; } else if (c === "\n" || c === "\r") { if (c === "\r" && text[i + 1] === "\n") i++; row.push(cur); rows.push(row); row = []; cur = ""; } else cur += c;
  }
  if (cur || row.length) { row.push(cur); rows.push(row); }
  if (!rows.length) return [];
  const header = rows.shift().map((h) => h.trim().toLowerCase());
  return rows.filter((r) => r.some((x) => x.trim())).map((r) => Object.fromEntries(header.map((h, i) => [h, (r[i] ?? "").trim()])));
}
const norm = (s) => s.replace(/[^a-z]/g, "");
const pick = (o, names) => { for (const n of names) { const k = Object.keys(o).find((x) => x === n || norm(x) === norm(n)); if (k && o[k] !== "") return o[k]; } return null; };
const num = (v) => { if (v == null || v === "") return null; const n = Number(String(v).replace(/[, ]/g, "")); return Number.isFinite(n) ? Math.round(n) : null; };
function normFormat(v) {
  v = String(v || "").toLowerCase();
  if (/reel|video|clip/.test(v)) return "reel";
  if (/carousel|album|sidecar|multi/.test(v)) return "carousel";
  if (/story/.test(v)) return "story";
  return "single";
}
const p2 = (n) => String(n).padStart(2, "0");
function normDateTime(v) {
  if (!v) return { date: null, time: null };
  v = String(v).trim();
  const ind = v.match(/^(\d{1,2})[/-](\d{1,2})[/-](\d{2,4})(?:[ T,]+(\d{1,2}):(\d{2}))?/); // dd/mm/yyyy (Indian exports)
  if (ind) { const y = ind[3].length === 2 ? "20" + ind[3] : ind[3]; return { date: `${y}-${p2(ind[2])}-${p2(ind[1])}`, time: ind[4] ? `${p2(ind[4])}:${ind[5]}` : null }; }
  const isoM = v.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
  if (isoM) return { date: `${isoM[1]}-${isoM[2]}-${isoM[3]}`, time: isoM[4] ? `${isoM[4]}:${isoM[5]}` : null };
  const d = new Date(v);
  if (!isNaN(d)) return { date: `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}`, time: /\d:\d/.test(v) ? `${p2(d.getHours())}:${p2(d.getMinutes())}` : null };
  return { date: null, time: null };
}
export function fromRows(rows) {
  return rows.map((r, i) => {
    const dt = normDateTime(pick(r, ["publish time", "date", "posted", "timestamp", "created", "published"]));
    const t = pick(r, ["time"]);
    const title = pick(r, ["title", "description", "caption", "text", "post"]) || "";
    return {
      id: String(pick(r, ["post id", "id", "permalink", "link"]) || `imp-${i + 1}`).replace(/[^A-Za-z0-9_-]/g, "").slice(-24) || `imp-${i + 1}`,
      date: dt.date, time: t && /^\d{1,2}:\d{2}/.test(t) ? t.padStart(5, "0").slice(0, 5) : dt.time,
      format: normFormat(pick(r, ["post type", "type", "format", "media type", "media_type"])),
      title: title.split("\n")[0].slice(0, 90), hook: title.split("\n")[0].slice(0, 140),
      reach: num(pick(r, ["reach", "accounts reached"])), likes: num(pick(r, ["likes", "like count"])),
      saves: num(pick(r, ["saves", "saved"])), shares: num(pick(r, ["shares"])), comments: num(pick(r, ["comments", "comment count"])),
    };
  }).filter((p) => p.date);
}
export function parseExportFile(file) {
  const text = fs.readFileSync(path.resolve(file), "utf8");
  const trimmed = text.trim();
  if (file.endsWith(".json") || trimmed.startsWith("[")) {
    const arr = JSON.parse(trimmed);
    return fromRows(arr.map((o) => Object.fromEntries(Object.entries(o).map(([k, v]) => [k.toLowerCase(), v == null ? "" : String(v)]))));
  }
  return fromRows(parseCsv(text));
}

if (import.meta.url === `file://${process.argv[1]}`) {
  if (!process.argv[2]) { console.error("Usage: node scripts/parse-export.mjs <export.csv|json>"); process.exit(1); }
  console.log(JSON.stringify(parseExportFile(process.argv[2]), null, 2));
}
