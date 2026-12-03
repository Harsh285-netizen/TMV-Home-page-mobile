---
name: plan-month
description: Plan a client's month of Instagram content — 16–20 fully written posts (carousels, single images, reels, stories) spread over the month around key dates and pillars — and publish it to the live page for approval. Use for "/plan-month January 2027", "plan next month for <client>".
---

# /plan-month [Month YYYY] [client]

Read `../../reference/rules.md` and `../../reference/data-sync.md`.

## 1. Inputs
1. Pull. Pick the client (ask if more than one and none named). Month defaults to next month.
2. Read the client: brand kit, voice, audience, offer, pillars, postingFrequency,
   insights, recentPosts, admired accounts.
3. If a plan for the month already has posts, ask: add to it, or replace drafts only.
   Never delete approved, scheduled or posted posts.
4. `node scripts/key-dates.mjs --month YYYY-MM` — verify every VERIFY date
   by web search before using it; pick the ones that fit the brand (skip the rest).
5. Ask the user (one message) for anything that month-specific you don't know:
   launches, offers and their dates, events, stock, things to avoid. Mark unknown
   facts `[CONFIRM: …]` rather than guessing.
6. Look at last month's plan report and change requests (patterns in what the client rejected).

## 2. Shape the month
- Count: `postsPerWeek × weeks`, clamp to 16–20 feed posts (stories extra, 0–4).
- Mix by pillar shares (±1 post). Format mix: lean on what `insights` show works;
  with no data default ≈ 40% carousels, 30% reels, 25% single, plus stories for launches/sales.
- Spread: no two feed posts on the same day unless it's a launch; no pillar three days running;
  key-date posts on (or 1–2 days before) the date; launches get a teaser → launch → proof → last-call arc.
- Times: `bestTimes` from data, else the client's preferred times.
- Grid: alternate dark/light covers and formats so the 3-column grid looks balanced.

## 3. Write every post completely (no placeholders)
For each post fill all schema fields (see a Diya & Dusk post in `data/demo-source.mjs`):
`id` (p-MMDD), `date`, `time`, `format`, `pillar`, `title`, `hook`, `concept`
(what we see and why it works), `why` (the strategy reason — cite an insight only if it exists),
`inspiredBy` (a real admired account or a named pattern; never a fake post),
`slides` (carousel 5–10 with text "Heading\nBody", single = 1, story = 1–3, reel = 1 cover),
`caption` (brand voice, hook first, value, one CTA), `hashtags` (3–5), `firstComment`,
`checklist` (3–5 production tasks: photos to shoot, facts to confirm), reels: `shotList`
(4–8 clips with seconds, shot, on-screen text, b-roll), `audio` (a type of sound or a trending
style — say "pick a trending sound in-app" rather than naming a track you can't verify),
`reelStatus: "idea"`. `status: "draft"`, `changeRequests: []`, `updatedAt`.
Also set the plan's `todos` (deadlines: client approval, shoot day, schedule-by) and
`status`.

## 4. Check, publish, hand over
1. `node scripts/validate.mjs data/bundle.json` — fix everything.
2. Push: `node scripts/db-push.mjs --client <id> --month YYYY-MM` + each batch.
3. Optionally run /design-posts for the cover images, then /write-captions in Hinglish if asked.
4. Tell the user: count by format and pillar, the key dates used (and verified), open
   `[CONFIRM]` items, and the link `#plan`. When they're happy, they press
   "Send for approval" on the page (sets drafts to awaiting) — or ask you to do it.
