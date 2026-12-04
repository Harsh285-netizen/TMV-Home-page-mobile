# Data sync: how every command reads and writes the live plan

**First check `config.json` → `backend`.**

## If `backend` is `"wordpress"` (the plan runs on your WordPress site)

The site is `config.json` → `wpUrl`; the login is `wpUser` plus a WordPress
Application Password kept in `.live/wp-credentials.json` as
`{"password": "…"}` (git-ignored). If that file is missing, ask the user to
create an Application Password (WordPress → Users → Profile → Application
Passwords, name it "Claude") and give it to you. In a cloud session, prefer
`request_credential` for the site's host (type `basic`) so the password never
appears in chat. Never write the password anywhere else.

1. **Pull:** `node scripts/wp-sync.mjs pull` → `data/bundle.json` (+ versions).
2. **Edit and check:** as in section 2 below.
3. **Push:** `node scripts/wp-sync.mjs push <args>`, where `<args>` are exactly
   the arguments a skill gives to `db-push.mjs` (`--client`, `--month`,
   `--posts`, `--posts-only`, `--client-only`, `--no-client`). There is no
   ArtifactData step: the script writes to the site directly, only documents
   that changed, all or nothing.
4. If it reports a **Conflict**, someone changed that document on the page
   after your pull: pull again, re-apply your change, push again. Never
   overwrite a client's approval or change request.
5. Status changes you push (sent for approval, resolved requests, scheduled,
   posted) notify the client by email/WhatsApp automatically. Do not tell the
   client separately. Link the user to `wpUrl` + `/plan/` (or the address
   on the plugin's Start tab).

Everything below applies when `backend` is `"artifact"` (the claude.ai page).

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
