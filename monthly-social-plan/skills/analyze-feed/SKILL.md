---
name: analyze-feed
description: Study a client's last 60–90 days of Instagram results from an export or screenshots, find what works (formats, hooks, days/times, pillars) and save the posts and evidence-backed insights to the client. Use for "/analyze-feed", "what's working on <client>'s feed", "analyse their Instagram".
---

# /analyze-feed [client]

Read `../../reference/rules.md` (rule 1 above all) and `../../reference/data-sync.md`.

## Data you need (ask if you don't have it)
Best: a CSV/XLSX export from Meta Business Suite (Insights → Content → Export
data, last 90 days, posts + reels) or Planoly/Later analytics export.
Also fine: screenshots of Instagram Insights per post; transcribe them into a
CSV with columns `date,time,format,title,reach,likes,saves,shares,comments`
and show the user the table to confirm before using it.
Without numbers you can still describe the grid visually (colours, faces,
formats) — say clearly that it is qualitative.

## Steps
1. Pull (data-sync step 1).
2. Put the file in `.live/imports/` (XLSX: convert to CSV first).
3. `node scripts/analyze-feed.mjs --file .live/imports/<file> --client <id> --days 90`
   and read the JSON: byFormat, byTimeOfDay, byWeekday, top5, bottom3, missingMetrics.
4. Write 4–6 insights into `client.insights` (array of strings). Each insight:
   - states a pattern **with the numbers that show it** ("Carousels averaged 412 saves
     vs 96 for single images (8 vs 9 posts)"),
   - says what to do about it in the plan,
   - flags small samples. Nothing that the numbers don't show.
5. Fill `postingFrequency.bestTimes` only from the data (e.g. two most reliable slots);
   otherwise leave it as the client stated.
6. Save the posts: re-run with `--save --source "<what it was, date>"` — this sets
   `recentPosts`, `dataSource`, `analyzedAt`, `demo:false`.
7. Validate, then push the client doc: `node scripts/db-push.mjs --client <id> --client-only` + the batch.
8. Tell the user the 3 strongest findings in plain words, with the link to
   `#grid` (the phone preview now shows their real posts).
