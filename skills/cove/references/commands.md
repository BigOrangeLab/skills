# Cove command reference

Command list for Cove v2.6 (first written for v1.10; later additions are labelled). Run `cove help` for the full list, or `cove help <command>` / `cove <command> --help` for usage. A site can be named as `shop` or `shop.localhost` (v2.5+). Source: [github.com/anchorhost/cove](https://github.com/anchorhost/cove) (`commands/` directory).

## Site management

| Command                      | Description                                                                                                                                                                                                                                                                                                    |
| ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `cove add <name> [type]`     | Create a new site at `<name>.localhost`. WordPress by default. Type `plain` (or `--plain`) makes a static site; `laravel` makes a Laravel app. Also takes `--wp-version=`, `--php=`, `--multisite`, `--from=<folder, git URL or archive>`. Provisions DB `cove_<name>`, installs WP, prints admin credentials. |
| `cove delete <name> [--yes]` | Delete the site's directory and database. `--yes` (or the older `--force`) skips the confirmation prompt.                                                                                                                                                                                                      |
| `cove rename <old> <new>`    | Rename the site, its directory, and database, then run `wp search-replace` so `siteurl`, `home`, and serialized content update to the new domain.                                                                                                                                                              |
| `cove list [--totals]`       | List all managed sites. `--totals` shows per-site disk usage.                                                                                                                                                                                                                                                  |
| `cove login <site> [<user>]` | Generate a one-time login URL. Defaults to an administrator; pass a username of any role. `--plain` prints only the URL; `--to=<path>` lands on a page.                                                                                                                                                        |
| `cove path <name>`           | Print the absolute filesystem path to the site's `public/` directory.                                                                                                                                                                                                                                          |
| `cove url <name>`            | Print the full HTTPS URL for the site.                                                                                                                                                                                                                                                                         |
| `cove log [<site>] [-f]`     | Show logs. With a site: its `debug.log` (or app log) first, then its access log; `--app` or `--access` shows one. `-f` follows. No site: the global PHP error log. `cove log rotate` sets retention.                                                                                                           |

## Services & status

| Command        | Description                                                                                                                                                                                                                |
| -------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `cove enable`  | Start Caddy, MariaDB, and Mailpit background services. On Linux, also installs a `cove.service` systemd unit so the stack survives reboot. On macOS (v2.6+), installs the `com.cove.autostart` login agent and a watchdog. |
| `cove disable` | Stop Cove's background services.                                                                                                                                                                                           |
| `cove status`  | Check whether background services are running.                                                                                                                                                                             |
| `cove reload`  | Reload Caddy configuration.                                                                                                                                                                                                |
| `cove trust`   | Install Cove's local root CA ("Cove Local Authority") into OS and browser (NSS/Firefox/Chromium) trust stores. Idempotent; fixes "Not Secure" warnings.                                                                    |
| `cove install` | Install/repair dependencies (runs as part of first setup).                                                                                                                                                                 |
| `cove upgrade` | Upgrade Cove, FrankenPHP, and Adminer to the latest versions.                                                                                                                                                              |
| `cove version` | Print the Cove version.                                                                                                                                                                                                    |

## Database

| Command                                             | Description                                                                                                                        |
| --------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `cove db backup`                                    | Write a timestamped `.sql` dump of each WordPress site's database into that site's `private/` folder.                              |
| `cove db list`                                      | Show database credentials for all WordPress sites (and shared MariaDB creds).                                                      |
| `cove db fix-collation <site> \| --all [--dry-run]` | Convert tables MariaDB 11.5+ stamped `utf8mb4_uca1400_ai_ci` back to classic collations, so dumps import on MariaDB 10.x or MySQL. |

Adminer (web DB UI) is at `https://db.cove.localhost` and signs in automatically. Mailpit is at `https://mail.cove.localhost`; the dashboard (`https://cove.localhost`) also has a Mail view (v1.16+). Since v2.2 Mailpit's own port `8025` needs a password that only Cove's routes send, so direct requests get `401`.

## Migration (SSH)

| Command                      | Description                                                                                                                                                                                                                                                                                                                                                                        |
| ---------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `cove pull [flags]`          | Pull a remote WordPress site into Cove over SSH and rewrite URLs to the local domain. Prompts for anything not given. Flags: `--ssh "user@host -p 22"`, `--path public/`, `--site <name>`, `--db-only` or `--files-only`, `--tenant <id\|domain>` (one WP Freighter tenant), `--yes`. `--proxy-uploads` skips `wp-content/uploads` and proxies uploads from the live site instead. |
| `cove push`                  | Push a local Cove site up to a remote WordPress host over SSH. **Writes to the remote — confirm the target with the user first.**                                                                                                                                                                                                                                                  |
| `cove transfer probe [site]` | Report what the transfer engine will use on a host (v1.12+).                                                                                                                                                                                                                                                                                                                       |

Since v1.12, `pull` and `push` use Cove's own transfer engine, piped over the SSH connection. Before that they used a CaptainCore helper fetched from `captaincore.io`. The engine falls back when the remote lacks `zip`, a MySQL client, or WP-CLI (it sideloads `wp-cli.phar`).

SSH host keys: since v2.2, a new host is added to `~/.ssh/known_hosts` (`StrictHostKeyChecking=accept-new`) and a changed key is refused. Fix with `ssh-keygen -R <host>` once you confirm the change. Up to v2.1, Cove used `StrictHostKeyChecking=no`. Both share one ControlMaster connection per session.

## Ports

| Command                             | Description                                                                                                                          |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `cove ports`                        | Interactive menu to keep/reset/customize HTTP and HTTPS ports.                                                                       |
| `cove ports --http <N> --https <N>` | Set ports non-interactively (e.g. `--http 80 --https 443` for defaults, `--http 8090 --https 8453` to coexist with Local/DevKinsta). |
| `cove ports --dry-run`              | Preview the effect of a port change without applying it.                                                                             |
| `cove ports --skip-urls`            | Change ports **without** rewriting WordPress URLs (leaves `siteurl`/`home` on the old port — only use if you'll fix them manually).  |

When the HTTPS port changes, Cove walks every WordPress site under `~/Cove/Sites/` and runs `wp search-replace` to keep stored URLs working. Non-WordPress sites are skipped.

## Caddy directives, mappings, proxy

| Command                                             | Description                                   |
| --------------------------------------------------- | --------------------------------------------- |
| `cove directive <add\|update\|delete\|list> [site]` | Manage raw Caddyfile directives for a site.   |
| `cove mappings <site> [add\|remove] [domain]`       | Manage additional hostnames mapped to a site. |
| `cove proxy <add\|list\|delete>`                    | Manage reverse-proxy entries.                 |

Example — expose a local service (e.g. an OpenCode web UI on port 4096) behind trusted HTTPS:

```bash
cove add opencode --plain
cove directive add opencode.localhost "reverse_proxy 127.0.0.1:4096"
# now https://opencode.localhost proxies to 127.0.0.1:4096
cove directive delete opencode.localhost   # remove later
```

## Sharing & network access

| Command                                            | Description                                                                                                                                                                                                       |
| -------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `cove share [site]`                                | Create a public HTTPS URL via a Cloudflare tunnel. Installs `cloudflared` on demand. Good for short-lived WIP sharing. `--background` keeps it running; `cove share <site> stop` ends it.                         |
| `cove tailscale <enable\|disable\|status>`         | Expose sites across your Tailscale network via port-based routing. Auto-detects your tailnet hostname; each site gets a unique port (e.g. `https://your-laptop.tail1234.ts.net:9001`). Longer-lived than `share`. |
| `cove lan <enable\|disable\|status\|trust> [site]` | Expose sites on the local network via Bonjour/mDNS (e.g. test on a phone). `trust` helps install the CA on the LAN device.                                                                                        |
| `cove wsl-hosts`                                   | Print a PowerShell snippet to add Cove hostnames to the Windows hosts file so `*.localhost` resolves from Windows browsers under WSL2.                                                                            |

Since v2.2, sites, the dashboard, Mailpit, and MariaDB answer only this machine (loopback). `lan`, `tailscale`, and `share` are the deliberate ways to expose a site. `cove tailscale enable` shares the dashboard and Adminer only with `--dashboard`. `cove health` lists what the network can reach.

## PHP memory

| Command                   | Description                                                                                                                                                                                                                                      |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `cove memory`             | Report `memory_limit` across Cove's `~/Cove/php.ini`, the Caddyfile FrankenPHP block, every `php` on `PATH`, and wp-cli's effective PHP.                                                                                                         |
| `cove memory set <value>` | Set `memory_limit`, `upload_max_filesize`, and `post_max_size` in Cove's ini (e.g. `512M`, `2G`, or `-1` for unlimited), regenerate the Caddyfile, and offer to update external inis. Add `--yes` to accept all writable inis non-interactively. |

## Key paths

- `~/Cove/Sites/<name>.localhost/public/` — site web root (or use `cove wp <site> …` from anywhere).
- `~/Cove/Sites/<name>.localhost/private/` — `cove db backup` output.
- `~/Cove/Sites/<name>.localhost/logs/` — per-site logs.
- `~/Cove/config` — global config including `DB_USER` / `DB_PASSWORD`.
- `~/Cove/php.ini` — Cove's PHP ini (source of truth for memory limits).

## Other commands (added after v1.10)

One-line summaries from `cove help` in v2.6. Run `cove help <command>` for flags.

| Command                                              | Description                                                                |
| ---------------------------------------------------- | -------------------------------------------------------------------------- |
| `cove wp <site> <args…>`                             | Run WP-CLI in a site from anywhere, on the PHP the site runs on (v2.0+).   |
| `cove clone <source> <new-name>`                     | Copy a site, database and all, under a new name.                           |
| `cove import <site> <archive.zip\|.tar.gz>`          | Create a site from a backup archive.                                       |
| `cove php <site> <version>`                          | Pin a site to an older PHP via Homebrew php-fpm (macOS only).              |
| `cove xdebug <site> [on\|off]`                       | Turn Xdebug on for one site, for step debugging (v2.6+).                   |
| `cove core`                                          | Report or update the WordPress version of your sites.                      |
| `cove network <site>`                                | List the sites on a multisite network.                                     |
| `cove backup <site> [--out=<file.zip>]`              | Pack a site's files and database into one zip.                             |
| `cove snapshot <site> [create\|list\|restore <id>…]` | Take, list, restore, or delete fast snapshots of a site.                   |
| `cove history <site>`                                | Nightly saves of plugins and themes, to roll back.                         |
| `cove health`                                        | Diagnose crashes, OPcache, hygiene, and network exposure. Changes nothing. |
| `cove screenshot <site> [--path=/<page>]`            | Capture a page of a site with a headless browser.                          |
| `cove opcache`                                       | FrankenPHP's shared OPcache: show, sites, exclude, set.                    |
| `cove autostart [on\|off\|status]`                   | Start Cove at login (macOS only, v2.6+; on by default).                    |
| `cove demo <site…>` / `cove demo off`                | Show only the named sites, for recording a demo.                           |
| `cove mcp`                                           | MCP server for agents: `claude mcp add cove -- cove mcp`.                  |
| `cove uninstall [--purge] [--dry-run]`               | Remove Cove; keeps sites and databases unless `--purge`.                   |

Laravel-only commands (`artisan`, `composer`, `laravel`, `postgres`, `redis`) also exist; see `cove help`.
