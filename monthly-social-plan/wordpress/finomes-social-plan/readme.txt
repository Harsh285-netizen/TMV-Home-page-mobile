=== Finomes Social Plan ===
Contributors: finomes
Tags: instagram, social media, content calendar, approvals, agency
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Monthly Instagram content plans for agency clients, with team and client logins, approvals, and email / WhatsApp updates.

== Description ==

* The planning page at /plan/ (or as the home page): calendar, Instagram grid preview, post-by-post review, Reel Studio, requests inbox, exports for Planoly / Meta Business Suite / Buffer.
* Team members see every client. Each client logs in and sees only their own plans, and only posts sent for approval. Clients can approve or request changes, nothing else; the server enforces it.
* Live: everyone's changes appear within seconds.
* Clients and the team get one digest per batch of changes by email, and by WhatsApp through Meta Cloud API, Interakt or AiSensy.
* Claude's commands read and write the plan through the REST API with an Application Password.

== Installation ==

1. Plugins → Add New → Upload Plugin → choose finomes-social-plan.zip → Install → Activate.
2. Settings → Permalinks → "Post name" → Save.
3. Social Plan → People: add your team and client logins.
4. Social Plan → Notifications: email sender, and WhatsApp if you use it.
5. Open the plan from the Social Plan menu.

== Changelog ==

= 1.0.0 =
* First release.
