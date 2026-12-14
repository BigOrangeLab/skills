# Post-launch: the same hour, and the first week

## The same hour

Scripted (`postcheck.sh example.org db`):

- `https://example.org/` returns 200, with a valid certificate, and the page source has no temporary host.
- `http://`, `www.` and every other domain 301 to `https://example.org/`, keeping the path (`https://example.com/some/path` → `https://example.org/some/path`).
- A sample of old URLs from the traffic data, old file links (including names with spaces), and draft-page redirects.
- `/robots.txt` is WordPress's and `/sitemap_index.xml` lists real-domain URLs.
- Database rows still linking to the temporary host: zero, apart from GUIDs and non-link rows.

By hand:

- Log in as a real member (not an administrator) and walk the portal.
- Trigger a password reset to an address on the **client's** mail system, not only your own Gmail. Corporate mail runs link scanners that rewrite URLs, and that's where reset links break.
- Submit every form that notifies someone. Check the email arrives, at a mailbox someone reads, from the expected sender, with links on the real domain.
- Generate any PDFs, letters or certificates the site builds. They often load logos or signatures by absolute URL.
- Search Console: verify the domain property and submit the sitemap. Usually the client's job, so put it in the launch email.
- Analytics: real-time view shows visits on the real domain, and the conversion events fire.
- Turn on the redirect plugin's 404 log (Redirection: Options → "404 logs"), and set up uptime and certificate-expiry monitoring for the real domain.

Then send the client the launch email: what's live, what to expect (cached old pages for a few minutes), how to log in now (saved passwords are tied to the old host name, so they'll need a reset), and the open questions.

If the site has members, offer the client a short member-facing announcement too: the new address if it changed, that they'll need to reset their password, and where the main things moved. It heads off a wave of "I can't log in" emails.

## First week

Patterns from real launches. Check each one before the client reports it.

### Email nobody receives

- **`admin_email` and form notifications pointing at an address with no mailbox.** The old platform's "site email" setting is often an address nobody set up. Check MX for every receiving domain, and look at the email log for notifications that went nowhere since launch, so you can tell the client where to find them (form entries, pending comments, the admin screens).
- **Notifications still going to the agency.** Forms built during development often notify a developer's address. Point them at the client's address now.
- **Sending from the client's domain under strict DMARC.** Their domain publishes `p=quarantine`/`p=reject`, and the host's relay isn't in their SPF, so mail is quarantined. Fix: From `no-reply@<site domain>` with a site name like "Example Council", and `Reply-To` the client's address. In code: replace WordPress's default `wordpress@` sender with a `wp_mail_from` filter, replacing only the default so deliberate senders survive, and add a Reply-To in a `wp_mail` filter only when the message has none. In Gravity Forms, set each notification's From to `no-reply@`, and its Reply-To to the submitter's email field on staff notices, so staff can just hit Reply.
- **Staff notices replying to the site's own address.** "New registration" and "new item" notices sent to staff should carry a Reply-To of the member who triggered them.

### Links broken by mail scanners

Corporate mail filters (EdgePilot, Microsoft Safe Links, Mimecast, Proofpoint) rewrite every link. A URL wrapped in `<…>`, as old WordPress reset emails and many hand-written templates do, gets the closing `>` included, and the wrapped link fails with the scanner's own error page ("Error parsing link"). Send bare URLs on their own line. Also make sure single-use links (reset keys) are validated on submit, not on page load, because scanners open the link before the person does.

### Records in the wrong state after the final import

- New sign-ups and applications made on the old site in the last weeks are the most likely to be wrong. They hit code paths the bulk import rarely saw: unapproved accounts, returning members re-applying, applications matched by name onto old lapsed records. List every account created at the source since the main import and compare its state.
- When you correct a record's category or band, correct everything derived from it as well (dues or fees, labels, counts).
- Preserve the source's created dates, including on the catch-up import. Otherwise everything imported sorts as "created on import day", and new applications get buried in admin lists.

### Things members could see before and now can't, or the reverse

- **Hidden statuses.** If the new site models a member choice as a post status (a "don't list publicly" choice saved as `draft`), portal queries that list only `publish` and `future` hide the item from its own owner, and approval may never publish it. Compare what the old member pages listed (the old "my items" view usually had no status filter) with the new queries, and the new account summary counts with the list.
- **Visibility flags imported as data but never enforced.** An old-site filter (for example "do not list" excluded from the public directory view) that the new public queries don't apply. Read the old site's listing view filters (Drupal: the `views_display` options) and check each against the new query.

### Old URLs the traffic sample missed

Review the 404 log on days 1, 3 and 7. Redirect the paths with real hits, and ignore bot probes (`wp-login.php` variants, `.env`, `xmlrpc.php`). After a week or two, check Search Console's page indexing report for "Not found (404)" and "Redirect error" on old URLs.

### Spam and moderation

The domain going live brings spam within hours. Hold comments for moderation (`comment_moderation=1`) if the client doesn't want to moderate after the fact, clear out development test comments, and offer a spam filter.

### Admin conveniences that leaked to the public

Feedback widgets (Marker.io and the like) left on for every visitor, staging banners, debug output. Restrict them to administrators and editors.

### Staff access

Staff saved their passwords against the temporary host or the old platform. Expect "I can't log in" emails, and make sure the password reset email works from their mail system (see the scanner note above).

## After the first week

- **HSTS**: consider a `Strict-Transport-Security` header only after a week of stable HTTPS on every name, starting with a short `max-age`. Never on launch night. Once browsers have it, any subdomain without HTTPS becomes unreachable, and you can't take it back for them.
- **Retire the old site** once the client agrees and the rollback window has passed:
    1. Take a final export of its database and files to cold storage, and write down where.
    2. Remove the old host's DNS leftovers (verification TXT records, unused subdomains) and the domains from the old host's dashboard.
    3. Cancel the old hosting plan, and any services only it used (its SMTP account, CDN, monitoring).
- **Search Console**: if the domain itself changed (not just the platform), use the Change of Address tool from the old property once redirects are stable.

## Record it

Write each fix into the project's migration status or run history with the date, what changed on production, and the backup or log file. Update the project docs (`CLAUDE.md`) for anything that changes how the site works: the site's email addresses, mail sender, and redirects.
