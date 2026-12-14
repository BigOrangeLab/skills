# Pre-launch: inventory, redirects, domains

Everything here is read-only or reversible, and should be finished before the launch window is booked.

## Write the runbook first

Publish it where the client can read it, as a page with:

- **Where things stand**: a table of the facts below, each with the date it was checked.
- **Owners per step**: label each step with who does it: the developer, the agent, or the client. The client usually holds the registrar login, so the DNS steps are theirs.
- **Before launch**, **cutover**, **checks right after**, **if it goes wrong**, and **email**, in that order.
- The exact values they will type (TXT records, A/CNAME targets), in tables they can copy from.

Keep it current as facts change. A runbook that says "not run yet" at the bottom avoids confusion afterwards.

## Inventory

### Domains and DNS

```bash
for d in example.org www.example.org example.com www.example.com; do
  echo "== $d"; dig +short "$d"; dig +short CNAME "$d"
done
for d in example.org www.example.org; do echo "== $d AAAA"; dig +short AAAA "$d"; done
dig +short CAA example.org
dig +short MX example.org; dig +short TXT example.org; dig +short TXT _dmarc.example.org
dig example.org | grep -A1 'ANSWER SECTION'     # TTL
```

Record per name: current target, TTL, and its role after launch (primary, or redirect to primary).

