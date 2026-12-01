#!/usr/bin/env php
<?php
/**
 * Thin CLI wrapper around the WP Engine Hosting Platform API.
 *
 * Auth: reads WPE_API_USER / WPE_API_PASS from the environment. Never pass
 * credentials as CLI arguments -- they'd land in shell history and be
 * visible to anything that can read the process list.
 *
 * See ../SKILL.md for setup and usage. `php wpe-api.php` with no args (or
 * an unknown command) prints the command list below.
 */

declare(strict_types=1);

const BASE_URL = 'https://api.wpengineapi.com/v1';

function fail(string $msg, int $code = 1): void
{
    fwrite(STDERR, $msg . "\n");
    exit($code);
}

/** @return array{0: string, 1: string} */
function credentials(): array
{
    $user = getenv('WPE_API_USER');
    $pass = getenv('WPE_API_PASS');
    if ($user === false || $pass === false || $user === '' || $pass === '') {
        fail(
            "Missing credentials. Export WPE_API_USER and WPE_API_PASS first " .
            "(see SKILL.md, 'Enable API access and generate credentials')."
        );
    }
    return [$user, $pass];
}

/**
 * @param array<string,mixed>|null $body
 * @param array<string,mixed> $query
 * @return array{status:int, body:mixed, raw:string}
 */
function api_request(string $method, string $path, ?array $body = null, array $query = []): array
{
    [$user, $pass] = credentials();

    $url = BASE_URL . $path;
    if ($query !== []) {
        $sep = str_contains($path, '?') ? '&' : '?';
        $url .= $sep . http_build_query($query);
    }

    $ch = curl_init($url);
    if ($ch === false) {
        fail('Failed to initialize curl.');
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => "$user:$pass",
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_TIMEOUT => 60,
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    }

    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        fail("curl error: $err");
    }
    /** @var string $raw */
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    // No curl_close(): CurlHandle is closed automatically on GC since PHP 8.0
    // (curl_close() itself is a no-op there, and deprecated as of PHP 8.5).

    $decoded = $raw === '' ? null : json_decode($raw, true);

    return ['status' => $status, 'body' => $decoded, 'raw' => $raw];
}

/**
 * Exits with the raw response body on stderr if the status isn't in
 * $okCodes. Otherwise returns the decoded body.
 *
 * @param array{status:int, body:mixed, raw:string} $resp
 * @param int[] $okCodes
 * @return mixed
 */
function require_ok(array $resp, array $okCodes = [200, 202])
{
    if (!in_array($resp['status'], $okCodes, true)) {
        fwrite(STDERR, "HTTP {$resp['status']}\n");
        fwrite(STDERR, ($resp['raw'] !== '' ? $resp['raw'] : '(empty body)') . "\n");
        exit(1);
    }
    return $resp['body'];
}

function print_json(mixed $data): void
{
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}

// ---------------------------------------------------------------------
// Subcommands
// ---------------------------------------------------------------------

/** @param string[] $args */
function cmd_request(array $args): void
{
    if (count($args) < 2) {
        fail("Usage: request <METHOD> <PATH> [--query=k=v&k2=v2] [--data='{\"k\":\"v\"}']");
    }
    $method = strtoupper(array_shift($args));
    $path = array_shift($args);

    $query = [];
    $body = null;
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--query=')) {
            parse_str(substr($arg, strlen('--query=')), $query);
        } elseif (str_starts_with($arg, '--data=')) {
            $json = substr($arg, strlen('--data='));
            $body = json_decode($json, true);
            if ($body === null && trim($json) !== 'null') {
                fail("Invalid JSON in --data: $json");
            }
        }
    }

    $resp = api_request($method, $path, $body, $query);
    print_json($resp['body'] ?? $resp['raw']);
    if ($resp['status'] >= 400) {
        exit(1);
    }
}

function cmd_whoami(): void
{
    $resp = api_request('GET', '/user');
    print_json(require_ok($resp, [200]));
}

/** @return array<int, array<string,mixed>> */
function all_installs(): array
{
    $results = [];
    $offset = 0;
    do {
        $page = require_ok(api_request('GET', '/installs', null, ['limit' => 100, 'offset' => $offset]), [200]);
        $pageResults = $page['results'] ?? [];
        $results = array_merge($results, $pageResults);
        $offset += 100;
        $total = $page['count'] ?? count($results);
    } while ($total > count($results) && $pageResults !== []);
    return $results;
}

/** @param string[] $args */
function cmd_installs(array $args): void
{
    $filter = $args[0] ?? null;
    $installs = all_installs();
    if ($filter !== null) {
        $installs = array_values(array_filter(
            $installs,
            fn(array $i): bool => str_contains($i['name'] ?? '', $filter)
        ));
    }
    if ($installs === []) {
        fwrite(STDERR, "(no installs found)\n");
        return;
    }
    foreach ($installs as $i) {
        printf("%-36s  %-16s  %-12s\n", $i['id'] ?? '?', $i['name'] ?? '?', $i['environment'] ?? '?');
    }
}

/** @param string[] $args */
function cmd_install_id(array $args): void
{
    $name = $args[0] ?? null;
    if ($name === null) {
        fail('Usage: install-id <exact-name>');
    }
    foreach (all_installs() as $i) {
        if (($i['name'] ?? null) === $name) {
            echo $i['id'] . "\n";
            return;
        }
    }
    fail("No install found with name '$name' (case-sensitive, exact match — try 'installs $name' to search).");
}

/** @param string[] $args */
function cmd_backup(array $args): void
{
    [$installId, $description, $email] = array_pad($args, 3, null);
    if ($installId === null || $description === null || $email === null) {
        fail('Usage: backup <install_id> <description> <notification_email>');
    }
    $resp = require_ok(api_request('POST', "/installs/$installId/backups", [
        'description' => $description,
        'notification_emails' => [$email],
    ]), [202]);
    print_json($resp);
}

