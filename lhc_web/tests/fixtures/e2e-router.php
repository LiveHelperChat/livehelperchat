<?php
/**
 * Router for PHP's built-in web server, used by end-to-end tests in tests/Feature.
 *
 *   LHC_E2E_ROOT=/path/to/lhc_web php -S 127.0.0.1:PORT tests/fixtures/e2e-router.php
 *
 * Every request is served by index.php, with LHC_DB_* environment variables applied on top of
 * settings.ini.php the same way tests/Unit/LegacyTestCase.php does, so requests hit the test database.
 */

if (PHP_SAPI !== 'cli-server' || ($root = getenv('LHC_E2E_ROOT')) === false || !is_file($root . '/index.php')) {
    http_response_code(403);
    exit;
}

chdir($root);

require_once 'lib/vendor/autoload.php';
require_once 'ezcomponents/Base/src/base.php';
spl_autoload_register(array('ezcBase', 'autoload'), true, false);

$cfg = erConfigClassLhConfig::getInstance();
foreach (['LHC_DB_HOST' => 'host', 'LHC_DB_USERNAME' => 'user', 'LHC_DB_PASSWORD' => 'password', 'LHC_DB_DATABASE' => 'database', 'LHC_DB_PORT' => 'port'] as $env => $setting) {
    if (($envValue = getenv($env)) !== false && ($envValue !== '' || $setting == 'password' || $setting == 'user')) {
        $cfg->setSetting('db', $setting, $setting == 'port' ? (int)$envValue : $envValue);
    }
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $root . '/index.php';
