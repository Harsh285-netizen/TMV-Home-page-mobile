// Click-tests the page in local mode with headless Chromium.
// Usage: node scripts/smoke-test.mjs [--shots out/dir]
import fs from "node:fs";
import path from "node:path";
import { createRequire } from "node:module";
import { serve } from "./serve.mjs";
import { args, ROOT } from "./lib.mjs";

const require = createRequire(import.meta.url);
const { chromium } = require("playwright");
const a = args();
const shots = a.shots ? path.resolve(a.shots) : null;
if (shots) fs.mkdirSync(shots, { recursive: true });

const PORT = 4399;
const server = await serve(PORT);
const browser = await chromium.launch();
const results = [];
const errors = [];
function check(name, ok, detail = "") { results.push({ name, ok, detail }); console.log(`${ok ? "pass" : "FAIL"}  ${name}${detail ? "  — " + detail : ""}`); }

async function newPage(viewport) {
  const ctx = await browser.newContext({ viewport, acceptDownloads: true });
  const page = await ctx.newPage();
  page.on("pageerror", (e) => errors.push(String(e)));
  page.on("console", (m) => { if (m.type() === "error" && !/fonts\.(googleapis|gstatic)|ERR_|cdnjs/.test(m.text())) errors.push(m.text()); });
  await page.goto(`http://localhost:${PORT}/`);
  await page.waitForSelector("#plan-title", { timeout: 15000 });
  return page;
}
const state = (page) => page.evaluate(() => JSON.parse(localStorage.getItem("msp:data:v1")));
const postOf = async (page, id) => { const s = await state(page); for (const k in s.posts) { const p = s.posts[k].find((x) => x.id === id); if (p) return p; } return null; };
async function dragTo(page, src, dst) {
  await src.scrollIntoViewIfNeeded();
  await page.waitForTimeout(100);
  const a = await src.boundingBox(), b = await dst.boundingBox();
  await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2); await page.mouse.down();
  await page.mouse.move(a.x + a.width / 2 + 15, a.y + a.height / 2 + 15, { steps: 4 });
  await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 10 }); await page.mouse.up();
  await page.waitForTimeout(250);
}

