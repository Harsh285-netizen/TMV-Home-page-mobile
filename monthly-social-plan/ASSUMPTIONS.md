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

## Online version (WordPress plugin)

15. **Built as a WordPress plugin** because the site is already on Hostinger WordPress. A separate WordPress install on `plan.finomes.com` is recommended, so client logins stay off the main website. It also works on the main site at `/plan/`.
16. **Logins are WordPress accounts.** The team = Administrators, Editors and the "Social Plan team" role. Clients get the "Social Plan client" role linked to one or more brands. Clients never see wp-admin or the admin bar.
17. **Clients see only what was sent to them:** their own brands, no drafts, no internal to-dos. The server lets them do three things only: approve, undo an approval, and add a change request (stamped with their name). Everything else is refused with 403.
18. **Live updates use polling** every 4 seconds while the page is open (30 s in a background tab), because shared hosting has no websockets. Every write names the version it last saw, so two people can't silently overwrite each other.
19. **Notifications are digests:** changes within a 3-minute window (adjustable) go out as one email/WhatsApp per person. Clients hear about: posts ready for review, changes made, scheduled, live. The team hears about: approvals, undone approvals, change requests.
20. **WhatsApp needs a pre-approved template** (`plan_update`, 4 variables) on Meta Cloud API, Interakt or AiSensy. Meta's per-conversation fees apply. Provider API formats were implemented from their public docs; the "Send test WhatsApp" button confirms yours works.
21. **Email goes through WordPress (`wp_mail`).** For inbox delivery, use WP Mail SMTP with a Hostinger mailbox (smtp.hostinger.com, SSL 465).
22. **Uploads go to the WordPress Media Library** (images and videos only, size limit in settings). Exported PNGs are made in the browser, which needs the images on the same domain. A media-offload/CDN plugin that moves images to another domain would block that.
23. **Claude connects with a WordPress Application Password** for a team user. The password is kept in `.live/wp-credentials.json` (git-ignored) or entered through the session's credential form.
