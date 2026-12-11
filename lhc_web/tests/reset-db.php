<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

/**
 * Reset the PHPUnit test database from tests/fixtures/schema.sql (or a custom SQL file).
 *
 * Connection resolution matches Tests\Unit\LegacyTestCase:
 *   1. LHC_DB_* environment variables (highest priority)
 *   2. lhc_web/settings/settings.ini.php (settings.db)
 *   3. Local defaults (127.0.0.1:3306, user: root, database: testing)
 *
 * Safety guards:
 *   - CLI-only (HTTP requests return 403).
 *   - Refuses to reset a database whose name does not contain "test" or whose
 *     host is not local (127.0.0.1, localhost, ::1, host.docker.internal),
 *     unless --force or LHC_ALLOW_DB_RESET=1 is explicitly provided.
 *
 * Usage:
 *   composer test:reset-db
 *   composer test:reset-db -- path/to/schema.sql
 *   composer test:reset-db -- --force
 */

$baseDir = dirname(__DIR__);
$force = getenv('LHC_ALLOW_DB_RESET') === '1';
$sqlFile = null;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--force' || $arg === '-f') {
        $force = true;
    } elseif ($sqlFile === null) {
        $sqlFile = $arg;
    }
}

$sqlFile = $sqlFile ?? ($baseDir . '/tests/fixtures/schema.sql');

if (!is_file($sqlFile) || !is_readable($sqlFile)) {
    fwrite(STDERR, "Error: SQL fixture file not found or not readable: {$sqlFile}\n");
    exit(1);
}

// 1. Defaults
$config = [
    'host' => '127.0.0.1',
    'port' => '3306',
    'database' => 'testing',
    'user' => 'root',
    'password' => '',
];

// 2. Fallback to settings/settings.ini.php if present
$settingsFile = $baseDir . '/settings/settings.ini.php';
if (is_file($settingsFile)) {
    $settings = require $settingsFile;
    $dbSettings = $settings['settings']['db'] ?? [];
    foreach (['host', 'port', 'database', 'user', 'password'] as $key) {
        if (array_key_exists($key, $dbSettings) && $dbSettings[$key] !== null) {
            if ($key === 'password' || (string)$dbSettings[$key] !== '') {
                $config[$key] = (string)$dbSettings[$key];
            }
        }
    }
}

// 3. Environment variable overrides (same as LegacyTestCase)
$envMap = [
    'LHC_DB_HOST' => 'host',
    'LHC_DB_PORT' => 'port',
    'LHC_DB_DATABASE' => 'database',
    'LHC_DB_USERNAME' => 'user',
    'LHC_DB_PASSWORD' => 'password',
];

foreach ($envMap as $envVar => $key) {
    $val = getenv($envVar);
    if ($val !== false) {
        if ($key === 'password' || $key === 'user' || $val !== '') {
            $config[$key] = $val;
        }
    }
}

if ($config['database'] === '') {
    fwrite(STDERR, "Error: Database name is empty. Set LHC_DB_DATABASE or configure settings/settings.ini.php.\n");
    exit(1);
}

$allowedLocalHosts = ['127.0.0.1', 'localhost', '::1', 'host.docker.internal'];
$isLocalHost = in_array(strtolower($config['host']), $allowedLocalHosts, true);
$isTestDatabase = stripos($config['database'], 'test') !== false;

if (!$force && (!$isLocalHost || !$isTestDatabase)) {
    fwrite(
        STDERR,
        sprintf(
            "Refusing to reset database \"%s\" on \"%s\": only local hosts (%s) and databases containing \"test\" in their name are allowed by default.\n" .
            "Pass --force or set LHC_ALLOW_DB_RESET=1 if you really intend to wipe this database.\n",
            $config['database'],
            $config['host'],
            implode(', ', $allowedLocalHosts)
        )
    );
    exit(1);
}

$mysqlBaseCmd = ['mysql'];
if ($config['host'] !== '') {
    $mysqlBaseCmd[] = '-h';
    $mysqlBaseCmd[] = $config['host'];
}
if ($config['port'] !== '') {
    $mysqlBaseCmd[] = '-P';
    $mysqlBaseCmd[] = (string)$config['port'];
}
if ($config['user'] !== '') {
    $mysqlBaseCmd[] = '-u';
    $mysqlBaseCmd[] = $config['user'];
}

$childEnv = getenv();
if (!is_array($childEnv)) {
    $childEnv = [];
}
if ($config['password'] !== '') {
    $childEnv['MYSQL_PWD'] = $config['password'];
} else {
    unset($childEnv['MYSQL_PWD']);
}

$runMysql = static function (array $cmd, array $descriptors, ?string $stdinData = null) use ($childEnv): int {
    $pipes = [];
    $proc = proc_open($cmd, $descriptors, $pipes, null, $childEnv);
    if (!is_resource($proc)) {
        fwrite(STDERR, "Error: Failed to execute mysql client. Ensure the `mysql` CLI is installed and in PATH.\n");
        return 1;
    }

    if ($stdinData !== null && isset($pipes[0])) {
        fwrite($pipes[0], $stdinData);
        fclose($pipes[0]);
    }

    return proc_close($proc);
};

$displayPath = str_starts_with($sqlFile, $baseDir . '/')
    ? substr($sqlFile, strlen($baseDir) + 1)
    : $sqlFile;

$start = microtime(true);
fwrite(
    STDOUT,
    sprintf(
        "Resetting database \"%s\" on %s:%s using %s...\n",
        $config['database'],
        $config['host'],
        $config['port'],
        $displayPath
    )
);

// Ensure database exists
$escapedDb = str_replace('`', '``', $config['database']);
$createSql = "CREATE DATABASE IF NOT EXISTS `{$escapedDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n";

$exitCode = $runMysql(
    $mysqlBaseCmd,
    [
        0 => ['pipe', 'r'],
        1 => STDOUT,
        2 => STDERR,
    ],
    $createSql
);

if ($exitCode !== 0) {
    fwrite(STDERR, "Error: Failed to create/verify database \"{$config['database']}\" (exit code {$exitCode}).\n");
    exit($exitCode);
}

// Import schema SQL
$importCmd = array_merge($mysqlBaseCmd, [$config['database']]);
$exitCode = $runMysql(
    $importCmd,
    [
        0 => ['file', $sqlFile, 'r'],
        1 => STDOUT,
        2 => STDERR,
    ]
);

if ($exitCode !== 0) {
    fwrite(STDERR, "Error: Failed to import {$displayPath} into \"{$config['database']}\" (exit code {$exitCode}).\n");
    exit($exitCode);
}

$elapsed = microtime(true) - $start;
fwrite(STDOUT, sprintf("Database \"%s\" reset in %.2fs.\n", $config['database'], $elapsed));
