---
name: export
description: Export a month's approved posts for scheduling — a Planoly / Meta Business Suite / Buffer CSV (auto-post off) plus a ZIP of 1080×1350 PNGs and caption .txt files; reels go to Reel Studio. Use for "/export", "export approved posts", "get the January posts ready for Planoly".
---

# /export [month] [client]

Read `../../reference/rules.md` and `../../reference/data-sync.md`.

1. Pull (approvals happen on the page).
2. Show the count: approved feed posts, stories, reels, and anything still awaiting or with
   changes. Ask whether to export approved only (default) or include others.
3. Refuse to export a post with `[CONFIRM` left in its caption; list them for the user.
4. If slides use uploaded photos, download them to `.live/assets/` (Artifact read with each
   asset id as `path`, `out_dir` `.live/assets`) and rename to `<assetId>.<ext>`.
5. `node scripts/export.mjs --client <id> --month YYYY-MM [--status approved]`
   → `out/export/<client>_<month>_<scheduler>.csv` and `.zip`
   (media/, captions/, README.txt). Check its warnings (missing photos, fallback fonts).
6. Hand the files to the user (SendUserFile with the ZIP and CSV) and give import steps:
   - **Planoly:** upload media/ to the grid, then use the CSV to paste captions & times; auto-post off.
   - **Meta Business Suite:** Planner → Create post per row, or Bulk upload (CSV) where
     available for the account; leave "Publish" unchecked / schedule manually.
   - **Buffer:** Create → Bulk import isn't caption+media for IG everywhere; add per post from the CSV.
7. Ask whether to mark the exported posts `scheduled` once they're in the scheduler; if yes,
   update statuses and push. (The page's "Export approved" button does the same in-browser.)
