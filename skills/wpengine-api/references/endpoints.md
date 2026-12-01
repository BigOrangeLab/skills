# WP Engine Hosting Platform API — endpoint map

Base URL: `https://api.wpengineapi.com/v1`. All authenticated via HTTP Basic Auth
(`basicAuth`). Full interactive reference: <https://developers.wpengine.com/docs/managed-hosting-platform/api/reference>

Conceptual model: **Account** (plan/limits) → **Site** (up to 3 environments) →
**Install** (one environment — production/staging/development; this is what
most endpoints operate on, keyed by `install_id`, a UUID).

## Accounts

| Method           | Path                                             | Notes                            |
| ---------------- | ------------------------------------------------ | -------------------------------- |
| GET              | `/accounts`                                      | List accounts you have access to |
| GET              | `/accounts/{account_id}`                         |                                  |
| GET              | `/accounts/{account_id}/limits`                  | Plan resource limits             |
| GET              | `/accounts/{account_id}/account_users`           |                                  |
| POST             | `/accounts/{account_id}/account_users`           | Invite a user                    |
| GET/PATCH/DELETE | `/accounts/{account_id}/account_users/{user_id}` |                                  |

## Sites & Installs (environments)

| Method           | Path                     | Notes                                                           |
| ---------------- | ------------------------ | --------------------------------------------------------------- |
| GET              | `/sites`                 |                                                                 |
| POST             | `/sites`                 | Create a new site (up to 3 installs)                            |
| GET/PATCH/DELETE | `/sites/{site_id}`       |                                                                 |
| GET              | `/installs`              | Paginated (`limit` max 100, `offset`); filter by `account_id`   |
| POST             | `/installs`              | Create a new install (environment)                              |
| GET/PATCH/DELETE | `/installs/{install_id}` |                                                                 |
| POST             | `/install_copy`          | Copy files/DB from one install to another — see SKILL.md step 5 |

Install name pattern: `^[a-z][a-z0-9]{2,13}$` — this is the short name, NOT
the `install_id` used in paths (always a UUID).

## Backups / Archives

| Method | Path                                                 | Notes                                                                                 |
| ------ | ---------------------------------------------------- | ------------------------------------------------------------------------------------- |
| GET    | `/installs/{install_id}/backups`                     | List backups                                                                          |
| POST   | `/installs/{install_id}/backups`                     | Create a backup — `description`, `notification_emails` required                       |
| GET    | `/installs/{install_id}/backups/{backup_id}`         | Poll status: `requested`/`in_progress`/`completed`/`aborted`                          |
| POST   | `/installs/{install_id}/backups/{backup_id}/restore` | `notification_emails` required; `restore_database`/`create_checkpoint` default `true` |
| GET    | `/installs/{install_id}/archives`                    |                                                                                       |
| POST   | `/installs/{install_id}/archives`                    |                                                                                       |

## Cache

| Method | Path                                      | Notes                                                                                                                                                                                                                                                                  |
| ------ | ----------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| POST   | `/installs/{install_id}/purge_cache`      | `{"type": "object"\|"page"\|"cdn"\|"all"}` — rate-limited to 1/60s per install                                                                                                                                                                                         |
| GET    | `/installs/{install_id}/cache_exclusions` | Paginated (`limit`, `offset`). Each rule has `type` (`query arg`, `url path`, `cookie`) and `value`                                                                                                                                                                    |
| PUT    | `/installs/{install_id}/cache_exclusions` | `{"exclusions": [{"type": "url path", "value": "/foo"}]}`. Full replacement: rules left out are removed, `[]` clears them all. `value` is a regex (invalid → `400`). `cookie` rules are platform-managed and ignored on write. `409` while the install is transferable |

## Domains

| Method           | Path                                                      | Notes        |
| ---------------- | --------------------------------------------------------- | ------------ |
| GET              | `/installs/{install_id}/domains`                          |              |
| POST             | `/installs/{install_id}/domains`                          | Rate-limited |
| POST             | `/installs/{install_id}/domains/bulk`                     |              |
| GET/PATCH/DELETE | `/installs/{install_id}/domains/{domain_id}`              |              |
| POST             | `/installs/{install_id}/domains/{domain_id}/check_status` |              |
| GET              | `/installs/{install_id}/domains/check_status/{report_id}` |              |
| POST             | `/installs/{install_id}/domains/{domain_id}/sharing_link` |              |
| POST             | `/installs/{install_id}/domains/{domain_id}/verification` |              |

## SSL certificates

