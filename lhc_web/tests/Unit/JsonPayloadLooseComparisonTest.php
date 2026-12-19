<?php

namespace Tests\Unit;

/**
 * Values decoded from a JSON request body keep their JSON type, and PHP `==` / non strict `in_array`
 * then match more than intended: JSON `true` loosely equals any non empty string and numeric strings
 * are compared as numbers (`"1e3" == "1000"`, `"0e1..." == "0"`). Comparisons against visitor or
 * webhook supplied values must be type aware.
 */
class JsonPayloadLooseComparisonTest extends LegacyTestCase
{
    /**
     * md5 prefix of this name is `0e33614804004240`, which `==` treats as number 0.
     */
    const MAGIC_BUTTON_NAME = 'Button 145981';

    private $chat = null;

    private $message = null;

    protected function tearDown(): void
    {
        $this->message instanceof \erLhcoreClassModelmsg && $this->message->removeThis();
        $this->chat instanceof \erLhcoreClassModelChat && $this->chat->removeThis();
        parent::tearDown();
    }

    // -----------------------------------------------------------------------
    // Incoming webhook conditions
    // -----------------------------------------------------------------------

    private function condition($condition, $payload)
    {
        return \erLhcoreClassChatWebhookIncoming::isValidCondition('main_cond', ['main_cond' => $condition], $payload);
    }

    public function test_webhook_condition_json_true_does_not_match_string()
    {
        $this->assertFalse($this->condition('object=page', ['object' => true]), 'JSON true must not match a string condition');
        $this->assertFalse($this->condition('status=active,pending', ['status' => true]), 'JSON true must not match a comma list');
        $this->assertTrue($this->condition('object!=page', ['object' => true]), 'Negated condition must not be defeated by JSON true');
        $this->assertFalse($this->condition('object=page', ['object' => ['page']]), 'Array never matches');
        $this->assertFalse($this->condition('object=page', ['object' => null]), 'Null never matches');
    }

    public function test_webhook_condition_numeric_strings_compared_as_strings()
    {
        $this->assertFalse($this->condition('code=1000', ['code' => '1e3']), 'Numeric strings are not compared as numbers');
        $this->assertFalse($this->condition('code=0', ['code' => '0e123']));
        $this->assertFalse(\erLhcoreClassChatWebhookIncoming::isValidCondition('header_cond', ['header_cond' => 'x-webhook-secret=1000'], ['x-webhook-secret' => '1e3']), 'Header secret');
        $this->assertTrue(\erLhcoreClassChatWebhookIncoming::isValidCondition('header_cond', ['header_cond' => 'x-webhook-secret=1000'], ['x-webhook-secret' => '1000']));
    }

    public function test_webhook_condition_keeps_existing_semantics()
    {
        $this->assertTrue($this->condition('count=0', ['count' => 0]), 'JSON number matches its string form');
        $this->assertTrue($this->condition('count=5,6', ['count' => 6]));
        $this->assertTrue($this->condition('price=1.5', ['price' => 1.5]));
        $this->assertTrue($this->condition('is_echo=true', ['is_echo' => true]));
        $this->assertTrue($this->condition('is_echo=true', ['is_echo' => 1]), 'Integer 1 acts as true');
        $this->assertTrue($this->condition('is_echo=false', ['is_echo' => 0]), 'Integer 0 acts as false');
        $this->assertFalse($this->condition('is_echo=true', ['is_echo' => 'yes']), 'Any non empty string is not true');
        $this->assertFalse($this->condition('is_echo=false', ['is_echo' => '']));
        $this->assertTrue($this->condition('is_echo!=true', ['is_echo' => false]));
    }

    public function test_webhook_condition_value_matches_helper()
    {
        $this->assertTrue(\erLhcoreClassChatWebhookIncoming::conditionValueMatches('a', ['b', 'a']));
        $this->assertFalse(\erLhcoreClassChatWebhookIncoming::conditionValueMatches(true, ['b', 'a']));
        $this->assertFalse(\erLhcoreClassChatWebhookIncoming::conditionValueMatches(false, ''));
        $this->assertFalse(\erLhcoreClassChatWebhookIncoming::conditionValueMatches(2, true));
        $this->assertFalse(\erLhcoreClassChatWebhookIncoming::conditionValueMatches(new \stdClass(), 'a'));
    }