try {
  // ------------------------------------------------------------ desktop
  const page = await newPage({ width: 1440, height: 1000 });
  check("title shows January", (await page.textContent("#plan-title")).includes("January"));
  check("18 posts listed", (await page.locator(".prow").count()) === 18);
  check("calendar has 31 days", (await page.locator('.day[data-date^="2027-01"]').count()) === 31);
  await page.waitForTimeout(1500);
  check("thumbnails rendered", await page.evaluate(() => [...document.querySelectorAll("img[data-thumb]")].filter((i) => i.src.startsWith("data:image/jpeg")).length > 10));
  if (shots) await page.screenshot({ path: path.join(shots, "desktop-plan.png"), fullPage: true });

  // select a post, approve it
  await page.click('.prow[data-id="p-0103"]');
  check("detail shows post 2 of 18", (await page.textContent(".dnav .label")).includes("Post 2 of 18"));
  await page.click('[data-act="approve"]');
  await page.waitForTimeout(200);
  check("approve saves", (await postOf(page, "p-0103")).status === "approved");
  await page.click('[data-act="unapprove"]');
  await page.waitForTimeout(150);
  check("undo approval", (await postOf(page, "p-0103")).status === "awaiting");

  // request changes
  await page.click('[data-act="openRequest"]');
  await page.fill("#req-note", "Make slide 3 about filter coffee instead.");
  await page.click('[data-act="submitRequest"]');
  await page.waitForTimeout(150);
  let p = await postOf(page, "p-0103");
  check("request saved with note", p.status === "changes" && p.changeRequests.at(-1).note.includes("filter coffee"));

  // edit + copy caption
  await page.click('[data-act="editCaption"]');
  await page.fill("#cap-edit", "New caption line.");
  await page.fill("#tags-edit", "#one two #three");
  await page.click('[data-act="saveCaption"]');
  await page.waitForTimeout(150);
  p = await postOf(page, "p-0103");
  check("caption edited", p.caption === "New caption line." && p.hashtags.join(",") === "#one,#two,#three");
  await page.context().grantPermissions(["clipboard-read", "clipboard-write"]);
  await page.click('[data-act="copyCaption"]');
  await page.waitForTimeout(150);
  check("caption copied", (await page.evaluate(() => navigator.clipboard.readText())).startsWith("New caption line."));

  // checklist toggle
  await page.click('.check input[data-act="toggleCheck"] >> nth=0');
  await page.waitForTimeout(150);
  check("checklist toggles", (await postOf(page, "p-0103")).checklist[0].done === true);

  // move via day picker, then put back
  await page.selectOption("#move-day", "2027-01-04");
  await page.click('[data-act="moveToDay"]');
  await page.waitForTimeout(150);
  p = await postOf(page, "p-0103");
  check("move via picker", p.date === "2027-01-04" && p.movedFrom === "2027-01-03");
  check("moved banner shown", (await page.textContent(".moved")).includes("Moved from Sun Jan 3"));
  await page.click('[data-act="putBack"]');
  await page.waitForTimeout(150);
  p = await postOf(page, "p-0103");
  check("put it back", p.date === "2027-01-03" && p.movedFrom === null);

  // drag on calendar
  await dragTo(page, page.locator('.chip[data-post="p-0112"]'), page.locator('.day[data-date="2027-01-15"]'));
  check("calendar drag moves post", (await postOf(page, "p-0112")).date === "2027-01-15");

  // grid swap
  await dragTo(page, page.locator('.tile[data-target="p-0128"]'), page.locator('.tile[data-target="p-0130"]'));
  check("grid drag swaps days", (await postOf(page, "p-0128")).date === "2027-01-30" && (await postOf(page, "p-0130")).date === "2027-01-28");

  // slide reorder + remove + lightbox
  await page.click('.prow[data-id="p-0117"]');
  const before = (await postOf(page, "p-0117")).slides.map((s) => s.text.split("\n")[0]);
  await dragTo(page, page.locator('.slide[data-index="0"] .open'), page.locator('.slide[data-index="2"] .open'));
  const after = (await postOf(page, "p-0117")).slides.map((s) => s.text.split("\n")[0]);
  check("slide drag reorders", after[2] === before[0] && after[0] === before[1], after.join(" | "));
  await page.click('.slide[data-index="1"] .open');
  await page.waitForSelector("#lb-img");
  await page.waitForTimeout(500);
  check("lightbox opens full-size", await page.evaluate(() => document.getElementById("lb-img").naturalWidth === 1080));
  await page.click('[data-act="lbNext"]');
  check("lightbox next", (await page.textContent(".lightbox .pill")).startsWith("3 /"));
  await page.keyboard.press("Escape");
  await page.click('.slide[data-index="5"] .x');
  await page.click('[data-x="yes"]');
  await page.waitForTimeout(150);
  check("slide removed", (await postOf(page, "p-0117")).slides.length === 5);

  // design editor
  await page.click('[data-act="openEditor"]');
  await page.fill("#ed-head", "Edited heading");
  await page.click('[data-act="edSave"]');
  await page.waitForTimeout(150);
  check("design editor saves", (await postOf(page, "p-0117")).slides[0].text.startsWith("Edited heading"));

  // add a post
  await page.click('[data-act="addPost"] >> nth=0');
  await page.fill("#np-title", "Smoke test post");
  await page.selectOption("#np-format", "carousel");
  await page.click('#add-form button[type="submit"]');
  await page.waitForTimeout(200);
  check("add post", (await page.locator(".prow").count()) === 19);
  await page.click('[data-act="sendForApproval"]');
  await page.waitForTimeout(100);
  // delete it
  await page.click('[data-act="deletePost"]');
  await page.click('[data-x="yes"]');
  await page.waitForTimeout(200);
  check("delete post", (await page.locator(".prow").count()) === 18);

  // reel: shot list edit
  await page.click('.prow[data-id="p-0110"]');
  await page.waitForSelector("table.shots");
  check("reel shows shot list", (await page.locator("table.shots tbody tr").count()) === 5);
  check("approve shot list label", (await page.textContent('[data-act="approve"]')).includes("Approve shot list"));
  await page.fill("#shot-0-seconds", "4");
  await page.locator("#shot-0-seconds").blur();
  await page.waitForTimeout(150);
  check("shot list edit saves", (await postOf(page, "p-0110")).shotList[0].seconds === 4);

  // todo toggle + pillar bars
  await page.click('.todo input[data-act="toggleTodo"] >> nth=0');
  await page.waitForTimeout(150);
  check("todo toggles", (await state(page)).plans.find((x) => x.id === "diya-dusk--2027-01").todos.some((t) => t.done));
  check("pillar bars", (await page.locator(".side .bar").count()) === 4);

  // month switch
  await page.selectOption("#month-side", "2026-12");
  await page.waitForTimeout(200);
  check("month switch to December", (await page.textContent("#plan-title")).includes("December") && (await page.locator(".prow").count()) === 8);
  await page.selectOption("#month-side", "2027-01");
  await page.waitForTimeout(200);

  // download post zip
  await page.click('.prow[data-id="p-0124"]');
  const [dl] = await Promise.all([page.waitForEvent("download", { timeout: 20000 }), page.click('[data-act="downloadPost"]')]);
  check("per-post ZIP download", dl.suggestedFilename() === "2027-01-24_republic-day-sale-26-off.zip");

  // export approved
  const [dl2] = await Promise.all([page.waitForEvent("download", { timeout: 30000 }), page.click('[data-act="exportApproved"]')]);
  check("export approved ZIP", /diya-and-dusk_2027-01_planoly\.zip/.test(dl2.suggestedFilename()));
  const zipPath = path.join(shots || "/tmp", dl2.suggestedFilename());
  await dl2.saveAs(zipPath);
  const JSZip = require("jszip");
  const zip = await JSZip.loadAsync(fs.readFileSync(zipPath));
  const names = Object.keys(zip.files);
  const csv = await zip.file(/\.csv$/)[0].async("string");
  check("export has CSV + media", names.some((n) => n.startsWith("media/") && n.endsWith(".png")) && csv.includes("Auto-post"), `${names.length} files`);
  await page.click('[data-x="yes"]');
  await page.waitForTimeout(300);
  check("exported posts marked scheduled", (await postOf(page, "p-0101")).status === "scheduled");

  // other pages
  await page.goto(`http://localhost:${PORT}/#reels`);
  await page.waitForSelector(".reel");
  check("reel studio lists reels", (await page.locator(".reel").count()) === 4);
  await page.click('.reel [data-act="reelStatus"][data-state="editing"] >> nth=0');
  await page.waitForTimeout(150);
  check("reel status changes", (await postOf(page, "p-0105")).reelStatus === "editing");
  await page.fill("#reelnote-p-0105", "Cut on the beat.");
  await page.locator("#reelnote-p-0105").blur();
  await page.waitForTimeout(150);
  check("reel notes save", (await postOf(page, "p-0105")).reelNotes === "Cut on the beat.");
  if (shots) await page.screenshot({ path: path.join(shots, "desktop-reels.png"), fullPage: true });

  await page.goto(`http://localhost:${PORT}/#requests`);
  await page.waitForSelector(".reqcard");
  check("requests inbox shows open requests", (await page.locator(".reqcard").count()) === 3);
  await page.click('.reqcard [data-act="resolveReq"] >> nth=0');
  await page.waitForTimeout(150);
  check("resolve request", (await page.locator(".reqcard").count()) === 2);
  if (shots) await page.screenshot({ path: path.join(shots, "desktop-requests.png"), fullPage: true });

  await page.goto(`http://localhost:${PORT}/#setup`);
  await page.waitForSelector(".settings");
  await page.fill("#cf-brandKit-voice", "Test voice");
  await page.locator("#cf-brandKit-voice").blur();
  await page.waitForTimeout(150);
  check("settings save", (await state(page)).clients.find((c) => c.id === "diya-dusk").brandKit.voice === "Test voice");
  await page.click('[data-act="addPillar"]');
  await page.waitForTimeout(150);
  check("add pillar", (await state(page)).clients.find((c) => c.id === "diya-dusk").pillars.length === 5);
  await page.click('[data-act="removePillar"][data-index="4"]');
  await page.waitForTimeout(150);
  check("remove pillar", (await state(page)).clients.find((c) => c.id === "diya-dusk").pillars.length === 4);
  if (shots) await page.screenshot({ path: path.join(shots, "desktop-settings.png"), fullPage: true });

  await page.goto(`http://localhost:${PORT}/#grid`);
  await page.waitForSelector(".phone");
  check("grid page", (await page.locator(".tile").count()) > 20);
  await page.goto(`http://localhost:${PORT}/#calendar`);
  await page.waitForSelector(".cal");
  check("calendar page", (await page.locator(".chip").count()) === 18);

  // client switch
  await page.goto(`http://localhost:${PORT}/#plan`);
  await page.click('[data-act="clientMenu"]');
  await page.click('.modal [data-act="switchClient"][data-id="pao-republic"]');
  await page.waitForTimeout(300);
  check("client switch shows empty plan", (await page.textContent("main")).includes("January 2027 is empty"));
  await page.click('[data-act="clientMenu"]');
  await page.click('.modal [data-act="switchClient"][data-id="diya-dusk"]');
  await page.waitForTimeout(300);

  // dark mode
  await page.click('[data-act="toggleTheme"]');
  check("dark mode toggles", (await page.getAttribute("html", "data-theme")) === "dark");
  if (shots) await page.screenshot({ path: path.join(shots, "desktop-dark.png") });
  await page.click('[data-act="toggleTheme"]');

  // persistence
  await page.reload();
  await page.waitForSelector("#plan-title");
  check("persists after reload", (await postOf(page, "p-0112")).date === "2027-01-15");

  // client view
  await page.goto(`http://localhost:${PORT}/#client-view-diya-dusk`);
  await page.waitForSelector("#plan-title");
  await page.waitForTimeout(300);
  check("client view hides delete", !(await page.locator('[data-act="deletePost"]').isVisible()));
  check("client view hides settings", !(await page.locator('a[href="#setup"]').isVisible()));
  check("client view can approve", await page.locator('[data-act="approve"], [data-act="unapprove"]').first().isVisible());
  if (shots) await page.screenshot({ path: path.join(shots, "desktop-client-view.png"), fullPage: true });

  // ------------------------------------------------------------ mobile
  const m = await newPage({ width: 390, height: 844 });
  const overflow = await m.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  check("mobile: no horizontal scroll", overflow <= 0, `overflow ${overflow}px`);
  if (shots) await m.screenshot({ path: path.join(shots, "mobile-plan.png"), fullPage: true });
  await m.click('.prow[data-id="p-0110"]');
  await m.waitForTimeout(300);
  const overflow2 = await m.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  check("mobile: detail fits", overflow2 <= 0, `overflow ${overflow2}px`);
  for (const r of ["reels", "requests", "setup", "grid", "calendar"]) {
    await m.goto(`http://localhost:${PORT}/#${r}`);
    await m.waitForTimeout(400);
    const o = await m.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    check(`mobile: ${r} fits`, o <= 0, `overflow ${o}px`);
    if (shots) await m.screenshot({ path: path.join(shots, `mobile-${r}.png`), fullPage: true });
  }
} catch (e) {
  check("test run", false, e.stack || String(e));
} finally {
  check("no page errors", errors.length === 0, errors.slice(0, 5).join(" | "));
  await browser.close();
  server.close();
  const failed = results.filter((r) => !r.ok).length;
  console.log(`\n${results.length - failed}/${results.length} checks passed`);
  process.exit(failed ? 1 : 0);
}
