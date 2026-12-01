---
name: cove
description: "Spin up and manage local WordPress (and static or Laravel) sites with the Cove CLI — automatic HTTPS, one-click admin login, shared MariaDB, Mailpit, no Docker. Use when an agent needs a fast disposable or persistent local WordPress dev site on macOS, Linux, or WSL2."
compatibility: "Cove v2.6 (most guidance also holds back to v1.10; version-specific notes are labelled) on macOS, Linux (Ubuntu/Debian/Fedora/RHEL/Arch), or WSL2 (systemd required). Bundles Caddy, FrankenPHP (PHP + WP-CLI), MariaDB, Mailpit, Adminer, whoops; optional PostgreSQL and Redis for Laravel sites. MIT licensed."
license: GPL-2.0-or-later
metadata:
    author: georgestephanis
    version: "1.1"
    written: "2026-12-01"
    written_against:
        cove: "2.6"
---

# cove

[Cove](https://cove.run) ([anchorhost/cove](https://github.com/anchorhost/cove)) is a CLI from Anchor Hosting for running local WordPress sites on the "Franken stack": **Caddy** (auto-HTTPS via a local root CA), **FrankenPHP** (one binary powers both the web server and `wp-cli` — no separate PHP install), **MariaDB** (one shared instance), **Mailpit** (catches outgoing mail), plus Adminer and whoops. Every site is served at `https://<name>.localhost`. It also runs Laravel apps (optional PostgreSQL and Redis) and plain static sites.

It is CLI-first and lightweight. If you know `cove add`, `cove list`, and `cove login`, you can get someone a working site. It coexists with Local, Studio, and DevKinsta (the installer detects port conflicts and offers `8090`/`8453`).

## When to use

- Standing up a quick local WordPress site for development, testing, or a demo
- Creating a plain/static local site served over HTTPS (`cove add <name> plain`)
- Pulling a remote WordPress site down locally, or pushing a local site up, over SSH
- Sharing a work-in-progress site via a public tunnel (Cloudflare) or across your own devices (Tailscale/LAN)
- Reverse-proxying any local service (e.g. a dev server on a port) behind trusted HTTPS

Prefer Cove when the user wants a real PHP/MariaDB stack with WP-CLI and persistent sites. For throwaway in-browser sandboxes, WordPress Playground (the `wp-playground` skill) may be a better fit; for the user's existing Local-by-WPEngine sites, see `local-wp-db`.

## Inputs required

- **Cove installed** — verify with `cove version`; if missing, see [Installation](#1-verify-or-install-cove).
- **Site name** — lowercase letters, numbers, and hyphens only; cannot start or end with a hyphen. Becomes `<name>.localhost`.
- **For `pull`/`push`** — SSH connection string (`user@host -p PORT`) and the remote WordPress root path.
- **Background services running** — `cove status`; start with `cove enable` if needed.

## Procedure

### 1. Verify or install Cove

```bash
cove version           # confirms it's installed
cove status            # confirms Caddy, MariaDB, Mailpit are running
```

If not installed (macOS / Linux / WSL2):

```bash
bash <(curl -fsSL https://cove.run/install-cove.sh)
```

On macOS the installer offers to install Homebrew first if absent. If ports 80/443 are taken (e.g. by Local), pick **"Use alternative ports (8090 / 8453)"** — Caddy's auto-HTTPS handles non-default ports transparently. See [references/installation.md](references/installation.md) for WSL2 setup and trust-store details.

### 2. Create a site

```bash
cove add myblog            # WordPress at https://myblog.localhost
cove add docs plain       # static/plain site (no WordPress, no DB); --plain still works
```

`cove add` creates the directory under `~/Cove/Sites/myblog.localhost/`, provisions a database (`cove_myblog`), installs WordPress, and prints admin credentials. WP-CLI runs through FrankenPHP automatically.

### 3. Log in and work

```bash
cove login myblog              # one-time admin login URL (default user)
cove login myblog editor       # log in as a specific user (any role)
cove login myblog --plain      # print only the URL, for scripts and agents
cove path myblog               # absolute path to the site's public/ dir
cove url myblog                # full HTTPS URL
cove list                      # all sites; add --totals for disk usage
```

Run WP-CLI with `cove wp` from anywhere. It uses the PHP the site runs on (its `cove php` pin, if any):

```bash
cove wp myblog plugin list
```

Before v2.0 there was no `cove wp`; run `cd "$(cove path myblog)" && wp plugin list` instead. That still works, but it uses the default PHP, not a site's pin.

Since v2.5, site arguments accept `myblog` or `myblog.localhost`.

### 4. Inspect mail, database, errors

- **Dashboard**: `https://cove.localhost` — Sites, Mail, Databases, Logs, and Files views (Mail, Databases, and Logs since v1.16), one-click login.
- **Mailpit** inbox: `https://mail.cove.localhost` or the dashboard's Mail view. Since v2.2, Mailpit's own port `8025` answers `401`; go through these Cove routes instead.
- **Adminer** (DB UI): `https://db.cove.localhost` (signs in automatically). Credentials: `cove db list`.
- **Logs**: `cove log myblog` shows the site's `debug.log`, then its access log. Narrow with `--app` or `--access`; `-f` follows live. `cove log rotate` sets log retention.

### 5. Back up, rename, delete

```bash
cove db backup                 # timestamped .sql per site, in each site's private/ folder
cove backup myblog             # one zip of a site's files + database
cove snapshot myblog           # fast local snapshot; restore with `cove snapshot myblog restore <id>`
cove rename old new            # renames dir, DB, and runs wp search-replace on URLs
cove delete myblog             # removes directory + database (--yes skips the prompt; --force still works)
```

Since v2.2, sites, Mailpit, and MariaDB answer only this machine. To reach a site from another device, opt in with `cove lan`, `cove tailscale`, or `cove share`.

For migration (`pull`/`push`), sharing (`share`/`tailscale`/`lan`), ports, proxying, memory tuning, and the full command list, see [references/commands.md](references/commands.md).

## Verification

- `cove list` shows the new site.
- `cove url <name>` opens in a browser without a certificate warning. If it warns "Not Secure," run `cove trust` to install Cove's root CA into the OS/browser trust stores.
- `cove login <name>` lands you in `wp-admin` without a password prompt.
- Outgoing test mail appears in Mailpit (`https://mail.cove.localhost` or the dashboard's Mail view), not a real inbox.

## Failure modes

- **`cove add` fails with a database error** — MariaDB isn't running or config is missing. Run `cove status`, then `cove enable`. On macOS, `brew services restart mariadb` then re-run `cove enable`. Check `~/Cove/config` has valid `DB_USER` / `DB_PASSWORD`.
- **Browser shows "Not Secure" / "Not private"** — the local root CA isn't trusted. Run `cove trust` (idempotent).
- **Invalid site name** — names allow only lowercase letters, numbers, hyphens, and cannot begin/end with a hyphen. The name `cove` is reserved.
- **Port conflict with Local/Studio/DevKinsta** — switch with `cove ports --http 8090 --https 8453`; Cove rewrites existing WordPress URLs via `wp search-replace`. Use `--dry-run` to preview. Never use `--skip-urls` unless you intend to fix `siteurl`/`home` manually afterward.
- **WSL2: `myblog.localhost` unreachable from Windows** — run `cove wsl-hosts` inside WSL and apply the printed PowerShell snippet to the Windows hosts file. WSL2 also requires `systemd=true` in `/etc/wsl.conf`.
- **Site exists already** — `cove add` refuses to overwrite; pick another name or `cove delete` first.
- **Site unreachable from a phone or another machine (v2.2+)** — by design; Cove binds to loopback. Use `cove lan enable <site>`, `cove tailscale enable`, or `cove share <site>`. `cove health` lists what is exposed.
- **`cove pull`/`push` refuses the host key (v2.2+)** — the server's SSH key changed since it was first seen. Confirm the change is expected, then `ssh-keygen -R <host>` and retry.
- **Services down after a macOS restart** — before v2.6 only MariaDB came back. On v2.6+, `cove enable` installs the `com.cove.autostart` login agent; check with `cove autostart`.

## Escalation

- Behavior not covered here: read the in-tool help and the source ([github.com/anchorhost/cove](https://github.com/anchorhost/cove), `commands/` directory).
- Destructive operations against a real/remote site (`cove push`, `cove pull` overwriting an existing local site, `cove delete --yes`): confirm the target environment with the user first — `push` writes to a remote host over SSH.
- Bugs or missing features: file upstream at [github.com/anchorhost/cove/issues](https://github.com/anchorhost/cove/issues).
