---
name: revise
description: Apply a requested change to a post — from the client's change request on the page or the user's note — rewrite it, resolve the request with a reply, and send it back for approval. Use for "/revise p-0107 'make it warmer'", "handle the change requests", "fix what the client asked".
---

# /revise [post id] "note"

Read `../../reference/rules.md` and `../../reference/data-sync.md`.

1. Pull (the client's latest requests are on the page, so this is essential).
2. Find the work:
   - With a post id + note: that post; the note is the instruction.
   - Without: every post with `status: "changes"` or an unresolved `changeRequests` entry
     (the page's Requests inbox). List them to the user first.
3. For each request, read the note literally and change only what it asks (caption, slides,
   date, format, shot list…). If it's ambiguous, ask the user before rewriting. If it asks
   for a fact you don't have, ask.
4. Update the request: `resolved: true`, `resolvedAt`, `reply` (one line saying what changed,
   addressed to the client), `by: "Finomes"`. Set the post `status: "awaiting"`, `updatedAt`.
   If the date moved, set `movedFrom` to the old date (unless already set).
5. Re-render the post to check if slides changed (`scripts/render.mjs --posts <id>`).
6. Validate, push those posts (`--posts <ids> --posts-only`). If a batch fails on version,
   the client acted again — pull, re-apply, push.
7. Summarise each change in one line, link `#requests`.
