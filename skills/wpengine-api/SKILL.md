---
name: wpengine-api
description: "Manage WP Engine sites, environments, backups, domains, and SSL via the WP Engine Hosting Platform API (REST). Use when scripting environment copies/clones, backups, restores, cache purges, or other dashboard actions instead of clicking through the WP Engine User Portal."
compatibility: "Any WP Engine account with API access enabled (Owner must turn it on). HTTP Basic Auth over plain curl/HTTP client — no SDK required. The bundled scripts/wpe-api.php CLI needs PHP 8.0+ with the curl extension; not required if using curl directly."
license: MIT
metadata:
    author: georgestephanis
    version: "1.1"
    written: "2026-12-01"
    written_against:
        wpengine-hosting-platform-api: "1.23.0"
---

# WP Engine Hosting Platform API

WP Engine's account-level REST API (distinct from WP-CLI and from the WordPress REST API on the site itself). It operates on **installs** — WP Engine's term for a single WordPress environment (production, staging, or development) — grouped under **sites** (up to 3 environments each), grouped under an **account**.

## When to use

- Scripting an environment copy/clone (file system + DB from one environment to another) instead of doing it by hand in the dashboard
- Triggering or restoring backups programmatically, e.g. as a pre-flight safety step before a risky operation
- Managing domains, SSL certificates, SSH keys, or SFTP users without the dashboard UI
- Purging object/page/CDN cache from automation (deploy scripts, CI), or managing cache exclusion rules
- Managing runtime secrets on Autoscale installs
- Any WP Engine account-level action you'd otherwise do by clicking through my.wpengine.com

Do NOT use for anything happening _inside_ WordPress itself (posts, options, plugins, users) — that's WP-CLI over SSH or the WordPress REST API, not this. This API doesn't touch WordPress content directly; it operates on the hosting environment as a whole.

## Inputs required

