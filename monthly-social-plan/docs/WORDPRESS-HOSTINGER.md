# Put the Social Plan online on your Hostinger WordPress

When it's set up, your team and your clients open **https://plan.finomes.com**
(or whichever address you pick), log in with their own accounts, and work on
the same plans live. Clients see only their own brand and only the posts you
have sent to them. They get an email (and WhatsApp, if you connect it) when
posts are ready, when their changes are made, and when posts are scheduled.

Plan on about 45 minutes. You need hPanel access and the plugin file
**`dist/finomes-social-plan.zip`** from this repository.

---

## 1. Create the subdomain and install WordPress (10 min)

A separate WordPress just for the plan is recommended. It keeps client logins
away from your main website, and the plan becomes the home page.

1. **hPanel → Domains → Subdomains**: create `plan` under `finomes.com`.
2. **hPanel → Websites → Add website → WordPress**: install it on
   `plan.finomes.com`. Use a strong admin password, and don't install the
   suggested extra themes or plugins.
3. **hPanel → Security → SSL**: make sure SSL is active for `plan.finomes.com`
   (it can take a few minutes).

*Prefer your main site instead?* Install the plugin there. The plan opens at
`finomes.com/plan/`, and you skip step 3.3 below.

(Hostinger renames menus from time to time. If a label differs, search hPanel
for "Subdomains", "WordPress" or "SSL".)

## 2. Install the plugin (5 min)

1. Log in to `https://plan.finomes.com/wp-admin`.
2. **Plugins → Add New → Upload Plugin** → choose `finomes-social-plan.zip` →
   **Install Now** → **Activate**.
3. **Settings → Permalinks** → choose **Post name** → **Save**.
4. **Social Plan → Settings**:
   - Agency name: `Finomes`.
   - Tick **Use as the home page** (only on the dedicated subdomain).
   - Largest upload: 50 MB (see section 7 to allow bigger reel clips).

Open **Social Plan → Start**. The checklist shows what is left.

## 3. Email that lands in the inbox (10 min)

WordPress's built-in mail often goes to spam. Send through a real mailbox:

1. **hPanel → Emails**: create `hello@finomes.com` (or `plan@finomes.com`).
2. In WordPress: **Plugins → Add New** → search **WP Mail SMTP** → Install → Activate.
3. In its setup wizard, choose **Other SMTP**:
   - Host `smtp.hostinger.com`, encryption **SSL**, port **465**
   - Authentication on, username = the full mailbox address, password = the mailbox password
   - From email = the same address, From name = `Finomes`
4. **Social Plan → Notifications**: set From name/address to match, and (optionally) a
   team inbox. Press **Send test email**.

## 4. WhatsApp (optional, 1–3 days for approvals)

WhatsApp only lets businesses message people with **pre-approved templates**.
Pick one provider:

| Provider | Good for | What you enter in Social Plan → Notifications |
|---|---|---|
| **Interakt** or **AiSensy** | Easiest in India; they handle Meta onboarding | API key (AiSensy also needs a campaign name) |
| **Meta Cloud API** | No middleman; you set up Meta Business yourself | Phone number ID + permanent access token |

1. Connect your business WhatsApp number in the provider.
2. Create a **Utility** template named `plan_update` in English with exactly this text:
   ```
   Hi {{1}}, there's an update on {{2}}'s Instagram plan: {{3}}. Open your plan here: {{4}}
   ```
   (AiSensy: then create an **API campaign** on it and note the campaign name.)
3. Once approved, choose the provider in **Social Plan → Notifications**, paste the keys, save,
   and press **Send test WhatsApp** to your own number.
4. Add each person's WhatsApp number under **People**.

Each message costs a small per-conversation fee from Meta/the provider.

## 5. Add your team and clients (5 min)

**Social Plan → People → Add a person**:
- **Team member**: sees every client and edits everything.
- **Client**: tick the brand(s) they may see. They see only posts you sent for approval, and can only approve or request changes.

Each new person gets an email to set their password, then logs in at your plan address.
Use **Resend login** if they lose it, and **Remove access** when someone leaves.

## 6. Bring over what's on the claude.ai page (2 min)

1. On the claude.ai page: **Settings → Download backup (.json)**.
2. In WordPress: **Social Plan → Claude & data → Import backup**.

(Or open the plan and press **Load sample client** to try things out first.)

## 7. Bigger uploads for reel clips (optional)

**hPanel → Advanced → PHP Configuration → PHP options**: raise `upload_max_filesize` and
`post_max_size` (e.g. 128M), then set the same limit in **Social Plan → Settings**.

## 8. Reliable timing for updates (optional)

Updates go out a few minutes after changes, using WordPress's scheduler. It runs whenever
someone has the plan open, which is usually enough. To make it run every 5 minutes no matter what:
1. **hPanel → Advanced → Cron Jobs**: add `wget -q -O - https://plan.finomes.com/wp-cron.php >/dev/null 2>&1` every 5 minutes.
2. Add `define('DISABLE_WP_CRON', true);` to `wp-config.php` (hPanel → File Manager).

## 9. Connect Claude (so /plan-month, /revise, /export write to the site)

1. In WordPress: **Users → Profile → Application Passwords**. Name it `Claude` → **Add** → copy the password.
2. In this repository's `monthly-social-plan/config.json` set:
   ```json
   "backend": "wordpress", "wpUrl": "https://plan.finomes.com", "wpUser": "<your WordPress username>"
   ```
3. Start a Claude Code session and run any command. Claude asks for the
   Application Password securely and keeps it out of the repository.
   You can revoke it on the same Profile screen at any time.

## 10. Day-to-day

- **Hostinger backups** cover the site (hPanel → Files → Backups). The plan page's
  **Settings → Download backup** gives you a portable copy too.
- **Updating the plugin:** upload the new zip (Plugins → Add New → Upload). WordPress
  offers to replace the current version. Your data is kept.
- **Security:** clients are restricted by the server, not just hidden buttons. Give
  everyone strong passwords. A two-factor plugin (e.g. "Two Factor") is a good idea for the team.
