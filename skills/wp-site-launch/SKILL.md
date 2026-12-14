---
name: wp-site-launch
description: "Use when taking a rebuilt or migrated WordPress site live on its real domain, replacing an old platform (Drupal, another CMS, another host): planning the go-live, the content freeze and final catch-up import, domain verification and DNS cutover, SSL, the host rewrite in the database, redirects from old URLs, outgoing email, post-launch checks, and the first week of fixes. Distilled from a Drupal-on-Pantheon to WordPress-on-WP-Engine launch."
compatibility: "WordPress 6.x/7.x (written against 7.2) with WP-CLI over SSH on the target host. Host-specific notes cover WP Engine (domains, SSL, edge redirects, mailer) and Pantheon/Terminus (old Drupal 7 site); the procedure applies to any host and DNS provider."
license: MIT
metadata:
    author: georgestephanis
    version: "1.1"
    written: "2026-12-14"
    written_against:
        wordpress: "7.2"
        wp-cli: "3.0.1"
---

# WordPress Site Launch (Domain Cutover)

## When to use

Use this skill when a WordPress site that has been built or migrated on a temporary host name (`*.wpenginepowered.com`, `*.kinsta.cloud`, a staging domain) is about to replace a live site on the real domain. Typical triggers:

- "We're launching this weekend": plan the runbook, who does what, and the rollback.
- A replatform from Drupal, Joomla, a SaaS CMS or a static site, where old URLs, files and member data must keep working.
- A host move of an existing WordPress site, where the domain stays and only DNS and the stored host change.
- The week after launch, when the client starts reporting things that "worked on the old site".

Related skills:

- Building and running the data import itself: `wp-importing` (this skill covers only the final catch-up run and its checks).
- Deployment pipeline for the code: `wp-github-deploy`.
- WP Engine portal actions by API (domains, SSL, cache purge, backups): `wpengine-api`.
- WP-CLI on the old Pantheon site: `terminus-wp-cli`.

## Inputs required