    // -----------------------------------------------------------------------
    // Bot button and dropdown clicks
    // -----------------------------------------------------------------------

    public function test_same_click_value()
    {
        $this->assertTrue(\erLhcoreClassGenericBotWorkflow::isSameClickValue('5', 5));
        $this->assertTrue(\erLhcoreClassGenericBotWorkflow::isSameClickValue('abc', 'abc'));
        $this->assertFalse(\erLhcoreClassGenericBotWorkflow::isSameClickValue('abc', true));
        $this->assertFalse(\erLhcoreClassGenericBotWorkflow::isSameClickValue('0e33614804004240', '0'));
        $this->assertFalse(\erLhcoreClassGenericBotWorkflow::isSameClickValue('1000', '1e3'));
        $this->assertFalse(\erLhcoreClassGenericBotWorkflow::isSameClickValue('abc', ['abc']));
        $this->assertFalse(\erLhcoreClassGenericBotWorkflow::isSameClickValue('', null));
    }

    public function test_click_payload_requires_exact_button_hash()
    {
        $this->assertSame('0e33614804004240', substr(md5(self::MAGIC_BUTTON_NAME), 0, 16));

        $meta = ['content' => ['quick_replies' => [
            ['content' => ['payload' => 'secret_flow', 'name' => self::MAGIC_BUTTON_NAME]],
        ]]];

        $this->assertNull(\erLhcoreClassGenericBotWorkflow::getClickPayload($meta, 'secret_flow', ['payload_hash' => '0']), 'Magic hash must not match');
        $this->assertNull(\erLhcoreClassGenericBotWorkflow::getClickPayload($meta, '0', ['payload_hash' => '0e1']), 'Neither part may match numerically');
        $this->assertSame('secret_flow', \erLhcoreClassGenericBotWorkflow::getClickPayload($meta, 'secret_flow', ['payload_hash' => '0e33614804004240']));
        $this->assertSame('secret_flow', \erLhcoreClassGenericBotWorkflow::getClickPayload($meta, substr(md5('secret_flow'), 0, 16), ['payload_hash' => '0e33614804004240']));
    }

    public function test_dropdown_value_requires_exact_option()
    {
        $optionA = new \stdClass();
        $optionA->id = 7;
        $optionA->name = 'Seven';

        $optionB = new \stdClass();
        $optionB->id = 8;
        $optionB->name = 'Eight';

        $meta = ['content' => ['dropdown' => [
            'provider_dropdown' => function () use ($optionA, $optionB) { return [$optionA, $optionB]; },
            'provider_id' => 'id',
            'provider_name' => 'name',
        ]]];

        $this->assertNull(\erLhcoreClassGenericBotWorkflow::getValueName($meta, true), 'JSON true must not pick the first option');
        $this->assertNull(\erLhcoreClassGenericBotWorkflow::getValueName($meta, ['8']));
        $this->assertSame('Eight', \erLhcoreClassGenericBotWorkflow::getValueName($meta, '8'));
        $this->assertSame('Eight', \erLhcoreClassGenericBotWorkflow::getValueName($meta, 8));
    }

    // -----------------------------------------------------------------------
    // Module endpoints with a JSON request body
    // -----------------------------------------------------------------------

