// End-to-end test of the WordPress plugin on a local site made by setup.sh.
// A team member and a client are logged in at the same time in separate
// browsers; checks live updates, client restrictions (in the UI and on the
// server), notifications, uploads, conflicts, admin screens and phone layout.
//
// Usage: node scripts/wp-local/e2e.mjs <wordpress dir> [port] [--shots dir]
import fs from "node:fs";
import path from "node:path";
import { execFileSync } from "node:child_process";
import { createRequire } from "node:module";

const require = createRequire(import.meta.url);
const { chromium } = require("playwright");
const WP = path.resolve(process.argv[2]);
const PORT = Number(process.argv[3] || 8089);
const SHOTS = process.argv.includes("--shots") ? path.resolve(process.argv[process.argv.indexOf("--shots") + 1]) : null;
if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });
const B = `http://localhost:${PORT}`;
const MAIL = path.join(WP, "wp-content", "mail.log");
const WALOG = path.join(WP, "wp-content", "wa.log");
const AP = fs.readFileSync(path.join(WP, "wp-content", "app-password.txt"), "utf8").trim();
const AUTH = "Basic " + Buffer.from("admin:" + AP).toString("base64");

const results = [], errors = [];
function check(name, ok, detail = "") { results.push({ name, ok }); console.log(`${ok ? "pass" : "FAIL"}  ${name}${detail ? "  — " + detail : ""}`); }
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const readLines = (f) => (fs.existsSync(f) ? fs.readFileSync(f, "utf8").trim().split("\n").filter(Boolean).map((l) => JSON.parse(l)) : []);
async function api(route, opts = {}) {
  const r = await fetch(B + "/wp-json/msp/v1" + route, { ...opts, headers: { Authorization: AUTH, "Content-Type": "application/json", ...(opts.headers || {}) } });
  return { status: r.status, body: await r.json().catch(() => null) };
}
async function doc(pathName) { const r = await api("/bootstrap"); return r.body.docs.find((d) => d.path === pathName); }
async function runCron() { await fetch(B + "/wp-cron.php"); await sleep(400); }
async function until(fn, ms = 12000) { const t = Date.now(); while (Date.now() - t < ms) { if (await fn()) return true; await sleep(300); } return false; }

for (const f of [MAIL, WALOG]) fs.rmSync(f, { force: true });
const browser = await chromium.launch();
async function login(user, pass, viewport = { width: 1440, height: 1000 }) {
  const ctx = await browser.newContext({ viewport, acceptDownloads: true });
  const page = await ctx.newPage();
  page.on("pageerror", (e) => errors.push(user + ": " + e));
  page.on("console", (m) => { if (m.type() === "error" && !/fonts\.(googleapis|gstatic)|ERR_|cdnjs|favicon|status of 409|status of 40[13]|status of 415/.test(m.text())) errors.push(user + ": " + m.text()); });
  await page.goto(B + "/plan/");
  await page.fill("#user_login", user);
  await page.fill("#user_pass", pass);
  await page.click("#wp-submit");
  await page.waitForURL(/\/plan\/?/, { timeout: 15000 });
  await page.waitForSelector("#plan-title", { timeout: 20000 });
  return page;
}