- **Every domain and subdomain** that serves the old site today, which one is primary, and who can edit each DNS zone (the registrar login is often the client's, not yours).
- **Access to the new host's portal** for adding domains and issuing certificates, and SSH with WP-CLI on the new site.
- **Access to the old platform** to freeze it, export from it, and point DNS back at it if needed.
- **A decision-maker on the client side** for the launch window, the content freeze, and which address site email should come from and go to.
- **Old-site traffic data** (server logs, analytics) for the redirect map.
- **A place to publish the runbook** the client can read, with owners per step (you, the developer, the client).

## Procedure

### Phase 1: Inventory, at least a week out

Read-only checks, written into the runbook as "where things stand". See [references/pre-launch.md](references/pre-launch.md).

- Domains and DNS: every zone, current records and TTL, AAAA and CAA records, MX/SPF/TXT records that must survive, and whether each zone is with the same registrar.
- What the new site stores as its host: `siteurl`/`home`, `WP_HOME`/`WP_SITEURL` constants, and a `wp search-replace --dry-run` count against the temporary host. Record that count; it is the sanity check on launch night.
- Hard-coded hosts in theme and plugin code, and in anything outside WordPress that calls the site (API clients, app passwords, webhooks, feeds).
- Integrations tied to the domain: API keys restricted by referrer, OAuth redirect URIs, payment and webhook callbacks, per-domain licences, analytics and tag manager settings.
- Features that break once pages are edge-cached: nonces, per-user content and form tokens on public pages.
- What happens to the temporary host after launch: redirect it, or keep it noindexed for admin access only.
- Email: which address the site sends from and to, and whether those mailboxes exist (check MX), plus the client's DMARC policy (see Phase 6). Send a test reset through the client's own mail filter.
- Search engines: `blog_public`, robots.txt on both hosts, sitemap.

### Phase 2: Redirects and old files, before launch

Old URLs are the biggest launch-day risk to traffic. Build the map from real traffic, not from the sitemap. See [references/pre-launch.md](references/pre-launch.md#redirects).

- Pull 30-60 days of old-site traffic, rank the paths, and map every path with real hits.
- Host-agnostic page redirects in WordPress (Redirection plugin); file and pattern rules at the edge if the host supports them.
- Copy every file the old site served that the migration didn't bring, and redirect old file paths to it.
- Redirects to pages still in draft: point them at `/?p=ID` so they start working when the page is published and can't loop.
- Never put a host name in a redirect target, so nothing changes at cutover.
- Cover old admin, login and feed URLs, mixed-case paths, and trailing-slash variants.

### Phase 3: Domains, certificates and the freeze plan, days before

- Add every domain to the new host and get it verified (usually TXT records) **before** launch day, so certificates can be issued minutes after DNS moves.
- Configure the non-primary names to redirect to the primary, keeping the path.
- Agree the window and a content freeze on the old site with the client: anything written there after the final export is lost.
- Prepare the freeze as a reversible switch (remove write permissions, a read-only module), not maintenance mode, which takes the old site down before DNS has moved.
- Script the night: a `check` / `backup` / `rewrite` / `finish` / `postcheck` set, each read-only or dry run by default. See [references/cutover-night.md](references/cutover-night.md).

### Phase 4: Cutover

In order. Details and commands in [references/cutover-night.md](references/cutover-night.md).

1. Freeze the old site, and confirm the freeze from a non-staff account.
2. Final export and catch-up import. Run **every** step of the importer, not only the record types that changed, and check each step's output before moving on.
3. Database backup on the new host, outside the web root.
4. DNS switch (usually done by the client at the registrar), including AAAA records. Wait for DNS and certificates.
5. Rewrite the stored host (`wp search-replace` with a dry-run count compared against Phase 1), unless the host's "set primary domain" action already did it. Check before running it twice.
6. SEO plugin reindex, then flush the object cache, page cache and edge/CDN cache.
7. A second database backup, after the rewrite.
8. Force HTTPS once certificates are active. Not HSTS: that waits a week.

### Phase 5: Post-launch checks, the same hour

Run the scripted checks, then the by-hand ones. See [references/post-launch.md](references/post-launch.md).

- Every name 301s to `https://primary/` keeping the path; old URLs and old file links land; robots.txt and sitemap are the real ones; no rows still link to the temporary host.
- Log in as a real member, trigger a password reset, submit each form that notifies someone, and confirm each email arrives, from the right sender, with links on the real domain.
- Analytics shows real-domain visits; the 404 log, uptime and certificate monitoring are on.

### Phase 6: The first week

Expect the client to find things. Most of them fall into a few known patterns: email nobody receives, link scanners breaking emails, records the catch-up import put in the wrong state, statuses the new site hides, old URLs the traffic sample missed (watch the 404 log), and spam once the domain is live. After the week: HSTS, and retiring the old site. Work through [references/post-launch.md](references/post-launch.md#first-week) proactively rather than waiting for the reports.

## Verification

Launch is done when all of the following hold:

```bash
# DNS and certificate on the new host, IPv4 and IPv6
dig +short example.org; dig +short AAAA example.org             # no old-host addresses
curl -sI https://example.org/ | head -1                          # 200

# A post-cutover backup exists
ls -l _wpeprivate/backups/ | tail -3                            # or the host's backup list

# Every other name redirects to the primary, keeping the path, ending on https
curl -sIL https://www.example.org/some/path | grep -iE '^(HTTP|location)'

# Nothing stored still points at the temporary host (GUIDs aside): expect 0 replacements
wp search-replace '//temp-host.example' '//example.org' --skip-columns=guid --report-changed-only --dry-run
wp option get siteurl && wp option get home

# Real robots.txt and sitemap on the real domain
curl -s https://example.org/robots.txt
curl -s https://example.org/sitemap_index.xml | head
```

Plus, by hand: a member login, a password reset that arrives and works from the client's own mail system (not just Gmail), one submission of each notifying form, and the top 20 old URLs from the traffic data.

## Failure modes

- **The catch-up import silently skipped steps.** A wrapper script ran the main record types but not the follow-up steps (ID backfills, private files, linking). Members report missing attachments days later. Make each step's success check strict, and fail the run when one doesn't pass.
- **New applications imported as blocked.** The old platform's "unapproved" state was mapped onto the new site's "blocked" or "suspended" state, or matched by name onto an old lapsed record. Check every account created on the old site since the main import.
- **Notifications go to a mailbox that doesn't exist.** The old site's "site email" setting had no mailbox behind it (no MX). Check MX for every address the site sends to.
- **Site email quarantined.** The site sends _from_ the client's own domain, which publishes DMARC `p=quarantine` or `p=reject`, through a relay that domain doesn't authorise. Send from the site's domain (`no-reply@`) with a `Reply-To` of the client's address.
- **Password reset links broken by link scanners.** A URL wrapped in `<angle brackets>` gets the closing `>` swallowed by rewriting scanners (EdgePilot, Safe Links, Mimecast). Send bare URLs on their own line.
- **Records invisible to their owners.** The new site stores some state as a post status (draft) that portal queries leave out, where the old site showed it. Compare what the old member pages listed with what the new queries return.
- **Things public that shouldn't be.** An old-site visibility flag (such as "do not list") was imported as data but never applied to the public queries.
- **Wrong order in admin lists.** Imported records all carry the import date. Preserve the source's created and changed dates, including for records added in the catch-up import.
- **Redirect chains that end on http.** Edge redirect rules written before HTTPS was forced emit `http://` targets.
- **IPv6 visitors still reach the old site.** AAAA records weren't changed with the A records.
- **Integrations fail silently.** Maps, captchas, social login, payment callbacks or licences were tied to the old host. They show up as "the map is blank" or "payments aren't confirming" days later.
- **Public features break once cached.** A nonce or per-user token in an edge-cached page. It works for the developer, logged in, and fails for visitors.
- **Staff can't log in.** Saved browser passwords are tied to the temporary host. Tell staff in the launch email, and test the reset flow from their mail system.

## Escalation

Stop and ask a human when:

- DNS is on the new host but certificates haven't issued within the host's stated time. Decide together whether to roll DNS back.
- The search-replace dry-run count differs much from the Phase 1 count, or the host's own primary-domain switch has already rewritten some rows.
- The catch-up import reports anything other than the expected counts, or touches records edited on the new site since the main import.
- An email setting would make the site send from an address on a domain you don't control.
- Any change would make data public that wasn't public on the old site, or hide data members could see there.
- The client asks to decommission the old site. Keep it, and its DNS records written down, for at least a week as the rollback path.
