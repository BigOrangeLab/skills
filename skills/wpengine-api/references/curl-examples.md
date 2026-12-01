# WP Engine API — copy-pasteable examples

Assumes `WPE_API_USER` / `WPE_API_PASS` are exported (see SKILL.md step 1)
and `jq` is available. Base URL is abbreviated as `$BASE`:

```bash
export BASE="https://api.wpengineapi.com/v1"
```

## Resolve an install name to its ID

```bash
curl -s -u "$WPE_API_USER:$WPE_API_PASS" "$BASE/installs?limit=100" \
  | jq -r '.results[] | select(.name == "reverselogistg") | .id'
```

Handle pagination if you have more than 100 installs on the account:

```bash
offset=0
while :; do
  page="$(curl -s -u "$WPE_API_USER:$WPE_API_PASS" "$BASE/installs?limit=100&offset=$offset")"
  echo "$page" | jq -r '.results[] | "\(.id)\t\(.name)\t\(.environment)"'
  next="$(echo "$page" | jq -r '.next // empty')"
  [ -z "$next" ] && break
  offset=$((offset + 100))
done
```

## Backup + poll until complete

```bash
INSTALL_ID="..."

backup_id="$(curl -s -u "$WPE_API_USER:$WPE_API_PASS" \
  -X POST "$BASE/installs/$INSTALL_ID/backups" \
  -H "Content-Type: application/json" \
  -d '{"description":"Pre-clone safety backup","notification_emails":["you@example.com"]}' \
  | jq -r '.id')"

echo "Backup requested: $backup_id"

while :; do
  status="$(curl -s -u "$WPE_API_USER:$WPE_API_PASS" \
    "$BASE/installs/$INSTALL_ID/backups/$backup_id" | jq -r '.status')"
  echo "  status: $status"
  case "$status" in
    completed) echo "Backup complete."; break ;;
    aborted) echo "Backup ABORTED." >&2; exit 1 ;;
  esac
  sleep 30
done
```

## Copy an environment (destructive — see SKILL.md warning)

```bash
SOURCE_ID="..."   # e.g. production
DEST_ID="..."     # e.g. staging — THIS GETS OVERWRITTEN

curl -s -u "$WPE_API_USER:$WPE_API_PASS" \
  -X POST "$BASE/install_copy" \
  -H "Content-Type: application/json" \
  -d "{
    \"source_environment_id\": \"$SOURCE_ID\",
    \"destination_environment_id\": \"$DEST_ID\",
    \"notification_emails\": [\"you@example.com\"],
    \"custom_options\": {
      \"include_files\": true,
      \"include_db\": true
    }
  }"
```

Files-only (skip the DB entirely):

```bash
    "custom_options": {"include_files": true, "include_db": false}
```

DB-only, specific tables:

```bash
    "custom_options": {
      "include_files": false,
      "include_db": true,
      "db_tables": ["wp_posts", "wp_postmeta"]
    }
```

## Purge cache (respect the 60s/install rate limit)

```bash
for type in object page cdn; do
  curl -s -u "$WPE_API_USER:$WPE_API_PASS" \
    -X POST "$BASE/installs/$INSTALL_ID/purge_cache" \
    -H "Content-Type: application/json" \
    -d "{\"type\":\"$type\"}"
  sleep 61   # each call is a distinct rate-limit bucket per install; still don't hammer it
done
```

Or just `{"type": "all"}` in one call instead of looping types.

## Add a cache exclusion without losing the others

`PUT .../cache_exclusions` replaces the whole list. Read the current list,
append to it, and send it all back. `cookie` rules come back in the list and
are ignored on write, so it is safe to send them back unchanged.

```bash
current="$(curl -s -u "$WPE_API_USER:$WPE_API_PASS" \
  "$BASE/installs/$INSTALL_ID/cache_exclusions?limit=100")"

echo "$current" \
  | jq '{exclusions: (.results + [{"type": "url path", "value": "^/my-account/"}])}' \
  | curl -s -u "$WPE_API_USER:$WPE_API_PASS" \
      -X PUT "$BASE/installs/$INSTALL_ID/cache_exclusions" \
      -H "Content-Type: application/json" \
      --data-binary @-
```

Each `value` is a regular expression. If there are more than 100 rules, follow
`next` to page through them before you write.

## List domains for an install

```bash
curl -s -u "$WPE_API_USER:$WPE_API_PASS" \
  "$BASE/installs/$INSTALL_ID/domains" | jq '.'
```

## Sanity-check auth before anything else

```bash
curl -s -o /dev/null -w '%{http_code}\n' \
  -u "$WPE_API_USER:$WPE_API_PASS" "$BASE/user"
# expect 200; 401 means bad/revoked credentials
```