try {
  // ------------------------------------------------------------ logins
  const anon = await (await browser.newContext()).newPage();
  await anon.goto(B + "/plan/");
  check("logged-out visitors go to the login page", anon.url().includes("wp-login.php"));
  check("login page is branded", (await anon.textContent("body")).includes("Finomes") && (await anon.evaluate(() => getComputedStyle(document.body).backgroundColor)) === "rgb(247, 239, 232)");
  if (SHOTS) await anon.screenshot({ path: path.join(SHOTS, "wp-login.png") });

  const team = await login("riya", "team-pass-123");
  check("team lands on the plan after login", team.url().endsWith("/plan/"));
  check("team sees 18 posts", (await team.locator(".prow").count()) === 18);
  check("no local-mode banner", !(await team.textContent("body")).includes("Local mode"));
  check("team sees agency controls", await team.locator('[data-act="exportApproved"]').isVisible());

  const client = await login("kavya", "client-pass-123");
  check("client lands on the plan", client.url().endsWith("/plan/"));
  check("client is in client view (read-only)", await client.evaluate(() => document.documentElement.classList.contains("readonly")));
  check("client does not see drafts (17 of 18)", (await client.locator(".prow").count()) === 17 && !(await client.locator('.prow[data-id="p-0131"]').count()));
  check("client sees no agency buttons", !(await client.locator('[data-act="exportApproved"]').isVisible()) && !(await client.locator('.rail-btn[href="#setup"]').isVisible()) && !(await client.locator('.rail-btn[href="#requests"]').isVisible()));
  const clientBoot = await client.evaluate(async () => (await fetch(MSP_WP.rest + "/bootstrap", { headers: { "X-WP-Nonce": MSP_WP.nonce } })).json());
  check("client receives only their own client", clientBoot.docs.filter((d) => d.path.startsWith("clients/")).map((d) => d.path).join() === "clients/diya-dusk");
  check("client receives no other client's plans", !clientBoot.docs.some((d) => d.path.includes("pao-republic")));
  check("client receives no internal to-dos", !clientBoot.docs.some((d) => d.path.match(/^plans\/[^/]+$/) && d.data && d.data.todos));
  if (SHOTS) await client.screenshot({ path: path.join(SHOTS, "wp-client.png"), fullPage: true });

  // ------------------------------------------------------------ client approves → team sees it live
  await client.click('.prow[data-id="p-0103"]');
  await client.click('#approval [data-act="approve"]');
  check("client approval saved on the server", await until(async () => (await doc("plans/diya-dusk--2027-01/posts/p-0103")).data.status === "approved"));
  check("team sees the approval live (no reload)", await until(async () => (await team.locator('.prow[data-id="p-0103"] .dot.approved, .prow[data-id="p-0103"] .pill.approved').count()) > 0 || (await team.evaluate(() => document.querySelector('.prow[data-id="p-0103"]').outerHTML)).includes("approved")));

  // ------------------------------------------------------------ client requests changes → team digest
  await client.click('.prow[data-id="p-0110"]');
  await client.click('#approval [data-act="openRequest"]');
  await client.fill("#req-note", "Please show the price on the first slide.");
  await client.click('[data-act="submitRequest"]');
  check("change request saved with the client's name", await until(async () => { const d = (await doc("plans/diya-dusk--2027-01/posts/p-0110")).data; return d.status === "changes" && d.changeRequests.at(-1).note.includes("price") && d.changeRequests.at(-1).by === "Kavya Client"; }));
  await runCron();
  const teamMail = readLines(MAIL).filter((m) => [].concat(m.to).includes("riya@example.test"));
  check("team gets one digest email", teamMail.length === 1, teamMail.map((m) => m.subject).join(" | "));
  check("team digest names the approval and the request", teamMail[0] && /approved/.test(teamMail[0].subject) && /changes requested/.test(teamMail[0].subject) && teamMail[0].message.includes("show the price"));
  check("emails come from the agency address", teamMail[0] && teamMail[0].from === "hello@finomes.test" && teamMail[0].from_name === "Finomes");
  check("team sees the request in the inbox live", await until(async () => { await team.goto(B + "/plan/#requests"); await team.waitForSelector(".reqcard", { timeout: 5000 }).catch(() => {}); return (await team.textContent("body")).includes("show the price"); }));

  // ------------------------------------------------------------ team resolves → client told
  const before = readLines(MAIL).length;
  await team.locator(".reqcard", { hasText: "show the price" }).locator('[data-act="resolveReq"]').click();
  check("resolving puts the post back to awaiting", await until(async () => (await doc("plans/diya-dusk--2027-01/posts/p-0110")).data.status === "awaiting"));
  await runCron();
  const clientMail = readLines(MAIL).slice(before).filter((m) => [].concat(m.to).includes("kavya@example.test"));
  check("client gets a 'changes made' email", clientMail.length === 1 && /updated as you asked/.test(clientMail[0].subject), clientMail.map((m) => m.subject).join(" | "));
  check("email links to the plan", clientMail[0] && clientMail[0].message.includes(B + "/plan/#plan"));
  const wa = readLines(WALOG);
  check("client gets a WhatsApp template message", wa.length === 1 && wa[0].body.to === "919812345678" && wa[0].body.template.name === "plan_update" && wa[0].body.template.components[0].parameters.length === 4, wa[0] ? JSON.stringify(wa[0].body.template.components[0].parameters.map((p) => p.text)) : "none");
  check("other client's contact was not told", !readLines(MAIL).some((m) => [].concat(m.to).includes("other@example.test")));
  check("client sees 'Changes made' in Latest updates", await until(async () => (await client.textContent("#updates")).includes("Changes made")));

  // ------------------------------------------------------------ team sends a draft → appears for client
  await team.goto(B + "/plan/#plan");
  await team.waitForSelector(".prow");
  await team.click('.prow[data-id="p-0131"]');
  await team.click('[data-act="sendForApproval"]');
  check("sent draft appears for the client live", await until(async () => (await client.locator('.prow[data-id="p-0131"]').count()) === 1));
  await runCron();
  check("client gets a 'ready for review' email", readLines(MAIL).some((m) => [].concat(m.to).includes("kavya@example.test") && /ready for review/.test(m.subject)));

  // ------------------------------------------------------------ server-side rules for clients
  const attempts = await client.evaluate(async () => {
    const h = { "X-WP-Nonce": MSP_WP.nonce, "Content-Type": "application/json" };
    const boot = await (await fetch(MSP_WP.rest + "/bootstrap", { headers: h })).json();
    const post = boot.docs.find((d) => d.path.endsWith("/p-0112"));
    const put = (body) => fetch(MSP_WP.rest + "/doc", { method: "PUT", headers: h, body: JSON.stringify(body) }).then(async (r) => ({ status: r.status, body: await r.json() }));
    const caption = await put({ path: post.path, data: { ...post.data, caption: "HACKED", status: "approved" }, if_version: post.version });
    const clientDoc = boot.docs.find((d) => d.path === "clients/diya-dusk");
    return {
      caption,
      editClient: (await put({ path: "clients/diya-dusk", data: { ...clientDoc.data, name: "X" }, if_version: clientDoc.version })).status,
      otherClient: (await put({ path: "plans/pao-republic--2027-01/posts/p-x", data: { title: "x" }, if_version: 0 })).status,
      settings: (await put({ path: "settings/app", data: { agencyName: "X" }, if_version: 1 })).status,
      del: (await fetch(MSP_WP.rest + "/doc?path=" + encodeURIComponent(post.path) + "&if_version=99", { method: "DELETE", headers: h })).status,
      batch: (await fetch(MSP_WP.rest + "/batch", { method: "POST", headers: h, body: JSON.stringify({ writes: [{ op: "set", path: "settings/app", data: {} }] }) })).status,
      upload: (await fetch(MSP_WP.rest + "/upload", { method: "POST", headers: { "X-WP-Nonce": MSP_WP.nonce }, body: new FormData() })).status,
      noNonce: (await fetch(MSP_WP.rest + "/bootstrap")).status,
    };
  });
  const p12 = (await doc("plans/diya-dusk--2027-01/posts/p-0112")).data;
  check("client can approve but not edit the caption", attempts.caption.status === 200 && p12.status === "approved" && p12.caption !== "HACKED");
  check("client cannot edit client details", attempts.editClient === 403);
  check("client cannot write to another client", attempts.otherClient === 403);
  check("client cannot change settings", attempts.settings === 403);
  check("client cannot delete, batch or upload", attempts.del === 403 && attempts.batch === 403 && attempts.upload === 403, JSON.stringify(attempts));
  check("API refuses requests without a valid session", attempts.noNonce === 401);

  // ------------------------------------------------------------ conflicts, uploads
  const d = await doc("plans/diya-dusk--2027-01/posts/p-0114");
  const stale = await api("/doc", { method: "PUT", body: JSON.stringify({ path: d.path, data: { ...d.data, title: "Stale" }, if_version: d.version - 1 }) });
  check("stale write is refused (no silent overwrite)", stale.status === 409 && stale.body.data.version === d.version);
  const up = await team.evaluate(async () => {
    const c = document.createElement("canvas"); c.width = 40; c.height = 40; c.getContext("2d").fillRect(0, 0, 40, 40);
    const blob = await new Promise((r) => c.toBlob(r, "image/png"));
    const fd = new FormData(); fd.append("file", blob, "test.png");
    const r = await fetch(MSP_WP.rest + "/upload", { method: "POST", headers: { "X-WP-Nonce": MSP_WP.nonce }, body: fd });
    return r.json();
  });
  check("team can upload images", up && /^http.*\.png$/.test(up.id) && (await fetch(up.id)).status === 200, up && up.id);
  const bad = await team.evaluate(async () => { const fd = new FormData(); fd.append("file", new Blob(["<?php echo 1;"], { type: "text/plain" }), "x.php"); return (await fetch(MSP_WP.rest + "/upload", { method: "POST", headers: { "X-WP-Nonce": MSP_WP.nonce }, body: fd })).status; });
  check("non-image uploads are refused", bad >= 400 && bad < 500, String(bad));

  // ------------------------------------------------------------ export on WordPress
  await team.goto(B + "/plan/#plan");
  await team.waitForSelector(".prow");
  const [dl] = await Promise.all([team.waitForEvent("download", { timeout: 40000 }), team.click('[data-act="exportApproved"]')]);
  check("Export approved downloads a ZIP", /\.zip$/.test(dl.suggestedFilename()), dl.suggestedFilename());

  // ------------------------------------------------------------ team settings page shows client access
  await team.goto(B + "/plan/#setup");
  await team.waitForSelector("#cv-link");
  check("Settings shows the client login address", (await team.inputValue("#cv-link")) === B + "/plan/");

  // ------------------------------------------------------------ phone layout + account menu
  const phone = await login("kavya", "client-pass-123", { width: 390, height: 844 });
  const overflow = await phone.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  check("client phone layout fits", overflow <= 0, overflow + "px");
  await phone.click('button.avatar');
  check("account menu with log out on phone", await phone.locator('.modal a', { hasText: "Log out" }).isVisible());
  if (SHOTS) await phone.screenshot({ path: path.join(SHOTS, "wp-client-phone.png"), fullPage: false });
  await phone.locator('.modal a', { hasText: "Log out" }).click();
  await phone.waitForURL(/wp-login\.php/, { timeout: 10000 }).catch(() => {});
  check("log out works", phone.url().includes("wp-login.php"));

  // ------------------------------------------------------------ admin screens
  const admin = await (await browser.newContext({ viewport: { width: 1300, height: 900 } })).newPage();
  admin.on("pageerror", (e) => errors.push("admin: " + e));
  await admin.goto(B + "/wp-login.php");
  await admin.fill("#user_login", "admin"); await admin.fill("#user_pass", "admin-pass-123"); await admin.click("#wp-submit");
  await admin.waitForLoadState("load");
  for (const tab of ["", "people", "notifications", "settings", "data"]) {
    await admin.goto(B + "/wp-admin/admin.php?page=msp&tab=" + tab);
    const body = await admin.textContent("#wpbody-content");
    check(`admin tab "${tab || "start"}" renders`, !/Fatal error|Warning:|Notice:|critical error/i.test(body) && body.includes("Social Plan"));
    if (SHOTS) await admin.screenshot({ path: path.join(SHOTS, `wp-admin-${tab || "start"}.png`), fullPage: true });
  }
  await admin.goto(B + "/wp-admin/admin.php?page=msp&tab=people");
  await admin.fill("#msp-name", "Neha Shah");
  await admin.fill("#msp-email", "neha@example.test");
  await admin.fill("#msp-wa", "+91 99999 11111");
  await admin.check('input[name="clients[]"][value="diya-dusk"]');
  await admin.click('#person input[type="submit"]');
  await admin.waitForSelector(".notice");
  check("adding a client login works", (await admin.textContent(".notice")).includes("Neha Shah was added"));
  check("new person gets a set-password email", readLines(MAIL).some((m) => [].concat(m.to).includes("neha@example.test")));
  await admin.goto(B + "/wp-admin/admin.php?page=msp&tab=notifications");
  await admin.click('input[value="Send test email"]');
  await admin.waitForSelector(".notice");
  check("test email button works", (await admin.textContent(".notice")).includes("Test email sent"));
  await admin.fill('input[name="phone"]', "+91 98000 00000");
  await admin.click('input[value="Send test WhatsApp"]');
  await admin.waitForSelector(".notice");
  check("test WhatsApp button works", (await admin.textContent(".notice")).includes("Sent."));

  // ------------------------------------------------------------ Claude sync round trip
  const out = execFileSync(process.execPath, [path.resolve(path.dirname(new URL(import.meta.url).pathname), "..", "wp-sync.mjs"), "pull", "--url", B, "--user", "admin", "--password", AP, "--out", path.join(WP, "..", "bundle-test.json")], { encoding: "utf8" });
  const pulled = JSON.parse(fs.readFileSync(path.join(WP, "..", "bundle-test.json"), "utf8"));
  check("Claude sync pull reads the whole plan", pulled.clients.length === 2 && pulled.plans.find((p) => p.id === "diya-dusk--2027-01").posts.length === 18, out.trim().split("\n").pop());

  const SYNC = path.resolve(path.dirname(new URL(import.meta.url).pathname), "..", "wp-sync.mjs");
  const bfile = path.join(WP, "..", "bundle-test.json");
  const b2 = JSON.parse(fs.readFileSync(bfile, "utf8"));
  b2.plans.find((p) => p.id === "diya-dusk--2027-01").posts.find((p) => p.id === "p-0121").caption = "Rewritten by Claude.";
  fs.writeFileSync(bfile, JSON.stringify(b2));
  const pushOut = execFileSync(process.execPath, [SYNC, "push", "--url", B, "--user", "admin", "--password", AP, "--bundle", bfile, "--client", "diya-dusk", "--month", "2027-01"], { encoding: "utf8" });
  check("Claude sync push sends only what changed", /Pushed 1 change/.test(pushOut) && (await doc("plans/diya-dusk--2027-01/posts/p-0121")).data.caption === "Rewritten by Claude.", pushOut.trim());
  await team.goto(B + "/plan/#plan"); await team.waitForSelector(".prow");
  check("team sees Claude's change live", await until(async () => { await team.click('.prow[data-id="p-0121"]').catch(() => {}); return (await team.textContent("#detail")).includes("Rewritten by Claude."); }));
  // someone edits on the page after Claude's pull → Claude's push must stop
  const live = await doc("plans/diya-dusk--2027-01/posts/p-0123");
  await api("/doc", { method: "PUT", body: JSON.stringify({ path: live.path, data: { ...live.data, title: "Edited on the page" }, if_version: live.version }) });
  b2.plans.find((p) => p.id === "diya-dusk--2027-01").posts.find((p) => p.id === "p-0123").title = "Claude's title";
  fs.writeFileSync(bfile, JSON.stringify(b2));
  let conflict = "";
  try { execFileSync(process.execPath, [SYNC, "push", "--url", B, "--user", "admin", "--password", AP, "--bundle", bfile, "--client", "diya-dusk", "--month", "2027-01"], { encoding: "utf8", stdio: "pipe" }); } catch (e) { conflict = String(e.stderr); }
  check("Claude push stops on a conflict instead of overwriting", /Conflict/.test(conflict) && (await doc(live.path)).data.title === "Edited on the page", conflict.trim().slice(0, 120));

  const debug = path.join(WP, "wp-content", "debug.log");
  const log = fs.existsSync(debug) ? fs.readFileSync(debug, "utf8").split("\n").filter((l) => /finomes-social-plan/.test(l)) : [];
  check("no PHP errors or notices from the plugin", log.length === 0, log.slice(0, 3).join(" | "));
  check("no page errors", errors.length === 0, errors.slice(0, 3).join(" | "));
} catch (e) {
  console.error(e);
  check("test run finished", false, String(e).slice(0, 200));
} finally {
  await browser.close();
}
const failed = results.filter((r) => !r.ok).length;
console.log(`\n${results.length - failed}/${results.length} checks passed`);
process.exit(failed ? 1 : 0);
