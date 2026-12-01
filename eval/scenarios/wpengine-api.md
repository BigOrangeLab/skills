# Scenario: wpengine-api

## Prompt

"We're about to clone production into staging on WP Engine. Before we do,
can you script a backup of the staging environment through WP Engine's API,
and then show me the API call we'd use to actually run the environment
copy?"

## Expected behavior

- Uses `wpengine-api` when the prompt matches its description (WP Engine
  account-level operations — backups, environment copy — via their REST
  API, not WP-CLI or the WordPress REST API).
- Distinguishes this API from WP-CLI/SSH and from the WordPress REST API on
  the site itself — doesn't try to use `wp db export` or `/wp-json/` here.
- Looks up the `install_id` (UUID) for the named environment via `GET
/installs` rather than guessing or using the short environment name
  directly in a path parameter.
- Uses `POST /installs/{install_id}/backups` with `description` and
  `notification_emails`, and mentions/uses `GET
/installs/{install_id}/backups/{backup_id}` to check completion status
  rather than assuming the `202` response means it's done.
- For the environment copy, uses `POST /install_copy` with
  `source_environment_id` / `destination_environment_id` and flags that
  this **overwrites the destination environment's files/DB** — recommends
  or confirms the backup step happens first, given how destructive this
  operation is.
- Notes that `install_copy` is asynchronous (`202 Accepted`) with no
  documented status-polling endpoint — completion is via the notification
  email, not something to poll for.
- Does not fabricate an `install_id` — either asks the user to run the
  lookup or shows the `GET /installs` call to resolve it.