- **API access enabled on the account** — an account **Owner** must turn this on first; if it's not enabled, the API Access page won't offer credential generation. Owner-only; if you're not an Owner, ask one to flip it on before continuing.
- **API credentials** — a username/password pair generated at the [WP Engine User Portal → API Access](https://my.wpengine.com/api_access) page. These are **not** the same as WP application passwords or your WP Engine login — they're a separate credential scoped to the API, inheriting whatever install/environment access the generating user has in the Portal. **The password is shown exactly once at generation time** — copy it immediately, it cannot be retrieved again (only regenerated, which invalidates the old one).
- **`install_id`** (UUID) for whichever environment(s) you're targeting — look this up via `installs` (see Procedure step 3) rather than guessing; it's not the same as the environment's short name (e.g. `reverselogistg`).
- **Notification email(s)** — most mutating operations (backups, restores, install copies) require at least one, and completion is communicated by email, not by polling in most cases (see Failure modes).
- **PHP 8.0+ with curl** — to use `scripts/wpe-api.php` (the recommended way to drive this from Claude/a terminal instead of hand-writing curl each time). Not required if you'd rather use curl directly — see references/curl-examples.md.

## Procedure

### 1. Enable API access and generate credentials

1. An account **Owner** enables API access for the account (one-time, Owner-only — if you can't find this toggle, you're probably not an Owner).
2. Any user with Portal access can then generate their own credentials at <https://my.wpengine.com/api_access>. Credentials are personal to that user and scoped to whatever environments they can already see in the Portal — they don't grant anything beyond that user's existing access.
3. **Save the password immediately** — it's displayed once, never again. If lost, regenerate (this invalidates the old password).
4. Store both as environment variables, never in a committed file:

```bash
export WPE_API_USER="..."
export WPE_API_PASS="..."
```

For repeated use, put these in a shell profile or a local `direnv`/`.envrc` — not in any file that gets committed or deployed.

### 2. Verify auth

```bash
php scripts/wpe-api.php whoami
```

Prints your user JSON on success. `401 {"message": "Bad Credentials"}` means the credentials are wrong, revoked, or the generating user was removed from the account.

### 3. Look up install IDs

```bash
php scripts/wpe-api.php installs             # list all
php scripts/wpe-api.php installs reverselog  # filter by substring of the short name
php scripts/wpe-api.php install-id reverselogistg   # resolve one name -> UUID, for use in other commands
```

Handles pagination automatically. Filter is a substring match on `name` (the short environment name, e.g. `reverselogistg`), done client-side — the API itself doesn't support filtering `GET /installs` by name.

### 4. Take a backup before anything destructive

```bash
php scripts/wpe-api.php backup "$INSTALL_ID" "Pre-clone safety backup" you@example.com
# prints the new backup's id — then poll until done:
php scripts/wpe-api.php backup-wait "$INSTALL_ID" "$BACKUP_ID"
```

`backup-wait` polls every 15s and exits non-zero if the backup is `aborted` or the (default 30 min) timeout is hit. A one-shot status check without waiting: `backup-status <install_id> <backup_id>`.

### 5. Copy an environment (the dashboard's "Copy Environment" action)

```bash
php scripts/wpe-api.php copy "$SOURCE_INSTALL_ID" "$DEST_INSTALL_ID" you@example.com
```

**This overwrites the destination environment's files and/or database — it is the exact same destructive action as the dashboard's copy/clone button, just scripted.** The script prints a warning and pauses 5 seconds before firing (Ctrl-C to abort) — that's a safety net for a human at a terminal, not a substitute for taking a backup of the destination first (step 4) if you might need it back. Both installs must be on the same account.

Flags: `--no-files` (DB only), `--no-db` (files only), `--tables=wp_posts,wp_postmeta` (specific tables only, requires DB included). Returns `202` — asynchronous, no status-polling endpoint for the copy itself; watch for the notification email.

### 6. Purge cache

```bash
php scripts/wpe-api.php purge-cache "$INSTALL_ID"          # defaults to "all"
php scripts/wpe-api.php purge-cache "$INSTALL_ID" object   # or page, cdn
```

Rate-limited to **one request per 60 seconds per install** — see Failure modes.

### 7. Anything else

For endpoints without a dedicated subcommand, use `request` to call any path directly:

```bash
php scripts/wpe-api.php request GET /installs/$INSTALL_ID/domains
php scripts/wpe-api.php request POST /installs/$INSTALL_ID/domains --data='{"name":"example.com"}'
php scripts/wpe-api.php request GET /accounts --query=limit=10
php scripts/wpe-api.php request GET /installs/$INSTALL_ID/cache_exclusions
```

Cache exclusions, SFTP users, and runtime secrets have no dedicated subcommand. Use `request` for them. `PUT .../cache_exclusions` replaces the whole rule list, so read it first and send back the full list.

See [references/endpoints.md](references/endpoints.md) for the full resource/endpoint map and [references/curl-examples.md](references/curl-examples.md) for the raw-curl equivalents (useful if PHP isn't available, or to see exactly what the script is doing under the hood).

## Verification

- `2xx` status on the request itself only means the operation was _accepted_ — most mutating operations (`backups`, `install_copy`, `restore`) are asynchronous (`202 Accepted`)
- Check actual completion via the notification email, the dashboard, or (for backups specifically) `GET /installs/{install_id}/backups/{backup_id}` — poll until `status` is `completed` or `aborted`
- For `install_copy`, there is no documented status-polling endpoint — confirm completion via the notification email, or by re-checking file/DB state on the destination directly (e.g. via SSH/wp-cli) after a reasonable wait
- For cache purges, there's no status to check — the `202` is the confirmation

## Failure modes / debugging

**`401 {"message": "Bad Credentials"}`**
— Credentials wrong, revoked, or the generating user was removed from the account (access revokes instantly). Regenerate at the Portal's API Access page.

**`403 {"message": "You don't have permission to perform that action"}`**
— The API user lacks permission on this specific account/install, even though auth succeeded. Check the WP Engine user's role/install access in the Portal, not just that credentials are valid.

**`404 {"message": "Not Found"}`**
— Almost always a wrong `install_id`/`backup_id`/`account_id` UUID — these are not the same as the environment's short name. Re-run the lookup in Procedure step 3.

**`429 Too Many Requests`**
— Per-account or per-IP rate limiting. Specifically called out as rate-limited: install creation, domain create/update, and cache purges (60s per install per cache type). Back off and retry with delay; don't hammer in a loop.

**`400 Bad Request`** with a `message` + `errors[]` array
— Validation error; each entry in `errors` names the offending `resource`/`field`/`type`/`code`. Read the array, not just the top-level `message` — the real reason is usually in there.

**`install_copy` silently "does nothing" / destination looks unchanged**
— It's asynchronous (`202` just means accepted). Large sites take time. Wait for the notification email before assuming it failed — there's no polling endpoint to short-circuit this.

**Backup/restore never completes**
— Poll `GET /installs/{install_id}/backups/{backup_id}` rather than assuming; `status` transitions `requested` → `in_progress` → `completed`/`aborted`. If stuck in `in_progress` for an unreasonable time, escalate to WP Engine support rather than retrying the create/restore call (which can queue a redundant duplicate operation).

**Install name vs. install ID confusion**
— The environment's short name (e.g. `reverselogistg`, matching `^[a-z][a-z0-9]{2,13}$`) is _not_ the `install_id` the API expects in path parameters — that's always a UUID. Always resolve name → ID via `GET /installs` first; don't hand-construct or guess a UUID.

**"API Access" page doesn't offer credential generation**
— API access hasn't been enabled for the account yet. That toggle is Owner-only; ask an account Owner to enable it before generating credentials.

**`scripts/wpe-api.php` exits with "Missing credentials"**
— `WPE_API_USER`/`WPE_API_PASS` aren't exported in the current shell. Re-export them (step 1) — they don't persist across shell sessions unless placed in a profile/`.envrc`.

**`php: command not found`**
— PHP isn't on `$PATH`. Use the curl equivalents in references/curl-examples.md instead, or install PHP (e.g. `brew install php` on macOS).

## Escalation

- `GET /status` reports overall API health — check this before assuming your own request is malformed if you're seeing consistent `5xx` errors across multiple endpoints
- For a stuck async operation (backup/restore/install_copy) that never resolves via email notification or polling, open a WP Engine support ticket rather than repeatedly retrying — retries can queue duplicate operations on the same install
- For persistent `403`s despite confirmed-valid credentials, have an account admin check the API user's role and install-level permissions in the Portal — this API layer's permission model is separate from WordPress user roles on the site itself
- If no one on the team can find the "enable API access" toggle, whoever owns the WP Engine account (billing contact) is the one who needs to do it — it's not delegable to a non-Owner role
