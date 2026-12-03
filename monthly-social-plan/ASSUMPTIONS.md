# Assumptions and defaults

1. **Sample data is fictional.** "Diya & Dusk" (@diyaanddusk) and "Pao Republic" are made-up brands with made-up numbers, marked `demo: true`, so the page has something to show. Real clients start with no stats.
2. **Feed data comes from exports or screenshots you provide.** Claude can't log in to Instagram; there is no Instagram API connection. "Studying the feed" = `/analyze-feed` on a Meta Business Suite / Planoly / Later export or transcribed screenshots.
3. **Schedulers get a CSV + media ZIP, not an API push.** Planoly, Meta Business Suite and Buffer imports differ and change; the CSV has Date, Time, Caption (with hashtags), Media filenames, First comment, Format, Pillar, Title, Auto-post=off. Times are Asia/Kolkata.
4. **Designs are rendered by a built-in canvas renderer** in the brand's colours and Google Fonts (cover, content, CTA, single, story, reel cover layouts), with uploaded photos when given. "Design tool link" opens the in-page Design editor; Canva/Figma links can be pasted per post.
5. **Reel Studio is the page's reels section** (status idea → scripted → shot → edited → ready, shot list, clip uploads, notes). Video editing itself happens in your editor of choice.
6. **Client access** = sharing the artifact with the client as Contributor. Clients see the client view (approve / request changes) only; agency controls are hidden. Only people with edit access can change clients and settings.
7. **Status flow:** draft → awaiting (sent) → approved / changes → scheduled → posted.
8. **Month size:** 16–20 feed posts (from posts-per-week), stories extra.
9. **Key dates:** fixed and rule-based dates are computed; lunar festival dates (Diwali, Holi, Eid, Sankranti…) are best-known values flagged "verify" and checked by web search before use.
10. **Captions** default to English; Hinglish is Roman-script code-switching, per client or per request.
11. **Uploads:** up to 20 MB per file on the live page; in local/offline mode images ≤ 1.5 MB are stored in the browser.
12. **"Republish"** for data means writing to the page's shared database (live for everyone at once); the page code is only re-published when `app/` changes.
13. **Route names:** Settings lives at `#setup` because claude.ai reserves `#settings`.
14. **Agency name** "Finomes", city Mumbai, team display name "Finomes Team" — change in Settings.
