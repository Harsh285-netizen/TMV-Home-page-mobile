// Builds the scheduler export for a month: CSV (date, time, caption, media
// filename, first comment, …) + ZIP of rendered media and caption .txt files.
// Includes approved feed posts and stories; reels are listed for Reel Studio.
// Auto-post is always "off".
//
// Usage: node scripts/export.mjs --client diya-dusk --month 2027-01 [--status approved] [--out out/export] [--assets .live/assets]
import fs from "node:fs";
import path from "node:path";
import { createRequire } from "node:module";
import { ROOT, args, loadBundle, findPlan, findClient, parseMonthArg, slug, monthLabel, DAYS } from "./lib.mjs";
import { renderPosts, mediaNames } from "./render.mjs";

const require = createRequire(import.meta.url);
const JSZip = require("jszip");
const SCHEDULERS = { planoly: "Planoly", meta: "Meta Business Suite", buffer: "Buffer" };
const FORMAT = { carousel: "Carousel", single: "Single image", reel: "Reel", story: "Story" };

const cell = (v) => { v = String(v ?? ""); return /[",\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v; };
const fullCaption = (p) => (p.caption || "") + ((p.hashtags || []).length ? "\n\n" + p.hashtags.join(" ") : "");
const fmtDay = (s) => { const d = new Date(s + "T12:00:00"); return `${DAYS[d.getDay()]} ${d.toLocaleString("en-IN", { month: "short" })} ${d.getDate()}`; };

export function buildCsv(posts) {
  const header = ["Date", "Time", "Caption", "Media filenames", "First comment", "Format", "Pillar", "Title", "Auto-post"];
  const rows = posts.map((p) => [p.date, p.time || "", fullCaption(p), mediaNames(p).join(";"), p.firstComment || "", FORMAT[p.format], p.pillar, p.title, "off"].map(cell).join(","));
  return "﻿" + [header.join(","), ...rows].join("\r\n") + "\r\n";
}

export function captionTxt(p) {
  return `${p.title}\n${fmtDay(p.date)}${p.time ? " · " + p.time : ""} · ${FORMAT[p.format]} · ${p.pillar}\n\nCAPTION\n${fullCaption(p)}\n\nFIRST COMMENT\n${p.firstComment || "—"}\n`;
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const a = args();
  if (!a.client || !a.month) { console.error("Usage: node scripts/export.mjs --client <id> --month <YYYY-MM> [--status approved] [--out dir]"); process.exit(1); }
  const bundle = loadBundle(a.bundle ? path.resolve(a.bundle) : undefined);
  const month = parseMonthArg(a.month);
  const client = findClient(bundle, a.client);
  const plan = findPlan(bundle, a.client, month);
  const statuses = new Set(String(a.status || "approved").split(","));
  const chosen = plan.posts.filter((p) => statuses.has(p.status));
  const statics = chosen.filter((p) => p.format !== "reel");
  const reels = chosen.filter((p) => p.format === "reel");
  if (!statics.length) { console.error(`No ${[...statuses].join("/")} feed posts or stories in ${monthLabel(month)}.${reels.length ? ` (${reels.length} reel(s) are in Reel Studio.)` : ""}`); process.exit(2); }

  const outRoot = path.resolve(a.out || path.join(ROOT, "out", "export"));
  const base = `${slug(client.name)}_${month}_${client.scheduler || "scheduler"}`;
  const mediaDir = path.join(outRoot, base, "media");
  const rendered = await renderPosts({ client, posts: statics, outDir: mediaDir, assetsDir: a.assets ? path.resolve(a.assets) : path.join(ROOT, ".live", "assets") });

  const csv = buildCsv(statics);
  const zip = new JSZip();
  zip.file(`${base}.csv`, csv);
  for (const r of rendered) {
    for (const f of r.files) zip.file(`media/${path.basename(f)}`, fs.readFileSync(f));
    zip.file(`captions/${r.post.date}_${slug(r.post.title)}.txt`, captionTxt(r.post));
  }
  zip.file("README.txt", [
    `Export from Monthly Social Plan`,
    `Client: ${client.name} ${client.handle}`,
    `Month: ${monthLabel(month)}`,
    `Scheduler: ${SCHEDULERS[client.scheduler] || client.scheduler}`,
    ``,
    `${statics.length} posts. Auto-post is OFF: confirm each post in the scheduler.`,
    `Upload media/ first, then match files using the "Media filenames" column (carousel files are separated by ';').`,
    `Stories need their stickers (countdown, poll, link) added in the Instagram app.`,
    reels.length ? `\n${reels.length} reel(s) are not in this export; they are edited in Reel Studio:\n${reels.map((r) => `- ${r.date} ${r.title}`).join("\n")}` : ``,
  ].join("\n"));
  fs.mkdirSync(outRoot, { recursive: true });
  const csvPath = path.join(outRoot, `${base}.csv`);
  const zipPath = path.join(outRoot, `${base}.zip`);
  fs.writeFileSync(csvPath, csv);
  fs.writeFileSync(zipPath, await zip.generateAsync({ type: "nodebuffer", compression: "DEFLATE" }));
  console.log(JSON.stringify({ csv: csvPath, zip: zipPath, posts: statics.map((p) => p.id), reelsForStudio: reels.map((p) => p.id) }, null, 2));
}
