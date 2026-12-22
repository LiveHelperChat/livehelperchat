<?php

/**
 * Runs a module script in its own process, for modules which end with `exit`.
 *
 * Usage: php tests/fixtures/run_module.php '<json>'
 * JSON: {"module": "modules/lhsurvey/backtochat.php", "params": {...}, "stale_chat": {"id": 1, "attributes": {...}}}
 *
 * `stale_chat` puts a chat copy with changed attributes into the `fetch` cache, the same as a
 * request which loaded the chat before a concurrent change.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

$basePath = dirname(__DIR__, 2);

$loader = require $basePath . '/lib/vendor/autoload.php';
$loader->setPsr4('Tests\\', [$basePath . '/tests']);
require_once $basePath . '/tests/Unit/LegacyTestCase.php';

$args = json_decode($argv[1] ?? '', true);

if (!is_array($args) || !isset($args['module']) || strpos($args['module'], 'modules/') !== 0 || strpos($args['module'], '..') !== false) {
    fwrite(STDERR, "Invalid arguments\n");
    exit(1);
}

$bootstrap = new class('bootstrap') extends \Tests\Unit\LegacyTestCase {
    public function boot()
    {
        $this->loadLegacyClasses();
    }
};
$bootstrap->boot();

$sys = erLhcoreClassSystem::instance();
$sys->SiteDir = $basePath . '/';
erLhcoreClassSystem::setSiteAccess(erConfigClassLhConfig::getInstance()->getSetting('site', 'default_site_access'));
$_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = $_SERVER['HTTP_USER_AGENT'] ?? 'PHPUnit';

if (isset($args['stale_chat']['id'])) {
    $stale = erLhcoreClassModelChat::fetch((int)$args['stale_chat']['id'], false);
    foreach ((array)($args['stale_chat']['attributes'] ?? []) as $attribute => $value) {
        $stale->{$attribute} = $value;
    }
    $GLOBALS['erLhcoreClassModelChat' . (int)$args['stale_chat']['id']] = $stale;
}

$_POST = (array)($args['post'] ?? []);
$Params = (array)($args['params'] ?? []);
$Result = [];

chdir($basePath);

include $basePath . '/' . $args['module'];
