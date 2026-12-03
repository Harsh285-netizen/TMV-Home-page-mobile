---
name: setup-client
description: Add a new Instagram client (or update one) in Monthly Social Plan — brand kit, voice, audience, pillars, posting rhythm, scheduler — through a short interview, then publish it to the live page. Use for "/setup-client", "add a client", "onboard <brand>", "update <client>'s brand kit".
---

# /setup-client

Read `../../reference/rules.md` and `../../reference/data-sync.md` first (paths
relative to this file; the plugin folder is `monthly-social-plan/`).

## 1. Pull
Follow data-sync step 1 so you work on the current data. If the client exists
(match by handle or name), you are updating it: show what is saved and ask
only about what is missing or the user wants to change.

## 2. Interview (ask in small groups, never all at once; accept "skip")
1. **Basics:** brand name, Instagram handle, city, one-line description of what they sell.
2. **Audience:** who buys (age, place, life stage), and what they care about.
3. **Offer:** hero products/services with prices, current offer, upcoming launches with dates.
4. **Voice:** 3 words for the tone, words or topics to avoid, English or Hinglish captions.
5. **Look:** brand colours (hex; if they only name colours, propose hex values and confirm),
   heading and body fonts (Google Fonts names; propose a pair if unknown), logo file
   (ask them to upload it on the page's Settings → Brand kit, or attach it here).
6. **Market:** 2–5 competitors and 2–5 accounts they admire (handles).
7. **Pillars:** propose 3–5 content pillars from the answers, each with a share (sum 100)
   and a colour; let them edit.
8. **Rhythm:** posts per week (default 4–5 → 16–20 a month), preferred days/times
   (best times stay empty until /analyze-feed has data — do not guess them as facts),
   scheduler: Planoly, Meta Business Suite or Buffer.
9. **Feed data:** ask for a 60–90 day export (Meta Business Suite → Insights → Content → Export,
   or Instagram Insights screenshots). If they have it, run /analyze-feed after setup.

## 3. Write
- New client: add an object to `clients` in `data/bundle.json` shaped like the
  Diya & Dusk example in `data/demo-source.mjs` (id = kebab slug, `demo: false`,
  `recentPosts: []`, `insights: []`, `dataSource: null` until real data exists).
  Followers/following/post counts only if the user gives them; otherwise leave them out.
- Store the logo as the asset id the page gave (Settings upload) or leave `logo` empty
  (the renderer draws a monogram).
- Optionally create an empty plan for the next month (`<id>--YYYY-MM`, `posts: []`, `todos: []`).
- Validate, then push: `node scripts/db-push.mjs --client <id>` + ArtifactData batch.
- If this is the first real client and the user wants the demo gone, ask before
  deleting `diya-dusk` / `pao-republic` (delete their posts, plans and client docs in one batch).
- Set `settings.defaultClientId` to the new client if the user asks.

## 4. Finish
Give the page link with `#plan` and tell them the next step: `/analyze-feed`
(if they have data) then `/plan-month <Month YYYY>`.