/** @param string[] $args */
function cmd_backup_status(array $args): void
{
    [$installId, $backupId] = array_pad($args, 2, null);
    if ($installId === null || $backupId === null) {
        fail('Usage: backup-status <install_id> <backup_id>');
    }
    $resp = require_ok(api_request('GET', "/installs/$installId/backups/$backupId"), [200]);
    print_json($resp);
}

/** @param string[] $args */
function cmd_backup_wait(array $args): void
{
    [$installId, $backupId, $timeoutArg] = array_pad($args, 3, null);
    if ($installId === null || $backupId === null) {
        fail('Usage: backup-wait <install_id> <backup_id> [timeout_seconds=1800]');
    }
    $timeout = $timeoutArg !== null ? (int) $timeoutArg : 1800;
    $start = time();

    while (true) {
        $resp = require_ok(api_request('GET', "/installs/$installId/backups/$backupId"), [200]);
        $status = $resp['status'] ?? 'unknown';
        fwrite(STDERR, "  status: $status\n");

        if ($status === 'completed') {
            print_json($resp);
            return;
        }
        if ($status === 'aborted') {
            print_json($resp);
            exit(1);
        }
        if (time() - $start > $timeout) {
            fail("Timed out after {$timeout}s waiting for backup $backupId (still '$status').");
        }
        sleep(15);
    }
}

/** @param string[] $args */
function cmd_copy(array $args): void
{
    [$sourceId, $destId, $email] = array_pad(array_slice($args, 0, 3), 3, null);
    if ($sourceId === null || $destId === null || $email === null) {
        fail(
            'Usage: copy <source_install_id> <dest_install_id> <notification_email> ' .
            '[--no-files] [--no-db] [--tables=t1,t2]'
        );
    }

    $includeFiles = true;
    $includeDb = true;
    $tables = null;
    foreach (array_slice($args, 3) as $arg) {
        if ($arg === '--no-files') {
            $includeFiles = false;
        } elseif ($arg === '--no-db') {
            $includeDb = false;
        } elseif (str_starts_with($arg, '--tables=')) {
            $tables = explode(',', substr($arg, strlen('--tables=')));
        }
    }
    if (!$includeFiles && !$includeDb) {
        fail('--no-files and --no-db together would copy nothing.');
    }
    if ($tables !== null && !$includeDb) {
        fail('--tables requires the DB to be included (drop --no-db).');
    }

    $customOptions = ['include_files' => $includeFiles, 'include_db' => $includeDb];
    if ($tables !== null) {
        $customOptions['db_tables'] = $tables;
    }

    $what = $includeFiles && $includeDb ? 'files and database' : ($includeFiles ? 'files only' : 'database only');
    fwrite(STDERR, "WARNING: this OVERWRITES destination install $destId's $what. Ctrl-C now to abort.\n");
    fwrite(STDERR, "Take a backup of the destination first if you might need it back — see 'backup'.\n");
    fwrite(STDERR, "Proceeding in 5 seconds...\n");
    sleep(5);

    $resp = require_ok(api_request('POST', '/install_copy', [
        'source_environment_id' => $sourceId,
        'destination_environment_id' => $destId,
        'notification_emails' => [$email],
        'custom_options' => $customOptions,
    ]), [202]);
    print_json($resp);
    fwrite(STDERR, "Accepted (async) — no status endpoint for this operation; watch for the notification email.\n");
}

/** @param string[] $args */
function cmd_purge_cache(array $args): void
{
    [$installId, $type] = array_pad($args, 2, null);
    if ($installId === null) {
        fail('Usage: purge-cache <install_id> [object|page|cdn|all]  (default: all)');
    }
    $type ??= 'all';
    $resp = require_ok(api_request('POST', "/installs/$installId/purge_cache", ['type' => $type]), [202]);
    print_json($resp);
}

// ---------------------------------------------------------------------
// Dispatch
// ---------------------------------------------------------------------

/** @param string[] $args */
function print_usage(): void
{
    fwrite(STDERR, <<<USAGE
    Usage: php wpe-api.php <command> [args...]

    Commands:
      whoami                                          verify auth
      installs [name-substring]                       list installs (paginated automatically)
      install-id <exact-name>                         resolve short name -> install_id (UUID)
      backup <install_id> <description> <email>       create a backup
      backup-status <install_id> <backup_id>          check backup status once
      backup-wait <install_id> <backup_id> [timeout]  poll until completed/aborted (default 1800s)
      copy <source_id> <dest_id> <email> [flags]      install_copy -- DESTRUCTIVE to dest, see SKILL.md
        --no-files / --no-db / --tables=t1,t2
      purge-cache <install_id> [type]                 object|page|cdn|all (default: all)
      request <METHOD> <PATH> [--query=] [--data=]    raw call to any endpoint

    Requires WPE_API_USER / WPE_API_PASS in the environment. See ../SKILL.md.
    USAGE . "\n");
}

/** @var array<string, callable(string[]): void> $commands */
$commands = [
    'request' => 'cmd_request',
    'whoami' => fn(array $args) => cmd_whoami(),
    'installs' => 'cmd_installs',
    'install-id' => 'cmd_install_id',
    'backup' => 'cmd_backup',
    'backup-status' => 'cmd_backup_status',
    'backup-wait' => 'cmd_backup_wait',
    'copy' => 'cmd_copy',
    'purge-cache' => 'cmd_purge_cache',
];

$args = $argv;
array_shift($args); // script name
$cmd = array_shift($args);

if ($cmd === null || !isset($commands[$cmd])) {
    print_usage();
    exit($cmd === null ? 0 : 1);
}

$commands[$cmd]($args);
