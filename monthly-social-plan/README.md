# Monthly Social Plan

Instagram content planning for Finomes clients: Claude plans a month of posts,
designs them, the client approves on one page, and approved posts export to
Planoly / Meta Business Suite / Buffer with auto-post off.

Two ways to run it:
- **Online on your WordPress (Hostinger)**: the plugin `dist/finomes-social-plan.zip`. Your team and clients log in at e.g. plan.finomes.com, work live, and clients get email/WhatsApp updates. **Setup guide: [docs/WORDPRESS-HOSTINGER.md](docs/WORDPRESS-HOSTINGER.md).**
- **On claude.ai**: https://claude.ai/artifact/1uNutg5TEkRQU1HcMpMPLs (private until you share it).

## How to use

### The monthly loop
| Step | You say | What happens |
|---|---|---|
| 1 | `/setup-client` | Short interview → brand kit, voice, pillars, rhythm, scheduler saved to the page. Once per client. |
| 2 | `/analyze-feed` + an export | Last 60–90 days ranked; real insights saved. No export → no numbers claimed. |
| 3 | `/plan-month February 2027` | 16–20 fully written posts around key dates and pillars, as drafts. |
| 4 | `/design-posts`, `/write-captions [hinglish]`, `/reel-plan` | Slides rendered on-brand, captions polished, reels made shoot-ready. |
| 5 | Page: **Send for approval** | Drafts become "To review". Share the client link (below). |
| 6 | Client approves or requests changes | Requests land in the **Requests** inbox. |
| 7 | `/revise` | Claude applies every open request, replies, and sends them back. |
| 8 | `/export` or the page's **Export approved** | CSV + ZIP of 1080×1350 PNGs and captions. Reels go to Reel Studio. |
| 9 | `/month-report January 2027` + export | Planned vs real results; lessons feed the next plan. |

Past months stay saved: pick them in the month dropdown.

### The page
- **Left rail:** client switcher (click the logo), Plan, Instagram grid, Calendar, Reel Studio, Requests, Settings, light/dark, you.
- **Plan:** stats, calendar (drag posts between days), phone preview (drag tiles to reorder the grid), the post list by week and the post panel (slides, caption, checklist, move, approve / request changes, export).
- **Settings** (`#setup`): brand kit, pillars, rhythm, scheduler, logo upload, client link, backup import/export.
- **On WordPress:** clients log in with their own account (add them in WordPress → Social Plan → People) and see only their brand and the posts you sent them. **Latest updates** in the sidebar shows approvals, requests and scheduling as they happen. The avatar menu has log out.
- **Client link (claude.ai):** Settings → "Client view link" (`…#client-view-<client>`). Share the page from claude.ai's **Share** menu with the client as a **Contributor**; they then see only approve / request changes. Viewers who can't edit always get the client view.
- **Gallery thumbnail:** set one from the Share menu if you want a preview image.

### Working without Claude
Everything on the page works by hand: add, edit, move, approve, export. Claude
commands just do the heavy writing and keep the data in sync.

## For developers
```
npm install
npm run seed        # data/demo-source.mjs → data/bundle.json + app/seed.json (--force to overwrite)
npm run validate    # schema + business rules
npm run serve       # http://localhost:4317 (local mode, localStorage)
npm test            # validate + 57-step Playwright click-test incl. mobile
npm run build:wp    # → dist/finomes-social-plan.zip (WordPress plugin)
scripts/wp-local/run.sh <dir with wp.zip + sqlite.zip>   # real WordPress (SQLite) + 57-step team/client end-to-end test
node scripts/wp-sync.mjs pull | push --client <id> --month <YYYY-MM>   # Claude ↔ WordPress
node scripts/key-dates.mjs --month 2027-02
node scripts/analyze-feed.mjs --file export.csv --client <id>
node scripts/render.mjs --client <id> --month 2027-01 [--posts p-0103]
node scripts/export.mjs --client <id> --month 2027-01
node scripts/month-report.mjs --client <id> --month 2026-12 --file export.csv
node scripts/db-pull.mjs / db-push.mjs   # sync with the live page (see reference/data-sync.md)
```
Layout: `wordpress/finomes-social-plan/` the plugin (PHP: store with versioned writes, REST API, roles and client rules, email/WhatsApp digests, admin screens; `app/wp-adapter.js` connects the page) · `app/` page (index.html, app.js, renderer.js, seed.json) · `schema/` JSON
Schema · `data/` demo source + working bundle · `scripts/` tooling · `skills/`
the nine commands · `reference/` rules and sync procedure · `.claude-plugin/` plugin manifest.

Install as a plugin elsewhere: `/plugin marketplace add <this repo>` then
`/plugin install monthly-social-plan@finomes`. In this repo the skills load
directly via `.claude/skills`.
