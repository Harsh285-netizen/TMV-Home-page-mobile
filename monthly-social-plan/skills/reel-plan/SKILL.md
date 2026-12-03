---
name: reel-plan
description: Turn a month's reel ideas into shoot-ready plans — hook, shot list with timings, on-screen text, b-roll, audio direction, cover — and move them through Reel Studio. Use for "/reel-plan", "plan the reels", "shot list for <reel>".
---

# /reel-plan [month] [post ids]

Read `../../reference/rules.md` and `../../reference/data-sync.md`.

1. Pull. Pick reels (`format: "reel"`), given ids or all with `reelStatus` idea/scripted.
2. For each reel:
   - Hook in the first 1.5 s (visual + on-screen text); total 7–30 s.
   - `shotList`: 4–8 clips `{clip, seconds, shot, onScreenText, broll}`; seconds add up
     to the target length; shots the client can film on a phone in their space.
   - `audio`: direction (voiceover script, original sound, or "trending sound in-app with a
     <mood> beat") — never claim a specific track is trending.
   - Cover slide (`layout: "reelcover"`, 1080×1920): 3–6 word title.
   - Caption via the write-captions rules.
   - `reelStatus`: `scripted`; add checklist items for props, location, talent.
   - `reelNotes`: lighting, framing (9:16, keep text in the centre 4:5 safe area).
3. Validate, push. Point the user to `#reels` (Reel Studio): they upload clips there,
   move status idea → scripted → shot → edited → ready, and approve the shot list.