    /**
     * Runs a module in an isolated PHP process with `$body` served as `php://input`.
     */
    private function runModule($module, array $params, $body)
    {
        $payload = [
            'public_path' => self::$legacyBasePath,
            'module' => $module,
            'params' => $params,
            'body' => $body,
        ];

        $bootstrap = <<<'PHP'
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
ini_set('display_errors', '1');
$config = json_decode(stream_get_contents(STDIN), true);

// CLI has no request body, serve one as php://input and pass any other php:// stream through.
class LhcTestPhpStream {
    public static $body = '';
    public $context;
    private $handle = null;
    private $isInput = false;
    private $position = 0;
    public function stream_open($path, $mode, $options, &$openedPath) {
        if (strtolower($path) === 'php://input') {
            $this->isInput = true;
            return true;
        }
        stream_wrapper_restore('php');
        $this->handle = fopen($path, $mode);
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', self::class);
        return $this->handle !== false;
    }
    public function stream_read($count) {
        if ($this->isInput) {
            $chunk = substr(self::$body, $this->position, $count);
            $this->position += strlen($chunk);
            return $chunk;
        }
        return fread($this->handle, $count);
    }
    public function stream_write($data) { return $this->isInput ? 0 : fwrite($this->handle, $data); }
    public function stream_eof() { return $this->isInput ? $this->position >= strlen(self::$body) : feof($this->handle); }
    public function stream_stat() { return []; }
    public function stream_close() { if ($this->handle) { fclose($this->handle); } }
}
LhcTestPhpStream::$body = $config['body'];
stream_wrapper_unregister('php');
stream_wrapper_register('php', 'LhcTestPhpStream');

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
$_POST = [];
$_GET = [];
$_SERVER = array_merge($_SERVER, ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => '127.0.0.1', 'REQUEST_URI' => '/' . $config['module'], 'REMOTE_ADDR' => '127.0.0.1']);
$Params = $config['params'];
include $config['public_path'] . '/modules/' . $config['module'] . '.php';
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

        return $stdout . $stderr;
    }

    private function reactionChat()
    {
        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Visitor';
        $this->chat->status = \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT;
        $this->chat->hash = bin2hex(random_bytes(20));
        $this->chat->time = time();
        $this->chat->dep_id = 0;
        $this->chat->saveThis();

        $this->message = new \erLhcoreClassModelmsg();
        $this->message->chat_id = $this->chat->id;
        $this->message->user_id = -2;
        $this->message->msg = 'Rate us';
        $this->message->time = time();
        $this->message->meta_msg = json_encode(['content' => ['reactions' => ['content' => "+|up|thumb\n-|down|thumbdown"]]]);
        $this->message->saveThis();
    }

    private function storedReactions()
    {
        $message = \erLhcoreClassModelmsg::fetch($this->message->id, false);
        $meta = json_decode((string)$message->meta_msg, true);
        return $meta['content']['reactions']['current'] ?? [];
    }

    private function react($body)
    {
        return $this->runModule('lhgenericbot/buttonclicked', [
            'user_parameters' => ['chat_id' => $this->chat->id, 'hash' => $this->chat->hash],
            'user_parameters_unordered' => ['type' => 'reactions'],
        ], json_encode($body));
    }

    public function test_reaction_json_true_is_not_a_valid_reaction()
    {
        $this->reactionChat();

        $output = $this->react(['id' => $this->message->id, 'payload-id' => 'thumb', 'payload' => true]);
        $this->assertStringContainsString('"error":false', $output, $output);
        $this->assertSame([], $this->storedReactions(), 'JSON true matched the `up` reaction value and stored "1"');

        $this->react(['id' => $this->message->id, 'payload-id' => 'thumb', 'payload' => ['up']]);
        $this->assertSame([], $this->storedReactions());

        $this->react(['id' => $this->message->id, 'payload-id' => 'thumb', 'payload' => 'up']);
        $this->assertSame(['thumb' => 'up'], $this->storedReactions());
    }

    public function test_add_message_rejects_non_text_message()
    {
        foreach ([['a', 'b'], true, ['nested' => ['x']]] as $msg) {
            $output = $this->runModule('lhwidgetrestapi/addmsguser', [
                'user_parameters' => [],
                'user_parameters_unordered' => [],
            ], json_encode(['id' => 0, 'hash' => 'x', 'msg' => $msg]));

            $this->assertStringNotContainsString('TypeError', $output, $output);
            $this->assertStringContainsString('"error":true', $output, $output);
        }
    }
}
