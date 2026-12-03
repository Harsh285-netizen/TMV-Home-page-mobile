# Data sync: how every command reads and writes the live plan

The live page (URL in `config.json` → `artifactUrl`) keeps its data in the
artifact's shared database. `data/bundle.json` is the working copy that the
scripts edit and validate. **Every command follows the same three steps.**
Run all commands from the plugin folder (`monthly-social-plan/`).

## 1. Pull (always first: the client or the team may have changed things on the page)

Use the `ArtifactData` tool with `url` = `artifactUrl`, `out_dir` = `.live/dump`:

1. `rm -rf .live/dump .live/listings && mkdir -p .live/listings`
2. `list` collection `settings`
3. `list` collection `clients`
4. `list` collection `plans` (page with `query.cursor` while there is a `next_cursor`)
5. For each plan you will touch (at least the target `<clientId>--<YYYY-MM>`;
   for a full refresh, every plan id from step 4): `list` collection `plans/<planId>/posts`
6. After **each** read, save the exact text the tool returned with the Write tool as
   `.live/listings/<n>.txt` (n = 1, 2, 3…). Those lines carry each document's
   `version`, which pinned writes need.
7. `node scripts/db-pull.mjs` → rebuilds `data/bundle.json` and `.live/versions.json`.

A plan whose posts you did not list keeps its posts from the previous
`data/bundle.json` (db-pull prints which). Only push plans whose posts you
listed in this pull.

## 2. Edit and check

- Change `data/bundle.json` (Edit tool, or a short node script for many posts).
- Set `updatedAt` (ISO timestamp) on every post you change.
- `node scripts/validate.mjs data/bundle.json` must pass. Fix every error.

## 3. Push (this is "republishing" the page: it updates live for everyone)

1. `node scripts/db-push.mjs --client <id> --month <YYYY-MM>` (add
   `--posts id,id --posts-only` to send only some posts; add `--no-client` to skip the client doc;
   plain `--client <id>` sends the client and all its plans).
2. For each `.live/batch-N.json`: call `ArtifactData` `action: "batch"` with
   `url` and `writes` = that file's array (copy it in; `file_path` entries stay as they are).
3. If a batch fails because a document changed since the pull (version
   mismatch), someone edited it on the page meanwhile: pull again (step 1),
   re-apply your change on top of theirs, and push again. Never overwrite a
   client's approval or change request.
4. Tell the user what changed and give the page link.

The page HTML itself only needs re-publishing (Artifact tool, `file_path`
`app/index.html`, `files` app.js / renderer.js / seed.json) when the code in
`app/` changes, not when data changes.

## Ids and shapes

- Client id: kebab-case slug of the brand (`diya-dusk`). Plan id: `<clientId>--<YYYY-MM>`.
- Post id: `p-<MMDD>` from its first planned date, plus `-b`, `-c` for a second post on that day. Ids never change when a post moves.
- Statuses: `draft` → `awaiting` (sent to client) → `approved` | `changes` → `scheduled` → `posted`.
- The schema is `schema/schema.json`; `data/demo-source.mjs` is a full worked example.
