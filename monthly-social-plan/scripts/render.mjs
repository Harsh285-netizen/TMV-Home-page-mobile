// Renders a plan's static posts to PNG with the same renderer the page uses.
// Feed posts and carousel slides: 1080x1350. Stories and reel covers: 1080x1920.
//
// Usage:
//   node scripts/render.mjs --client diya-dusk --month 2027-01 [--posts p-0103,p-0110] [--status approved] [--out out/render]
//   --assets .live/assets   folder of downloaded asset files named <assetId>.<ext> (for slide photos and logos)
import fs from "node:fs";
import path from "node:path";
import { createRequire } from "node:module";
import { ROOT, args, loadBundle, findPlan, findClient, parseMonthArg, slug } from "./lib.mjs";

const require = createRequire(import.meta.url);

export function mediaNames(post) {
  const base = `${post.date}_${slug(post.title)}`;
  const n = (post.slides || []).length;
  return (post.slides || []).map((_, i) => `${base}${n > 1 ? "_" + String(i + 1).padStart(2, "0") : ""}.png`);
}

function assetDataUrl(assetsDir, ref) {
  if (!ref) return "";
  if (/^data:/.test(ref)) return ref;
  if (!assetsDir || !fs.existsSync(assetsDir)) return "";
  const file = fs.readdirSync(assetsDir).find((f) => f.startsWith(ref + ".") || f === ref);
  if (!file) return "";
  const ext = path.extname(file).slice(1).toLowerCase();
  const mime = { jpg: "image/jpeg", jpeg: "image/jpeg", png: "image/png", webp: "image/webp", gif: "image/gif", svg: "image/svg+xml" }[ext] || "application/octet-stream";
  return `data:${mime};base64,${fs.readFileSync(path.join(assetsDir, file)).toString("base64")}`;
}

/** Renders posts; returns [{post, files:[absolute paths]}]. */
export async function renderPosts({ client, posts, outDir, assetsDir }) {
  const { chromium } = require("playwright");
  fs.mkdirSync(outDir, { recursive: true });
  const browser = await chromium.launch();
  const page = await browser.newPage();
  const fams = [client.brandKit.fonts.heading, client.brandKit.fonts.body].filter(Boolean);
  const links = fams.map((f) => `<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=${encodeURIComponent(f).replace(/%20/g, "+")}&display=swap">`).join("");
  await page.setContent(`<!doctype html><html><head>${links}</head><body></body></html>`, { waitUntil: "load", timeout: 20000 }).catch(() => {});
  await page.addScriptTag({ path: path.join(ROOT, "app", "renderer.js") });
  const fontsOk = await page.evaluate(async (fams) => {
    try { await Promise.race([Promise.all(fams.map((f) => document.fonts.load(`48px "${f}"`))), new Promise((r) => setTimeout(r, 5000))]); } catch (e) { return false; }
    return fams.every((f) => document.fonts.check(`48px "${f}"`));
  }, fams);
  if (!fontsOk) console.warn(`warn  brand fonts (${fams.join(", ")}) did not load; a fallback font was used. Re-render where fonts.googleapis.com is reachable for exact type.`);

  const clientForPage = JSON.parse(JSON.stringify(client));
  clientForPage.brandKit.logo = assetDataUrl(assetsDir, client.brandKit.logo);
  const results = [];
  for (const post of posts) {
    const p = JSON.parse(JSON.stringify(post));
    const missing = [];
    for (const s of p.slides || []) {
      if (s.image) { const d = assetDataUrl(assetsDir, s.image); if (!d) missing.push(s.image); s.image = d; }
    }
    if (missing.length) console.warn(`warn  ${post.id}: photo(s) ${missing.join(", ")} not found in --assets; brand artwork used instead.`);
    const names = mediaNames(post);
    const files = [];
    for (let i = 0; i < (p.slides || []).length; i++) {
      const dataUrl = await page.evaluate(async ({ post, i, client }) => {
        const load = (src) => new Promise((res) => { if (!src) return res(null); const im = new Image(); im.onload = () => res(im); im.onerror = () => res(null); im.src = src; });
        const slide = post.slides[i];
        const size = SlideRenderer.sizeFor(post, slide);
        const cv = document.createElement("canvas");
        cv.width = size[0]; cv.height = size[1];
        const [img, logo] = await Promise.all([load(slide.image), load(client.brandKit.logo)]);
        SlideRenderer.draw(cv.getContext("2d"), { post, slide, index: i, total: post.slides.length, client, image: img, logo });
        return cv.toDataURL("image/png");
      }, { post: p, i, client: clientForPage });
      const file = path.join(outDir, names[i]);
      fs.writeFileSync(file, Buffer.from(dataUrl.split(",")[1], "base64"));
      files.push(file);
    }
    results.push({ post, files });
  }
  await browser.close();
  return results;
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const a = args();
  if (!a.client || !a.month) { console.error("Usage: node scripts/render.mjs --client <id> --month <YYYY-MM|'January 2027'> [--posts id,id] [--status approved] [--formats carousel,single,story,reel] [--out dir] [--assets dir]"); process.exit(1); }
  const bundle = loadBundle(a.bundle ? path.resolve(a.bundle) : undefined);
  const month = parseMonthArg(a.month);
  const client = findClient(bundle, a.client);
  const plan = findPlan(bundle, a.client, month);
  let posts = plan.posts;
  if (a.posts) { const ids = new Set(String(a.posts).split(",")); posts = posts.filter((p) => ids.has(p.id)); }
  if (a.status) { const st = new Set(String(a.status).split(",")); posts = posts.filter((p) => st.has(p.status)); }
  if (a.formats) { const f = new Set(String(a.formats).split(",")); posts = posts.filter((p) => f.has(p.format)); }
  const outDir = path.resolve(a.out || path.join(ROOT, "out", client.id, month));
  const res = await renderPosts({ client, posts, outDir, assetsDir: a.assets ? path.resolve(a.assets) : path.join(ROOT, ".live", "assets") });
  const n = res.reduce((k, r) => k + r.files.length, 0);
  console.log(`Rendered ${n} PNG(s) for ${res.length} post(s) into ${path.relative(process.cwd(), outDir)}`);
}
