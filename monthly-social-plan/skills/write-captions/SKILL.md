---
name: write-captions
description: Write or rewrite Instagram captions, hashtags and first comments for a month's posts in the client's voice — English by default, Hinglish on request. Use for "/write-captions", "/write-captions hinglish", "redo the captions for <post>".
---

# /write-captions [month] [english|hinglish] [post ids]

Read `../../reference/rules.md` and `../../reference/data-sync.md`.

1. Pull. Language: argument, else `brandKit.hinglish ? hinglish : english`.
2. Skip approved/scheduled/posted posts unless the user names them.
3. For each post write:
   - **Hook line** (≤ 125 chars, shows before "more"): a promise, question or tension.
   - **Body:** 2–5 short paragraphs or a tight list; specific, sensory, useful. Line breaks for skimmers.
   - **One CTA** matching the post's job: save, share, comment a word, DM, link in bio, visit store.
   - Facts only from the client data; unknowns become `[CONFIRM: …]` + a checklist item.
   - `hashtags`: 3–5, specific (place, niche, brand tag), no banned/generic tags.
   - `firstComment`: extra value, a question to spark replies, or product links info.
   - **Hinglish:** Roman script, natural Mumbai code-switching (e.g. "Thoda slow karo, January hai"),
     English for product names and CTAs, no stereotypes, no forced slang. Keep it readable for
     non-Hindi followers.
4. Keep the post's `hook` field in sync with the caption's first line.
5. Validate, push the changed posts, list what changed, link `#plan`.
