<?php

if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit;
}

/**
 * Router script for PHP's built-in web server used by Playwright E2E tests.
 *
 * Started from lhc_web/ via:
 *   php -S 127.0.0.1:8000 ../e2e/router.php
 */

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Lightweight health check endpoint for Playwright's webServer readiness probe.
if ($uriPath === '/_e2e_health') {
    http_response_code(200);
    header('Content-Type: text/plain');
    echo 'ok';
    return true;
}

$docRoot = realpath(__DIR__ . '/../lhc_web');
chdir($docRoot);

// 1. Serve existing static assets directly (matches lhc_web/.htaccess).
$staticExtensions = '/\.(gif|jpe?g|png|bmp|css|js|svg|otf|eot|ttf|woff|woff2|mp3|ogg|wasm|wav|pdf|ico|txt|map)$/i';
$candidate = realpath($docRoot . $uriPath);
if (
    $candidate !== false &&
    str_starts_with($candidate, $docRoot . DIRECTORY_SEPARATOR) &&
    is_file($candidate) &&
    preg_match($staticExtensions, $candidate)
) {
    return false;
}

// 2. Block direct access to private directories (matches lhc_web/.htaccess).
if (preg_match('#^/(albums|bin|var|lib|cache|doc|settings|pos|modules|extension|translations|cli|tests|ezcomponents|node_modules)(/|$)#', $uriPath)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

// 3. Route everything else through lhc_web/index.php.
$_SERVER['SCRIPT_FILENAME'] = $docRoot . '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

// Allow LHC_DB_* and LHC_SECRET_HASH environment variables to override local
// settings.ini.php without modifying the working tree.
if (
    (getenv('LHC_DB_HOST') !== false && getenv('LHC_DB_HOST') !== '') ||
    (getenv('LHC_SECRET_HASH') !== false && getenv('LHC_SECRET_HASH') !== '')
) {
    require_once $docRoot . '/lib/vendor/autoload.php';
    $cfg = erConfigClassLhConfig::getInstance();

    if (($envHost = getenv('LHC_DB_HOST')) !== false && $envHost !== '') {
        $cfg->setSetting('db', 'host', $envHost);
    }
    if (($envUser = getenv('LHC_DB_USERNAME')) !== false) {
        $cfg->setSetting('db', 'user', $envUser);
    }
    if (($envPass = getenv('LHC_DB_PASSWORD')) !== false) {
        $cfg->setSetting('db', 'password', $envPass);
    }
    if (($envDb = getenv('LHC_DB_DATABASE')) !== false && $envDb !== '') {
        $cfg->setSetting('db', 'database', $envDb);
    }
    if (($envPort = getenv('LHC_DB_PORT')) !== false && $envPort !== '') {
        $cfg->setSetting('db', 'port', (int)$envPort);
    }
    if (($envSecret = getenv('LHC_SECRET_HASH')) !== false && $envSecret !== '') {
        $cfg->setSetting('site', 'installed', true);
        $cfg->setSetting('site', 'secrethash', $envSecret);
    }
}

require $docRoot . '/index.php';