- **AAAA (IPv6) records** pointing at the old host must be removed or replaced at cutover, along with the A records. Left behind, they send IPv6 visitors to the old site, and the new host's certificate validation can fail or flap.
- **CAA records** limit which certificate authorities may issue for the domain. If one exists and doesn't allow the new host's CA (often Let's Encrypt), certificates won't issue on the night. Add the CA beforehand. Ask for the TTL to be lowered to 300-900 s a few days ahead if it's longer. Note each zone separately. Clients often have the `.com`, `.net` and `.org` in separate zones, each needing its own edits.

Write down the old site's DNS values. They are the rollback.

### Stored host on the new site

```bash
wp option get siteurl; wp option get home
wp config get WP_HOME 2>/dev/null; wp config get WP_SITEURL 2>/dev/null
wp search-replace '//temp-host.example' '//example.org' --skip-columns=guid --report-changed-only --dry-run
```

Use `//` as the pattern prefix: one pass covers `https://` and stray `http://` links, and `wp search-replace` keeps serialized data valid. Record the count and which tables it came from. On launch night, a count far from this one means something changed.

### Hard-coded hosts

```bash
grep -rn "temp-host.example\|old-host.example" wp-content/themes wp-content/plugins/<custom> wp-content/mu-plugins
wp user application-password list <user>   # who calls the API, and by which host?
```

Also check feeds and webhooks pointing at the site, any external service that whitelists the temporary host, and PDFs or emails that build absolute URLs to theme assets.

### Integrations tied to a domain

These break quietly after a host change, and each lives in someone else's dashboard, so list them with an owner:

- **API keys restricted by referrer or domain**: Google Maps and Places, reCAPTCHA, hCaptcha, Turnstile, font services.
- **OAuth redirect URIs**: social login, Google, Microsoft or Salesforce apps, CRM connectors.
- **Callback and webhook URLs registered elsewhere**: payment gateways (Stripe, PayPal, Authorize.net), CRMs, form-to-CRM bridges, the email service's bounce and unsubscribe webhooks.
- **Licences activated per domain**: ACF Pro, Gravity Forms, Yoast Premium, WP Mail SMTP, WP Rocket and the like. Some deactivate when they see a new host. Have the licence keys to hand.
- **Analytics and tag manager**: the property's domain or host filters, conversion goals that match on URL, the consent banner's allowed domains, and cross-domain tracking. Confirm tags fire on the real domain on launch night.
- **The client's allow-lists for the site**: firewalls or intranets that allow the old host's IP addresses.

### Caching versus logged-in and per-user features

The real domain usually comes with an edge page cache the temporary host may not have used. Anything that embeds a nonce, per-user content or a form token in a cacheable page works on the temporary host and fails for visitors once cached. Search, filters, AJAX endpoints, and forms on public pages are the usual victims. Before launch, test those features logged out on a cached response (request the page twice, then check the cache headers). Prefer endpoints that need no nonce for public, read-only actions, or exclude the page from caching.

### Email

- Which address does WordPress send from (`wp_mail_from`), and which do form notifications send to (`admin_email`, each form's notification "To")?
- For every receiving address: does its domain have MX records? An address copied from the old platform's settings may never have had a mailbox.
- The client's DMARC policy (`_dmarc.<their domain>`). With `p=quarantine` or `p=reject`, the site must not send _from_ their domain unless the relay is authorised (SPF include, DKIM). The safe default is From `no-reply@<site domain>`, Reply-To the client's real address.
- The new host's mailer: its sender rewriting, rate limits, and whether WP-CLI can send at all. Test mail through a web request, not WP-CLI. Many hosts have no sendmail on the SSH box, and import-mode plugins swallow CLI mail.

### Search engines

- `blog_public` must be `1` on the new site.
- Temporary hosts often serve their own `Disallow: /` robots.txt. That's fine before launch; check the real domain serves WordPress's after.
- Decide what the temporary host does **after** launch. It keeps serving the whole site, which is duplicate content for search engines and a second login surface. Choose: redirect it to the primary (keep wp-admin reachable for rollback if you need it), or leave it with the host's `Disallow: /` and noindex.

### Password reset through the client's mail filter

Before launch, send a password reset (or any email with a link) to an address on the client's own mail system, and ask them to click it. Corporate filters (EdgePilot, Microsoft Safe Links, Mimecast, Proofpoint) rewrite links, and templates that wrap URLs in `<angle brackets>` break under them. Finding this before launch beats finding it when staff can't log in on day one. See [post-launch.md](post-launch.md#links-broken-by-mail-scanners).

## Redirects

1. **Pull traffic, not the sitemap.** Get 30-60 days of request logs from the old host (Pantheon: `terminus` plus SFTP log download; most hosts offer something similar). Rank the paths by hits, drop bots and assets, and map everything with real traffic.
2. **Classify each path**: same path on the new site (no redirect), moved page, page still in draft, retired (choose a parent page or let it 404), file.
3. **Page redirects** go in WordPress (Redirection plugin), with relative targets only. Regex rules: match `[^?]+` rather than `.+` after the slash, or a rule also catches `?utm_source=` URLs.
4. **Pages still in draft**: target `/?p=ID`. It 404s until publish, then lands correctly. A slug-based target can loop once the draft is published at the old path.
5. **Files**: copy every file the old site served and the migration didn't import (into `uploads/<old-platform>-legacy/`, keeping the path), then add edge or server rules from the old file paths. Test file names with spaces and non-ASCII characters.
6. **Old member and record pages** that have no equivalent: send them to the nearest search or listing page with a 302, not a 301, if the destination might change.
7. **Old admin, login and feed URLs**: staff bookmarks (Drupal `/user/login`, `/user/password`, `/admin`, `/node/add`) and feed paths with subscribers (`/rss.xml`, `/feed/…`) should redirect to the WordPress equivalents (`/wp-login.php`, the lost-password page, `/wp-admin/`, `/feed/`).
8. **Case and trailing slashes**: Drupal and some other platforms treat paths case-insensitively, and WordPress redirect rules usually don't. Check the traffic data for mixed-case variants of the top paths, and use case-insensitive matching where the plugin offers it. Check `/path` and `/path/` both land.
9. Publish the map for the client to review. They will know which "retired" pages actually matter.

Run the redirect checks against the temporary host now (see `postcheck` in [cutover-night.md](cutover-night.md)), so launch night only re-runs them.

## Domains and certificates on the new host

- Add every name in the host's portal days ahead. Most hosts verify ownership with a TXT record per zone (WP Engine: `_wpe-verification`), which changes nothing visitors see. Ask the client to add those first, as a separate, harmless request.
- Once verified, note the A/CNAME targets the portal shows, and put them in the runbook.
- Set the non-primary names to redirect to the primary in the portal (keeping the path). Leave "set as primary" for launch night.
- Find out whether the portal's "set primary domain" also rewrites the stored URLs. On WP Engine it did: the portal switch rewrote `siteurl`, `home` and content to the new primary, which made a scripted search-replace find almost nothing afterwards. Your script must check the count before rewriting, and refuse on a mismatch.

## Freeze plan for the old site

- Prefer removing write permissions from member and anonymous roles (comments, content creation), scripted with `status` / `freeze` / `unfreeze`, and snapshot the permission table first so unfreeze restores it exactly.
- A read-only module is a stronger freeze but usually needs a code deploy. Maintenance mode takes the old site offline for visitors before DNS has moved: don't use it.
- Staff can't be frozen this way. Agree with them in writing that they stop editing.
- After freezing, check for writes since the last export (new nodes, revisions, users, files, logins). If there are none, the catch-up import can be skipped. Record that you checked.

## Scheduled jobs

List the site's cron events (`wp cron event list`), and check how the new host runs WP-Cron (real cron, alternate cron, or `DISABLE_WP_CRON` with a system job). Note jobs that call external services, send email, or build URLs from the host. They should keep working at cutover, and none should run against half-rewritten data mid-cutover. Pause any that would (bulk email, syncs) for the night.

## Domain-dependent security settings

Firewall and security plugins often store paths and hosts: Wordfence's firewall optimisation (`auto_prepend_file` and the `.user.ini` path), a custom login URL, rate limits keyed to the old host, login allow-lists, and two-factor issuer names. Review them on the new host, and check login works for a non-administrator after cutover.

## Content the migration missed

Before launch, diff the old site's published content against the new site by type, using recent dates. Content published on the old site _during_ the build is the usual gap (blog posts, events, a handful of pages). Ask the client which of the leftovers should be published, left as drafts, or dropped.

Also look for test records on production: test products, test companies, scheduled test posts that will publish themselves next month. Ask the client before deleting.
