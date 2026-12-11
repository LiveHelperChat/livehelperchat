<?php

/**
 * Creates or updates a Live Helper Chat back-office operator for E2E tests.
 *
 * Safety guards:
 *   - CLI-only (HTTP requests return 403).
 *   - Refuses to modify a database whose name does not contain "test" or whose
 *     host is not local (127.0.0.1, localhost, ::1, host.docker.internal),
 *     unless --force or LHC_ALLOW_DB_RESET=1 is explicitly provided.
 *
 * Usage:
 *   php e2e/scripts/provision-admin.php [username] [password] [--force]
 *
 * Defaults to `admin` / `admin`. Reads database credentials from LHC_DB_*
 * environment variables, falling back to lhc_web/settings/settings.ini.php.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$force = getenv('LHC_ALLOW_DB_RESET') === '1';
$positional = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--force' || $arg === '-f') {
        $force = true;
    } else {
        $positional[] = $arg;
    }
}

$username = $positional[0] ?? (getenv('LHC_USERNAME') ?: 'admin');
$password = $positional[1] ?? (getenv('LHC_PASSWORD') ?: 'admin');

$host = getenv('LHC_DB_HOST') ?: '';
$port = getenv('LHC_DB_PORT') ?: '3306';
$database = getenv('LHC_DB_DATABASE') ?: '';
$dbUser = getenv('LHC_DB_USERNAME');
$dbPass = getenv('LHC_DB_PASSWORD');

if ($host === '' || $database === '') {
    $settingsFile = __DIR__ . '/../../lhc_web/settings/settings.ini.php';
    if (file_exists($settingsFile)) {
        $settings = require $settingsFile;
        $dbCfg = $settings['settings']['db'] ?? [];
        $host = $host ?: ($dbCfg['host'] ?? '127.0.0.1');
        $port = (string)($dbCfg['port'] ?? $port);
        $database = $database ?: ($dbCfg['database'] ?? '');
        if ($dbUser === false) {
            $dbUser = $dbCfg['user'] ?? '';
        }
        if ($dbPass === false) {
            $dbPass = $dbCfg['password'] ?? '';
        }
    }
}

if ($host === '' || $database === '') {
    fwrite(STDERR, "Database connection is not configured. Set LHC_DB_HOST and LHC_DB_DATABASE.\n");
    exit(1);
}

$allowedLocalHosts = ['127.0.0.1', 'localhost', '::1', 'host.docker.internal'];
$isLocalHost = in_array(strtolower($host), $allowedLocalHosts, true);
$isTestDatabase = stripos($database, 'test') !== false;

if (!$force && (!$isLocalHost || !$isTestDatabase)) {
    fwrite(
        STDERR,
        sprintf(
            "Refusing to provision admin operator in database \"%s\" on \"%s\": only local hosts (%s) and databases containing \"test\" in their name are allowed by default.\n" .
            "Pass --force or set LHC_ALLOW_DB_RESET=1 if you really intend to modify this database.\n",
            $database,
            $host,
            implode(', ', $allowedLocalHosts)
        )
    );
    exit(1);
}

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
$pdo = new PDO($dsn, $dbUser !== false ? $dbUser : null, $dbPass !== false ? $dbPass : null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Matches erLhcoreClassModelUser::setPassword() used by Live Helper Chat.
$hash = password_hash($password, PASSWORD_DEFAULT);
$now = time();

$stmt = $pdo->prepare('SELECT id FROM lh_users WHERE username = :username LIMIT 1');
$stmt->execute([':username' => $username]);
$user = $stmt->fetch();

if ($user === false) {
    $insert = $pdo->prepare(
        'INSERT INTO lh_users (
            username, password, email, time_zone, name, surname, filepath, filename,
            job_title, departments_ids, chat_nickname, xmpp_username, session_id, avatar,
            operation_admin, skype, exclude_autoasign, disabled, hide_online, all_departments,
            invisible_mode, inactive_mode, rec_per_req, auto_accept, max_active_chats,
            pswd_updated, attr_int_1, attr_int_2, attr_int_3
        ) VALUES (
            :username, :password, :email, "", :name, "", "", "",
            "", "", "", "", "", "",
            "", "", 0, 0, 0, 1,
            0, 0, 0, 0, 0,
            :pswd_updated, 0, 0, 0
        )'
    );
    $insert->execute([
        ':username' => $username,
        ':password' => $hash,
        ':email' => $username . '@example.com',
        ':name' => $username,
        ':pswd_updated' => $now,
    ]);
    $userId = (int)$pdo->lastInsertId();

    $groupExists = (int)$pdo->query('SELECT COUNT(*) FROM lh_group WHERE id = 1')->fetchColumn();
    if ($groupExists > 0) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM lh_groupuser WHERE group_id = 1 AND user_id = :user_id');
        $check->execute([':user_id' => $userId]);
        if ((int)$check->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO lh_groupuser (group_id, user_id) VALUES (1, :user_id)')
                ->execute([':user_id' => $userId]);
        }
    }

    echo "Created operator [{$username}] with the given password.\n";
    exit(0);
}

$update = $pdo->prepare(
    'UPDATE lh_users SET password = :password, disabled = 0, force_logout = 0, pswd_updated = :pswd_updated WHERE id = :id'
);
$update->execute([
    ':password' => $hash,
    ':pswd_updated' => $now,
    ':id' => $user['id'],
]);

echo "Updated the password for operator [{$username}].\n";
