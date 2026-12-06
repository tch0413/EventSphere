<?php
declare(strict_types=1);

/** Development-tool isolation only. Does not change web application business rules. */
function validateDevelopmentDatabaseSettings(array $settings, string $allow, string $keyPath, string $workspace): void {
    if ($allow !== '1') {
        throw new RuntimeException('Development database access is disabled. Read docs/development/DATABASE_ISOLATION.md.');
    }
    if (($settings['mode'] ?? '') !== 'local'
        || ($settings['host'] ?? '') !== '127.0.0.1'
        || ($settings['name'] ?? '') !== 't4y_codex_test'
        || !in_array($settings['user'] ?? '', ['t4y_codex_test_user', 't4y_codex_test_reader'], true)
        || ($settings['ca'] ?? '') !== '') {
        throw new RuntimeException('Development database target refused: explicit isolated local settings and a dedicated account are required.');
    }
    $port = (string)($settings['port'] ?? '');
    if (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
        throw new RuntimeException('Development database port is invalid.');
    }
    $normalize = static fn(string $path): string => strtolower(str_replace('\\', '/', $path));
    $expected = rtrim($normalize($workspace), '/') . '/storage/development/app.key';
    if ($normalize($keyPath) !== $expected) {
        throw new RuntimeException('Development utilities require the separate storage/development/app.key path.');
    }
}

function requireDevelopmentDatabaseAccess(): void {
    if (PHP_SAPI !== 'cli' || (defined('T4Y_OFFLINE_CHECK') && T4Y_OFFLINE_CHECK)) {
        throw new RuntimeException('Database access is not permitted by this execution context.');
    }
    // Resolve each value through cfg(): environment overrides cannot evade validation.
    // Do not call databaseSettings() here: shared settings can read a private app key.
    validateDevelopmentDatabaseSettings([
        'mode' => cfg('DB_MODE', ''), 'host' => cfg('DB_HOST', ''),
        'port' => cfg('DB_PORT', ''), 'name' => cfg('DB_NAME', ''),
        'user' => cfg('DB_USER', ''), 'ca' => cfg('DB_SSL_CA', ''),
    ], (string)getenv('T4Y_ALLOW_DEV_DATABASE'), cfg('APP_KEY_FILE', ''), dirname(__DIR__));

    // Reject existing symlinks/junctions that redirect the development key outside its path.
    $root = realpath(dirname(__DIR__));
    foreach (['storage', 'storage/development', 'storage/development/app.key'] as $relative) {
        $path = dirname(__DIR__) . '/' . $relative;
        if (!file_exists($path) && !is_link($path)) continue;
        $resolved = realpath($path);
        $expected = str_replace('\\', '/', (string)$root) . '/' . $relative;
        if ($resolved === false || strcasecmp(str_replace('\\', '/', $resolved), $expected) !== 0) {
            throw new RuntimeException('Development key location must not be redirected.');
        }
    }
}


/** Operational local job mode is deliberately separate from development utilities. */
function localWorkerInvocation(): bool {
    if (PHP_SAPI !== 'cli') return false;
    $args = $_SERVER['argv'] ?? [];
    if (count($args) !== 2 || !in_array($args[1], ['--check-local-operational', '--run-local-operational'], true)) return false;
    $expected = realpath(dirname(__DIR__).'/scripts/jobs.php');
    $entry = realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $first = realpath(get_included_files()[0] ?? '');
    return $expected !== false && $entry === $expected && $first === $expected;
}

function validateLocalWorkerSettings(array $s, array $private, bool $locked, bool $selected, string $devOptIn): void {
    if ($locked || !$selected || $devOptIn === '1' || ($private['T4Y_LOCAL_WORKER_ENABLED'] ?? '') !== '1') {
        throw new RuntimeException('Local operational worker is not authorised.');
    }
    $name = (string)($private['T4Y_LOCAL_WORKER_DB_NAME'] ?? '');
    $user = (string)($private['T4Y_LOCAL_WORKER_DB_USER'] ?? '');
    if (($s['mode'] ?? '') !== 'local' || ($s['host'] ?? '') !== '127.0.0.1'
        || ($s['port'] ?? 0) !== 3306 || ($s['ca'] ?? '') !== ''
        || $name === '' || $user === '' || strtolower($user) === 'root'
        || in_array(strtolower($name), ['mysql','information_schema','performance_schema','sys','test','t4y_codex_test','eventsphere_integrated_test'], true)
        || in_array(strtolower($user), ['t4y_codex_test_user','t4y_codex_test_reader'], true)
        || ($s['name'] ?? '') !== $name || ($s['user'] ?? '') !== $user
        || ($s['password'] ?? '') === '') {
        throw new RuntimeException('Local operational worker database target refused.');
    }
    foreach (['DB_MODE'=>'mode','DB_HOST'=>'host','DB_PORT'=>'port','DB_NAME'=>'name','DB_USER'=>'user','DB_PASSWORD'=>'password'] as $key=>$field) {
        if (!array_key_exists($key,$private) || (string)$private[$key] !== (string)$s[$field]) {
            throw new RuntimeException('Local operational worker configuration mismatch.');
        }
    }
}

function requireLocalWorkerAccess(bool $selected): void {
    if (!localWorkerInvocation() || (defined('T4Y_OFFLINE_CHECK') && T4Y_OFFLINE_CHECK)) {
        throw new RuntimeException('Local operational worker context refused.');
    }
    foreach (['DB_MODE','DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASSWORD','DB_SSL_CA','APP_KEY_FILE','T4Y_BASE_URL'] as $key) {
        if (getenv($key) !== false) throw new RuntimeException('Remove inherited database/application configuration overrides before running the local worker.');
    }
    $file = __DIR__.'/database.local.php';
    if (!is_file($file)) throw new RuntimeException('Private worker configuration missing.');
    $private = require $file;
    if (!is_array($private)) throw new RuntimeException('Private worker configuration invalid.');
    validateLocalWorkerSettings(databaseSettings(), $private, is_file(__DIR__.'/development.lock'), $selected, (string)getenv('T4Y_ALLOW_DEV_DATABASE'));
    if (str_contains(strtolower(str_replace('\\','/',appKeyPath())), '/storage/development/')) {
        throw new RuntimeException('Operational worker must not use the development application key.');
    }
    appKey(); // Confirm existing key can be loaded before any worker database access.
}
