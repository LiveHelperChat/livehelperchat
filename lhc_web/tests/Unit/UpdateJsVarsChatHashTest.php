<?php

namespace Tests\Unit;

/**
 * chat/updatejsvars with only `(vid)` picked the visitor's current chat and skipped the chat hash check,
 * so anyone knowing the `vid` could rewrite the variables of an ongoing chat. Chat variables must be
 * updated only when the request carries the chat hash.
 */
class UpdateJsVarsChatHashTest extends LegacyTestCase
{
    private $chat = null;

    private $onlineUser = null;

    private $chatVariable = null;

    private $jsKey = '';

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = bin2hex(random_bytes(4));
        $this->jsKey = 'tstvar_' . $suffix;

        $this->chatVariable = new \erLhAbstractModelChatVariable();
        $this->chatVariable->var_name = 'Test variable';
        $this->chatVariable->var_identifier = 'tstvar_' . $suffix;
        $this->chatVariable->js_variable = 'lhc_var.' . $this->jsKey;
        $this->chatVariable->type = 0;
        $this->chatVariable->inv = 1;
        $this->chatVariable->dep_id = 0;
        $this->chatVariable->persistent = 0;
        $this->chatVariable->saveThis();

        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Visitor';
        $this->chat->status = \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT;
        $this->chat->hash = bin2hex(random_bytes(20));
        $this->chat->time = time();
        $this->chat->dep_id = 0;
        $this->chat->chat_variables = json_encode([$this->chatVariable->var_identifier => 'original']);
        $this->chat->saveThis();

        $this->onlineUser = new \erLhcoreClassModelChatOnlineUser();
        $this->onlineUser->vid = bin2hex(random_bytes(16));
        $this->onlineUser->ip = '127.0.0.1';
        $this->onlineUser->chat_id = $this->chat->id;
        $this->onlineUser->last_visit = time();
        $this->onlineUser->saveThis();

        $this->chat->online_user_id = $this->onlineUser->id;
        $this->chat->updateThis(['update' => ['online_user_id']]);
    }

    protected function tearDown(): void
    {
        $this->onlineUser instanceof \erLhcoreClassModelChatOnlineUser && $this->onlineUser->removeThis();
        $this->chat instanceof \erLhcoreClassModelChat && $this->chat->removeThis();
        $this->chatVariable instanceof \erLhAbstractModelChatVariable && $this->chatVariable->removeThis();
        parent::tearDown();
    }

    private function storedValue()
    {
        $chat = \erLhcoreClassModelChat::fetch($this->chat->id, false);
        $variables = json_decode((string)$chat->chat_variables, true);
        return is_array($variables) && isset($variables[$this->chatVariable->var_identifier]) ? $variables[$this->chatVariable->var_identifier] : null;
    }

    private function runUpdateJsVars(array $unordered, $value)
    {
        $params = array_merge(['vid' => '', 'hash' => '', 'hash_resume' => '', 'userinit' => '', 'encrypted' => ''], $unordered);

        $payload = [
            'public_path' => self::$legacyBasePath,
            'params' => ['user_parameters' => [], 'user_parameters_unordered' => $params],
            'post' => ['data' => json_encode([$this->jsKey => $value])],
        ];

        $bootstrap = <<<'PHP'
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
ini_set('display_errors', '0');
$config = json_decode(stream_get_contents(STDIN), true);
chdir($config['public_path']);
define('LHC_AUTOLOADED', true);
require_once $config['public_path'] . '/ezcomponents/Base/src/base.php';
ezcBase::addClassRepository($config['public_path'], './lib/autoloads');
spl_autoload_register(['ezcBase', 'autoload'], true, false);
spl_autoload_register(['erLhcoreClassSystem', 'autoload'], true, false);
erLhcoreClassSystem::init();
$sys = erLhcoreClassSystem::instance();
$sys->SiteDir = $config['public_path'] . '/';
$sys->Language = 'en_EN';
$cfg = erConfigClassLhConfig::getInstance();
foreach (['LHC_DB_HOST' => 'host', 'LHC_DB_USERNAME' => 'user', 'LHC_DB_PASSWORD' => 'password', 'LHC_DB_DATABASE' => 'database', 'LHC_DB_PORT' => 'port'] as $env => $setting) {
    if (($envValue = getenv($env)) !== false && ($envValue !== '' || $setting == 'password' || $setting == 'user')) {
        $cfg->setSetting('db', $setting, $setting == 'port' ? (int)$envValue : $envValue);
    }
}
ezcBaseInit::setCallback('ezcInitDatabaseInstance', 'erLhcoreClassLazyDatabaseConfiguration');
$_POST = $config['post'];
$_GET = [];
$_SERVER = array_merge($_SERVER, ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => '127.0.0.1', 'REQUEST_URI' => '/chat/updatejsvars', 'REMOTE_ADDR' => '127.0.0.1']);
$Params = $config['params'];
include $config['public_path'] . '/modules/lhchat/updatejsvars.php';
PHP;

        $process = proc_open([PHP_BINARY, '-r', $bootstrap], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process, 'Failed to launch isolated PHP subprocess');
        fwrite($pipes[0], json_encode($payload));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $this->assertStringContainsString('"stored"', $stdout, 'Module did not finish: ' . $stdout . $stderr);
    }

    public function test_vid_alone_does_not_change_chat_variables()
    {
        $this->runUpdateJsVars(['vid' => $this->onlineUser->vid], 'spoofed');
        $this->assertSame('original', $this->storedValue());
    }

    public function test_wrong_hash_does_not_change_chat_variables()
    {
        $this->runUpdateJsVars(['vid' => $this->onlineUser->vid, 'hash' => $this->chat->id . '_WRONGHASH'], 'spoofed');
        $this->assertSame('original', $this->storedValue());

        $this->runUpdateJsVars(['vid' => $this->onlineUser->vid, 'hash' => (string)$this->chat->id], 'spoofed');
        $this->assertSame('original', $this->storedValue(), 'Hash without the secret part');
    }

    public function test_chat_hash_updates_chat_variables()
    {
        $this->runUpdateJsVars(['vid' => $this->onlineUser->vid, 'hash' => $this->chat->id . '_' . $this->chat->hash], 'updated');
        $this->assertSame('updated', $this->storedValue());
    }
}