| Method   | Path                                                         | Notes                     |
| -------- | ------------------------------------------------------------ | ------------------------- |
| GET      | `/installs/{install_id}/ssl_certificates`                    |                           |
| GET/POST | `/installs/{install_id}/domains/{domain_id}/ssl_certificate` |                           |
| POST     | `/installs/{install_id}/ssl_certificates/third_party`        | Upload a third-party cert |

## SFTP users

Not available on Autoscale accounts (returns `403`).

| Method | Path                                           | Notes                                                                                                                                                       |
| ------ | ---------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/installs/{install_id}/sftp_users`            | `{"results": [{"name", "path"}]}`                                                                                                                           |
| POST   | `/installs/{install_id}/sftp_users`            | `name`, `password` required; `path` optional. `name` gets the install-name prefix (`developer` → `install-developer`), 32 chars max in total. Returns `201` |
| PUT    | `/installs/{install_id}/sftp_users/{username}` | `password` and `path` both required. Returns the updated user                                                                                               |
| DELETE | `/installs/{install_id}/sftp_users/{username}` | Returns `204`                                                                                                                                               |

Password rules: 8–64 characters, must not contain `wpengine` or the install
name. The API never returns the password, so store it when you set it. `path`
must not contain `..`.

## Runtime secrets

Autoscale accounts only.

| Method | Path                                           | Notes                                                                                                |
| ------ | ---------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| GET    | `/installs/{install_id}/runtime_secrets`       | `{"secrets": [{"key", "name", "create_time", "update_time"}]}`. Values are not returned              |
| PUT    | `/installs/{install_id}/runtime_secrets/{key}` | `{"value": "..."}`. Creates the secret, or updates it if the key exists. Returns the secret metadata |
| DELETE | `/installs/{install_id}/runtime_secrets/{key}` | Returns `204`                                                                                        |

## SSH keys

| Method   | Path                     | Notes                          |
| -------- | ------------------------ | ------------------------------ |
| GET/POST | `/ssh_keys`              | Account-level, not per-install |
| DELETE   | `/ssh_keys/{ssh_key_id}` |                                |

## Offload settings

| Method         | Path                                                              | Notes |
| -------------- | ----------------------------------------------------------------- | ----- |
| GET/POST/PATCH | `/installs/{install_id}/offload_settings/files`                   |       |
| GET            | `/installs/{install_id}/offload_settings/largefs_validation_file` |       |

## Usage

| Method | Path                                              | Notes |
| ------ | ------------------------------------------------- | ----- |
| GET    | `/accounts/{account_id}/usage`                    |       |
| GET    | `/accounts/{account_id}/usage/insights`           |       |
| GET    | `/accounts/{account_id}/usage/summary`            |       |
| POST   | `/accounts/{account_id}/usage/refresh_disk_usage` |       |
| GET    | `/installs/{install_id}/usage`                    |       |
| POST   | `/installs/{install_id}/usage/refresh_disk_usage` |       |

## Site transfers

| Method     | Path                                            | Notes |
| ---------- | ----------------------------------------------- | ----- |
| GET        | `/accounts/{account_id}/site_transfers`         |       |
| GET/POST   | `/sites/{site_id}/site_transfers`               |       |
| GET/DELETE | `/sites/{site_id}/site_transfers/{transfer_id}` |       |

## Site reports

| Method       | Path                                    | Notes |
| ------------ | --------------------------------------- | ----- |
| GET          | `/site_reports`                         |       |
| GET/POST     | `/site_reports/schedules`               |       |
| DELETE/PATCH | `/site_reports/schedules/{schedule_id}` |       |
| GET          | `/site_reports/sections`                |       |
| GET          | `/site_reports/templates`               |       |

## Misc

| Method | Path       | Notes                                                 |
| ------ | ---------- | ----------------------------------------------------- |
| GET    | `/user`    | Current authenticated user — use to sanity-check auth |
| GET    | `/status`  | API health                                            |
| GET    | `/swagger` | OpenAPI spec                                          |

## Common error shape

All `4xx`/`5xx` responses are `application/json`:

```json
{
	"message": "Invalid Site: Name cannot be empty.",
	"documentation_url": "...",
	"errors": [
		{
			"resource": "Site",
			"field": "name",
			"type": "invalid_value",
			"code": "too_long",
			"message": "Name is too long (maximum is 40 characters)"
		}
	]
}
```

`documentation_url` and `errors` are optional depending on the endpoint; `message`
is always present. Read `errors[]` for the actual validation reason — the
top-level `message` is sometimes generic.
