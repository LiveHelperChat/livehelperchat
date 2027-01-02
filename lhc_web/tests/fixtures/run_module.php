<?php

/**
 * Runs a module script in its own process, for modules which end with `exit`.
 *
 * Usage: php tests/fixtures/run_module.php '<json>'
 * JSON: {"module": "modules/lhsurvey/backtochat.php", "params": {...}, "stale_chat": {"id": 1, "attributes": {...}}}
 *
 * `stale_chat` puts a chat copy with changed attributes into the `fetch` cache, the same as a
 * request which loaded the chat before a concurrent change.
 *
 * `get` and `post` are `$_GET` and `$_POST`.
 * `form_post` is `$_POST` which is also visible to `ezcInputForm` (`filter_input` ignores `$_POST` in CLI).
 * `user_id` is a logged in operator.
 * `body` is the raw request body, returned by `php://input`.
 * `url_params` are unordered URL parameters read from the URL itself, e.g. {"page": 2} for `lhPaginator`.
 * `print_result` prints `$Result['content']`, for modules which do not `exit`.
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

$_GET = (array)($args['get'] ?? []);
$_POST = (array)($args['post'] ?? []);

if (isset($args['form_post'])) {
    $_POST = (array)$args['form_post'];

    class ezcInputForm
    {
        public function __construct(...$args) {}
        public function hasValidData($name) { return isset($_POST[$name]); }
        public function __get($name) { return $_POST[$name]; }
    }
}

if (isset($args['body'])) {
    class RunModulePhpStream
    {
        public static $body = '';
        public $context;
        private $position = 0;
        public function stream_open($path, $mode, $options, &$opened) { return $path === 'php://input'; }
        public function stream_read($count) { $data = substr(self::$body, $this->position, $count); $this->position += strlen($data); return $data; }
        public function stream_eof() { return $this->position >= strlen(self::$body); }
        public function stream_stat() { return []; }
    }
    RunModulePhpStream::$body = (string)$args['body'];
    stream_wrapper_unregister('php');
    stream_wrapper_register('php', 'RunModulePhpStream');
}

if (!empty($args['user_id'])) {
    erLhcoreClassUser::instance()->setLoggedUser((int)$args['user_id'], false, true);
}

if (!empty($args['url_params'])) {
    $url = erLhcoreClassURL::getInstance();
    $urlCfg = ezcUrlConfiguration::getInstance();
    foreach ($args['url_params'] as $name => $value) {
        $urlCfg->addUnorderedParameter($name);
    }
    $url->applyConfiguration($urlCfg);
    foreach ($args['url_params'] as $name => $value) {
        // Nested array, because a plain value is not set if parameter is not in the URL yet
        $url->setParam($name, [[(string)$value]]);
    }
}

$currentUser = erLhcoreClassUser::instance();

$Params = (array)($args['params'] ?? []);
$Result = [];

chdir($basePath);

include $basePath . '/' . $args['module'];

if (!empty($args['print_result'])) {
    echo $Result['content'] ?? '';
}
