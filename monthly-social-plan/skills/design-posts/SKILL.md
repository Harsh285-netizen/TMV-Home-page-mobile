---
name: design-posts
description: Design the static posts of a month (carousel slides, single images, stories, reel covers) — slide text, layouts, photos — and render 1080×1350 / 1080×1920 PNGs on-brand. Use for "/design-posts", "design the carousels", "make the slides for <post>".
---

# /design-posts [month] [post ids]

Read `../../reference/rules.md` and `../../reference/data-sync.md`.

The page and `scripts/render.mjs` share one renderer (`app/renderer.js`), so what
you set in the data is exactly what the client sees and what exports.

## Slide data
Each slide: `{order, text, layout, image}`.
- `text`: first line = heading (≤ 8 words), rest = body (≤ 30 words). Carousel slide 1
  is the hook, the last is the CTA. Number list items as "1. Heading".
- `layout`: `cover` (slide 1), `content` (middle), `cta` (last), `single`, `story`,
  `reelcover`. Leave it out to get the default for the position.
- `image`: an asset id uploaded on the page (Design editor → Photo) or empty for
  brand artwork. Never link images you don't have rights to. To render photos
  locally, download assets into `.live/assets/<assetId>.<ext>` (Artifact read with
  `path` = asset id) and pass `--assets .live/assets`.

## Steps
1. Pull. Pick posts: given ids, or every non-reel post whose slides are thin.
2. Write/tighten slide text and layouts per the rules above; keep one idea per slide,
   big type, brand colours only (renderer uses `brandKit.colors`).
3. Render to check: `node scripts/render.mjs --client <id> --month YYYY-MM --posts <ids>`
   then look at the PNGs in `out/<client>/<month>/` (Read tool). Fix overflowing or
   cramped text (shorter copy beats smaller type) and re-render.
4. Add checklist items for photos that must be shot ("Shoot: flat-lay of …").
5. Validate, push the changed posts (`--posts <ids> --posts-only`), link the user to
   `#plan` and mention the Design editor (✎ on a slide) for manual tweaks.
