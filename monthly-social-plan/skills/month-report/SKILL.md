---
name: month-report
description: Report on a finished month — planned vs posted, each post's real reach/saves/shares against the client's average, pillar and format results, and what to change next month. Use for "/month-report December 2026", "how did last month do".
---

# /month-report [Month YYYY] [client]

Read `../../reference/rules.md` (no invented numbers — this command lives or dies by it)
and `../../reference/data-sync.md`.

1. Pull. Ask for the month's export (same as /analyze-feed). Without it, report only
   planning facts (planned vs posted, approvals, change requests, on-time) and say results
   need data.
2. `node scripts/month-report.mjs --client <id> --month YYYY-MM --file .live/imports/<file> --save`
   — matches results to planned posts by date/format, compares each with the pre-month
   average for its format, and stores `post.actual` and `plan.report`.
3. Read the JSON and write for the user (and into `plan.report.summary`, a short string):
   - Delivered: planned / posted / skipped, with why if known.
   - Top 3 and bottom 3 posts with the numbers; what they had in common.
   - Pillars and formats: which pulled weight (with sample sizes).
   - 3 concrete changes for next month (they feed /plan-month).
   - Missing results listed, not guessed.
4. Also append the month's real posts to `client.recentPosts` (re-run analyze-feed with
   `--save` on a combined export) so next month's plan learns from them.
5. Validate, push the plan and client, link `#plan` on that month.
