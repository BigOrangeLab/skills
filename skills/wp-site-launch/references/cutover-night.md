# Cutover night

## Script it beforehand

Three small scripts, run from a laptop with every WordPress step going over SSH. Each prints its usage with no arguments, and defaults to read-only or dry run.

| Script               | Subcommands                                                                                                                                                     | Writes?                                    |
| -------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------ |
| `freeze-old-site.sh` | `status`, `freeze`, `unfreeze`                                                                                                                                  | Old site's permissions (freeze, unfreeze)  |
| `cutover.sh`         | `check` (DNS and certificate on the new host), `backup`, `rewrite` (dry run unless `execute`), `finish` (SEO reindex, cache flushes, leftover counts), `status` | New site (backup, rewrite execute, finish) |
| `postcheck.sh`       | HTTP checks: every name, old URLs, old file links, draft redirects, robots.txt, sitemap; with `db`, rows still linking to the temporary host                    | No                                         |

Guards worth building in:

- `rewrite execute` refuses unless `check` passes (DNS answers from the new host and the certificate is valid for the primary name), and unless the dry-run count is within an expected range around the Phase 1 count. Provide an explicit override variable rather than editing the script on the night.
- `finish` runs a long SEO reindex detached on the server with a log (`nohup … &`). A full Yoast reindex can outlast an SSH session.
- `postcheck` takes a host argument, so you can run it against the temporary host before launch as a baseline, and fails any redirect chain that doesn't end on `https://`.
- Pipe scripts to the server (`ssh host 'wp eval-file -' < script.php`) rather than inlining PHP in `wp eval "…"`. Two layers of shell quoting mangle parentheses.

Run every script against the temporary host the day before. Note what fails and why, and fix it or write it down as expected.

## Sequence

1. **Freeze the old site.** `freeze-old-site.sh freeze`, then `status`. Confirm with a non-staff account that it can't create content or comment.
2. **Final export and catch-up import.** A fresh export, then the importer's full catch-up sequence: records, then the follow-up steps (ID backfills, private files and attachments, relationship linking, deleted-at-source flags).
    - Use a wrapper that runs every step and fails when any step's output lacks its success marker. Don't stop at "the records step reported N created".
    - Check its manifests are newer than the export, so a stale manifest isn't reused.
    - Then compare: accounts created at the source since the main import, and their state on the new site. New, unapproved applications at the source must land as new, pending applications, not as blocked members or as new contacts on an old lapsed record.
3. **Back up the new site's database**, outside the web root:

    ```bash
    wp db export - | gzip > _wpeprivate/backups/pre-cutover-$(date -u +%Y%m%dT%H%MZ).sql.gz
    ```

    Take a second backup after the rewrite too. Restoring to "after the rewrite" is the more useful point if something later goes wrong.

4. **DNS switch.** Usually the client, at the registrar, with you on a call or screen-share. Change the apex A records and the `www` CNAME (and the other zones') to the values from the host portal. Remove or replace any AAAA records still pointing at the old host. Leave MX, SPF and verification TXT records alone.
5. **Wait for DNS and certificates.** `cutover.sh check` in a loop. Certificates are issued only after DNS resolves to the host, so expect 5-30 minutes per name. Set the primary domain in the portal once the primary's certificate is active.
6. **Rewrite the stored host.**

    ```bash
    wp search-replace '//temp-host.example' '//example.org' --skip-columns=guid --report-changed-only --dry-run
    # compare with the Phase 1 count, then the same without --dry-run
    ```

    If the count is near zero, the portal's primary-domain switch has probably already done it. Check `siteurl`, `home` and a sample of post content before running anything. Some rows mention the temporary host without being links (email logs, plugin health caches). Leave them.

7. **Finish.** SEO plugin reindex (`wp yoast index --reindex --skip-confirmation`), `wp cache flush`, the host's page cache flush (`wp page-cache flush` on WP Engine), and the edge/CDN purge in the portal.
8. **Back up again.** A second export after the rewrite and flushes, named so it's clearly post-cutover. It's the better restore point for anything that goes wrong later in the week.
9. **Force HTTPS** once every certificate is active: in the portal for wp-admin and login, and in the redirect plugin's settings. Check that edge redirect rules written earlier don't emit `http://` targets. If they do, the chain recovers to https through WordPress with an extra hop, but direct file links can end on http. Recreate those rules with https targets, or ask the host. Don't turn on HSTS tonight: see [post-launch.md](post-launch.md#after-the-first-week).

## If it goes wrong

- **Fastest rollback: DNS back to the old site.** That's why the old site and its domain configuration stay untouched for at least a week, and why its DNS values are written in the runbook.
- **Database:** restore the pre-cutover export, or run the search-replace the other way. The temporary host keeps working throughout, so wp-admin stays reachable there.
- **Admin redirect loop after the rewrite** (the certificate isn't active yet): set `siteurl`/`home` back with `wp option update`, wait for the certificate, then retry.
- **Partial failure in the catch-up import:** stop, don't improvise against production, and re-run the failed step on its own with the importer's offset or limit options.
