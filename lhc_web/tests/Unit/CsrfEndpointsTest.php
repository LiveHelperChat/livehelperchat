<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for CSRF protection and companion authorization fixes introduced in
 * livehelperchat commit "feat: add CSRF to various endpoints".
 */
class CsrfEndpointsTest extends LegacyTestCase
{
    private const VALID_TOKEN = 'phpunit_valid_csrf_token_0123456789abcdef';
    private const INVALID_TOKEN = 'phpunit_invalid_csrf_token_deadbeef';

    /** @var array<\erLhcoreClassModelChat> */
    private array $createdChats = [];

    /** @var array<\erLhcoreClassModelChatVoiceVideo> */
    private array $createdVoiceCalls = [];

    /** @var array<\erLhcoreClassModelMailconvConversation> */
    private array $createdMailConvs = [];

    /** @var array<\erLhcoreClassModelCannedMsg> */
    private array $createdCannedMsgs = [];

    /** @var array<\erLhcoreClassModelGenericBotBot> */
    private array $createdBots = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$legacyBasePath) {
            chdir(self::$legacyBasePath);

            $sys = \erLhcoreClassSystem::instance();
            if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
                $sys->SiteDir = self::$legacyBasePath . '/';
            }
            if (empty($sys->Language)) {
                $sys->Language = 'en_EN';
            }
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->createdVoiceCalls as $call) {
            if (!empty($call->id)) {
                try {
                    $call->removeThis();
                } catch (\Throwable $e) {
                    // Best-effort cleanup
                }
            }
        }
        $this->createdVoiceCalls = [];

        foreach ($this->createdChats as $chat) {
            if (!empty($chat->id)) {
                try {
                    $chat->removeThis();
                } catch (\Throwable $e) {
                    // Best-effort cleanup
                }
            }
        }
        $this->createdChats = [];

        foreach ($this->createdMailConvs as $conv) {
            if (!empty($conv->id)) {
                try {
                    $conv->removeThis();
                } catch (\Throwable $e) {
                    // Best-effort cleanup
                }
            }
        }
        $this->createdMailConvs = [];

        foreach ($this->createdCannedMsgs as $msg) {
            if (!empty($msg->id)) {
                try {
                    $msg->removeThis();
                } catch (\Throwable $e) {
                    // Best-effort cleanup
                }
            }
        }
        $this->createdCannedMsgs = [];

        foreach ($this->createdBots as $bot) {
            if (!empty($bot->id)) {
                try {
                    $bot->removeThis();
                } catch (\Throwable $e) {
                    // Best-effort cleanup
                }
            }
        }
        $this->createdBots = [];

        parent::tearDown();
    }

    /**
     * Execute a legacy module PHP file in an isolated PHP CLI subprocess so
     * die()/exit() calls and http_response_code() can be asserted safely.
     *
     * @param array<string, mixed> $options
     * @return array{status: int, body: string, exited_early: bool, exit_code: int, stderr: string}
     */
    private function runLegacyModule(string $moduleRelativePath, array $options = []): array
    {
        $publicPath = self::$legacyBasePath;
        $this->assertNotEmpty($publicPath, 'Legacy base path must be initialized');

        $payload = [
            'public_path' => $publicPath,
            'module_path' => $moduleRelativePath,
            'session_token' => $options['session_token'] ?? self::VALID_TOKEN,
            'params' => $options['params'] ?? ['user_parameters' => [], 'user_parameters_unordered' => []],
            'post' => $options['post'] ?? [],
            'get' => $options['get'] ?? [],
            'server' => $options['server'] ?? [],
            'user_id' => $options['user_id'] ?? 1,
            'permissions' => $options['permissions'] ?? ['*' => true],
        ];

        $bootstrap = <<<'PHP'
<?php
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

ezcBaseInit::setCallback(
    'ezcInitDatabaseInstance',
    'erLhcoreClassLazyDatabaseConfiguration'
);

$_SESSION = ['lhc_csfr_token' => $config['session_token']];
$_POST = $config['post'];
$_GET = $config['get'];
$_REQUEST = array_merge($_GET, $_POST);
$_SERVER = array_merge($_SERVER, [
    'REQUEST_METHOD' => !empty($_POST) ? 'POST' : 'GET',
    'HTTP_HOST' => '127.0.0.1',
    'REQUEST_URI' => '/site_admin/',
], $config['server']);

$Params = [
    'user_parameters' => $config['params']['user_parameters'] ?? [],
    'user_parameters_unordered' => $config['params']['user_parameters_unordered'] ?? [],
];

$userId = (int)$config['user_id'];
$permissions = $config['permissions'];

$currentUser = new class($userId, $permissions) extends erLhcoreClassUser {
    private array $testPermissions;
    private int $testUserId;
    public $cache_version = 1;

    public function __construct(int $userId, array $permissions)
    {
        $this->testUserId = $userId;
        $this->userid = $userId;
        $this->authenticated = true;
        $this->testPermissions = $permissions;
    }

    public function getUserID()
    {
        return $this->testUserId;
    }

    public function isLogged()
    {
        return true;
    }

    public function hasAccessTo($module, $functions, $returnLimitation = false)
    {
        if (!empty($this->testPermissions['*'])) {
            return true;
        }
        $funcs = is_array($functions) ? $functions : [$functions];
        foreach ($funcs as $fn) {
            if (!empty($this->testPermissions[$module . ':' . $fn])) {
                return true;
            }
        }
        return false;
    }

    public function getUserData($useCache = false)
    {
        $user = erLhcoreClassModelUser::fetch($this->testUserId);
        if ($user instanceof erLhcoreClassModelUser) {
            return $user;
        }
        $user = new erLhcoreClassModelUser();
        $user->id = $this->testUserId;
        $user->name = 'Test';
        $user->surname = 'User';
        $user->username = 'testuser';
        $user->chat_nickname = 'Test';
        $user->user_groups_id = [];
        return $user;
    }
};

$GLOBALS['LhUserInstance'] = $currentUser;

$url = erLhcoreClassURL::getInstance();
$urlCfg = ezcUrlConfiguration::getInstance();
$urlCfg->addUnorderedParameter('page');
$url->applyConfiguration($urlCfg);

$reachedEnd = false;
$marker = '___LHC_UNIT_RESULT___';
ob_start();

register_shutdown_function(function () use (&$reachedEnd, $marker) {
    $body = '';
    while (ob_get_level() > 0) {
        $body = ob_get_clean() . $body;
    }
    $status = http_response_code();
    if ($status === false) {
        $status = 200;
    }
    echo $marker . json_encode([
        'status' => $status,
        'body' => $body,
        'exited_early' => !$reachedEnd,
    ]);
});

include $config['public_path'] . '/modules/' . $config['module_path'];
$reachedEnd = true;
PHP;

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open([PHP_BINARY, '-r', substr($bootstrap, 5)], $descriptors, $pipes);
        $this->assertIsResource($process, 'Failed to launch isolated PHP subprocess');

        fwrite($pipes[0], json_encode($payload));
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        $marker = '___LHC_UNIT_RESULT___';
        $pos = strrpos($stdout, $marker);
        $this->assertNotFalse(
            $pos,
            "Subprocess did not emit result marker for {$moduleRelativePath}. Exit={$exitCode}, stdout={$stdout}, stderr={$stderr}"
        );

        $decoded = json_decode(substr($stdout, $pos + strlen($marker)), true);
        $this->assertIsArray($decoded, "Invalid JSON from subprocess for {$moduleRelativePath}: {$stdout}");

        return [
            'status' => (int)$decoded['status'],
            'body' => (string)$decoded['body'],
            'exited_early' => (bool)$decoded['exited_early'],
            'exit_code' => $exitCode,
            'stderr' => (string)$stderr,
        ];
    }

    private function createTestChat(int $depId = 1, int $userId = 1, string $operationAdmin = ''): \erLhcoreClassModelChat
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->nick = 'CSRF Test Visitor';
        $chat->dep_id = $depId;
        $chat->user_id = $userId;
        $chat->status = \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT;
        $chat->time = time();
        $chat->hash = md5('csrf_test_' . uniqid('', true));
        $chat->operation_admin = $operationAdmin;
        $chat->saveThis();

        $this->createdChats[] = $chat;
        return $chat;
    }

    public function test_user_csrf_token_generation_and_validation(): void
    {
        $previousSession = $_SESSION ?? null;
        $_SESSION = [];

        try {
            $user = new \erLhcoreClassUser();
            $token = $user->getCSFRToken();

            $this->assertNotEmpty($token);
            $this->assertSame($token, $user->getCSFRToken());
            $this->assertTrue($user->validateCSFRToken($token));
            $this->assertFalse($user->validateCSFRToken(''));
            $this->assertFalse($user->validateCSFRToken('wrong-token'));
        } finally {
            if ($previousSession === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $previousSession;
            }
        }
    }

    public function test_module_routes_expose_csfr_unordered_parameter(): void
    {
        $expected = [
            'modules/lhchat/module.php' => ['adminchat', 'loadoperatorjs', 'setsubstatus', 'accepttransfer'],
            'modules/lhmailconv/module.php' => ['syncmailbox'],
            'modules/lhuser/module.php' => ['loginas'],
        ];

        foreach ($expected as $file => $views) {
            $ViewList = [];
            $FunctionList = [];
            include self::$legacyBasePath . '/' . $file;

            foreach ($views as $view) {
                $this->assertArrayHasKey($view, $ViewList, "{$file} must define view '{$view}'");
                $this->assertArrayHasKey('uparams', $ViewList[$view], "{$file} view '{$view}' must define uparams");
                $this->assertContains(
                    'csfr',
                    $ViewList[$view]['uparams'],
                    "{$file} view '{$view}' must accept 'csfr' unordered parameter"
                );
            }
        }
    }

    public function test_templates_include_csrf_protection_markup(): void
    {
        $formTemplates = [
            'design/defaulttheme/tpl/lhcannedmsg/import.tpl.php',
            'design/defaulttheme/tpl/lhchat/cannedmsg/quick_actions.tpl.php',
            'design/defaulttheme/tpl/lhchat/syncamdsoundsettings.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/conditions/newcondition.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/new.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/newcommand.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/newexception.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/newrestapi.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/newtrgroup.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/newtritem.tpl.php',
            'design/defaulttheme/tpl/lhgenericbot/notifications.tpl.php',
            'design/defaulttheme/tpl/lhmailconv/merge.tpl.php',
            'design/defaulttheme/tpl/lhproduct/index.tpl.php',
            'design/defaulttheme/tpl/lhstatistic/onlineopsettings.tpl.php',
            'design/defaulttheme/tpl/lhstatistic/performancesettings.tpl.php',
            'design/defaulttheme/tpl/lhuser/parts/canned_messages.tpl.php',
            'design/defaulttheme/tpl/lhuser/parts/quick_actions.tpl.php',
        ];

        foreach ($formTemplates as $tplPath) {
            $fullPath = self::$legacyBasePath . '/' . $tplPath;
            $this->assertFileExists($fullPath);
            $content = file_get_contents($fullPath);
            $this->assertStringContainsString(
                "lhkernel/csfr_token.tpl.php",
                $content,
                "{$tplPath} must include lhkernel/csfr_token.tpl.php"
            );
        }

        // user/loginas links must carry csfr-required and edit.tpl.php must include secure_links.tpl.php
        $userEditTpl = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/tpl/lhuser/edit.tpl.php');
        $this->assertMatchesRegularExpression('/class="[^"]*csfr-required[^"]*"[^>]*user\/loginas/', $userEditTpl);
        $this->assertStringContainsString('lhkernel/secure_links.tpl.php', $userEditTpl);

        $userListTpl = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/tpl/lhuser/userlist.tpl.php');
        $this->assertMatchesRegularExpression('/class="[^"]*csfr-required[^"]*"[^>]*user\/loginas/', $userListTpl);

        // voicevideo operator template must pass csrf_token into JS initParams
        $joinOpTpl = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/tpl/lhvoicevideo/joinoperator.tpl.php');
        $this->assertStringContainsString("'csrf_token' => erLhcoreClassUser::instance()->getCSFRToken()", $joinOpTpl);
    }

    public function test_client_js_sends_csrf_tokens_for_protected_endpoints(): void
    {
        $angularJs = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/js/angular.lhc.js');
        $this->assertStringContainsString("chat/loadoperatorjs/(csfr)/'+confLH.csrf_token", $angularJs);

        $svelteSrc = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/js/svelte/src/LHC.svelte');
        $this->assertStringContainsString("chat/loadoperatorjs/(csfr)/'+confLH.csrf_token", $svelteSrc);

        $lhJs = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/js/lh.js');
        $this->assertMatchesRegularExpression(
            "/var requestUrl = this\\.wwwDir \\+ 'chat\\/adminchat\\/' \\+ chat_id \\+ rememberAppend;[^}]*\\$\\.post\\(requestUrl,/",
            $lhJs
        );
        $this->assertStringContainsString("$.postJSON(this.wwwDir + 'chat/abstractclick/'", $lhJs);
        $this->assertStringContainsString("$.postJSON(www_dir + 'chat/operatortyping/'", $lhJs);
        $this->assertStringContainsString("$.postJSON(this.wwwDir + 'chat/operatortyping/'", $lhJs);
        $this->assertStringContainsString("$.postJSON(this.wwwDir + this.accepttransfer + transfer_id", $lhJs);
        $this->assertStringContainsString("chat/loadoperatorjs/(type)/chat/(id)/'+item.chat_id+'/(csfr)/'+confLH.csrf_token", $lhJs);

        $voiceJs = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/js/lh/lh-modules/lazy/speak/lhc.voice.js');
        $this->assertStringContainsString('req.setRequestHeader("X-CSRFToken", confLH.csrf_token)', $voiceJs);

        $notifJs = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/js/lhc.notifications.js');
        $this->assertStringContainsString("'X-CSRFToken': confLH.csrf_token", $notifJs);

        $voiceCallJs = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/widget/voice-call-operator/src/components/VoiceCall.js');
        $this->assertStringContainsString("'X-CSRFToken': props.initParams.csrf_token", $voiceCallJs);
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: string, 3: string}>
     */
    public static function headerOnlyEndpointsProvider(): array
    {
        return [
            'chat/abstractclick' => ['lhchat/abstractclick.php', 403, 'error', 'Invalid CSRF token!'],
            'chat/operatortyping' => ['lhchat/operatortyping.php', 403, 'error', 'Invalid CSRF token!'],
            'groupchat/loadgroupchat' => ['lhgroupchat/loadgroupchat.php', 400, 'error', 'Invalid CSRF token!'],
            'groupchat/loadpublichat' => ['lhgroupchat/loadpublichat.php', 400, 'error', 'Invalid CSRF token!'],
            'mailconv/apifetchmails' => ['lhmailconv/apifetchmails.php', 400, 'errors', 'Invalid CSRF token!'],
            'notifications/subscribeop' => ['lhnotifications/subscribeop.php', 403, 'msg', 'Invalid CSRF token!'],
        ];
    }

    #[DataProvider('headerOnlyEndpointsProvider')]
    public function test_header_only_endpoints_reject_missing_and_invalid_csrf_token(
        string $modulePath,
        int $expectedStatus,
        string $jsonKey,
        string $expectedMessage
    ): void {
        // 1. Missing X-CSRFToken header
        $resMissing = $this->runLegacyModule($modulePath, [
            'params' => ['user_parameters' => ['id' => 999999, 'chat_id' => 999999, 'msg_id' => 999999, 'payload' => 'x', 'status' => 'true'], 'user_parameters_unordered' => []],
        ]);
        $this->assertSame($expectedStatus, $resMissing['status'], "{$modulePath} should return {$expectedStatus} when CSRF header is missing");
        $decodedMissing = json_decode($resMissing['body'], true);
        $this->assertIsArray($decodedMissing, "{$modulePath} should return JSON on CSRF failure: {$resMissing['body']}");
        $this->assertSame($expectedMessage, $decodedMissing[$jsonKey] ?? null);

        // 2. Invalid X-CSRFToken header
        $resInvalid = $this->runLegacyModule($modulePath, [
            'params' => ['user_parameters' => ['id' => 999999, 'chat_id' => 999999, 'msg_id' => 999999, 'payload' => 'x', 'status' => 'true'], 'user_parameters_unordered' => []],
            'server' => ['HTTP_X_CSRFTOKEN' => self::INVALID_TOKEN],
        ]);
        $this->assertSame($expectedStatus, $resInvalid['status'], "{$modulePath} should return {$expectedStatus} when CSRF header is invalid");
        $decodedInvalid = json_decode($resInvalid['body'], true);
        $this->assertSame($expectedMessage, $decodedInvalid[$jsonKey] ?? null);

        // 3. Valid token passed only in POST/uparam (not header) must still be rejected
        $resWrongChannel = $this->runLegacyModule($modulePath, [
            'params' => [
                'user_parameters' => ['id' => 999999, 'chat_id' => 999999],
                'user_parameters_unordered' => ['csfr' => self::VALID_TOKEN],
            ],
            'post' => ['csfr_token' => self::VALID_TOKEN],
        ]);
        $this->assertSame($expectedStatus, $resWrongChannel['status'], "{$modulePath} must require X-CSRFToken header specifically");
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function headerOrUparamEndpointsProvider(): array
    {
        return [
            'chat/accepttransfer' => ['lhchat/accepttransfer.php', 'Invalid CSRF token', ['transfer_id' => 999999]],
            'chat/adminchat' => ['lhchat/adminchat.php', 'Invalid CSFR Token', ['chat_id' => 999999]],
            'chat/setsubstatus' => ['lhchat/setsubstatus.php', 'Invalid CSFR Token', ['chat_id' => 999999, 'substatus' => 0]],
            'mailconv/syncmailbox' => ['lhmailconv/syncmailbox.php', 'Invalid CSFR Token', ['id' => 999999]],
        ];
    }

    #[DataProvider('headerOrUparamEndpointsProvider')]
    public function test_header_or_uparam_endpoints_reject_missing_and_invalid_csrf_token(
        string $modulePath,
        string $expectedSubstring,
        array $userParams
    ): void {
        // Missing token
        $resMissing = $this->runLegacyModule($modulePath, [
            'params' => ['user_parameters' => $userParams, 'user_parameters_unordered' => []],
        ]);
        $this->assertSame(403, $resMissing['status']);
        $this->assertStringContainsString($expectedSubstring, $resMissing['body']);

        // Invalid header token
        $resInvalidHeader = $this->runLegacyModule($modulePath, [
            'params' => ['user_parameters' => $userParams, 'user_parameters_unordered' => []],
            'server' => ['HTTP_X_CSRFTOKEN' => self::INVALID_TOKEN],
        ]);
        $this->assertSame(403, $resInvalidHeader['status']);
        $this->assertStringContainsString($expectedSubstring, $resInvalidHeader['body']);

        // Invalid unordered param token
        $resInvalidUparam = $this->runLegacyModule($modulePath, [
            'params' => ['user_parameters' => $userParams, 'user_parameters_unordered' => ['csfr' => self::INVALID_TOKEN]],
        ]);
        $this->assertSame(403, $resInvalidUparam['status']);
        $this->assertStringContainsString($expectedSubstring, $resInvalidUparam['body']);
    }

    public function test_uparam_only_endpoints_reject_missing_invalid_and_header_only_tokens(): void
    {
        // user/loginas
        foreach ([
            'missing' => ['params' => ['user_parameters' => ['id' => 1], 'user_parameters_unordered' => []]],
            'invalid' => ['params' => ['user_parameters' => ['id' => 1], 'user_parameters_unordered' => ['csfr' => self::INVALID_TOKEN]]],
            'header_only' => [
                'params' => ['user_parameters' => ['id' => 1], 'user_parameters_unordered' => []],
                'server' => ['HTTP_X_CSRFTOKEN' => self::VALID_TOKEN],
            ],
        ] as $case => $opts) {
            $res = $this->runLegacyModule('lhuser/loginas.php', $opts);
            $this->assertSame(403, $res['status'], "user/loginas should return 403 for case '{$case}'");
            $this->assertStringContainsString('Invalid CSFR Token', $res['body']);
        }

        // chat/loadoperatorjs
        foreach ([
            'missing' => ['params' => ['user_parameters' => [], 'user_parameters_unordered' => []]],
            'invalid' => ['params' => ['user_parameters' => [], 'user_parameters_unordered' => ['csfr' => self::INVALID_TOKEN]]],
            'header_only' => [
                'params' => ['user_parameters' => [], 'user_parameters_unordered' => []],
                'server' => ['HTTP_X_CSRFTOKEN' => self::VALID_TOKEN],
            ],
        ] as $case => $opts) {
            $res = $this->runLegacyModule('lhchat/loadoperatorjs.php', $opts);
            $this->assertSame(403, $res['status'], "chat/loadoperatorjs should return 403 for case '{$case}'");
            $this->assertSame('', $res['body']);
        }
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
     */
    public static function headerOrPost403EndpointsProvider(): array
    {
        return [
            'file/uploadfileadmin' => [
                'lhfile/uploadfileadmin.php',
                ['params' => ['user_parameters' => ['chat_id' => 999999], 'user_parameters_unordered' => []]],
                'Invalid CSRF token!',
            ],
            'file/uploadfileadminonlineuser' => [
                'lhfile/uploadfileadminonlineuser.php',
                ['params' => ['user_parameters' => ['online_user_id' => 999999], 'user_parameters_unordered' => []]],
                'Invalid CSRF token!',
            ],
            'chat/cannedmsg quick_action' => [
                'lhchat/cannedmsg.php',
                [
                    'get' => ['quick_action' => '1'],
                    'post' => ['disable_canned' => 'off'],
                    'params' => ['user_parameters' => [], 'user_parameters_unordered' => ['tab' => 'cannedmsg']],
                ],
                'Invalid CSRF Token',
            ],
            'chat/cannedmsg export=4' => [
                'lhchat/cannedmsg.php',
                [
                    'post' => ['confirm' => '1'],
                    'params' => ['user_parameters' => [], 'user_parameters_unordered' => ['tab' => 'cannedmsg', 'export' => '4']],
                ],
                'Invalid CSRF token!',
            ],
            'genericbot/notifications' => [
                'lhgenericbot/notifications.php',
                ['post' => ['bot_notifications' => '1']],
                'Invalid CSRF Token',
            ],
            'statistic/onlineopsettings' => [
                'lhstatistic/onlineopsettings.php',
                ['post' => ['online_op_columns' => ['name']]],
                'Invalid CSRF Token',
            ],
            'statistic/performancesettings' => [
                'lhstatistic/performancesettings.php',
                [
                    'post' => ['dep_performance_columns' => ['cr']],
                    'params' => ['user_parameters' => ['scope' => 'dep'], 'user_parameters_unordered' => []],
                ],
                'Invalid CSRF Token',
            ],
            'user/userlist quick_actions' => [
                'lhuser/userlist.php',
                [
                    'post' => ['auto_preload' => 'off'],
                    'params' => ['user_parameters' => [], 'user_parameters_unordered' => ['export' => 'quick_actions']],
                ],
                'Invalid CSRF Token',
            ],
        ];
    }

    #[DataProvider('headerOrPost403EndpointsProvider')]
    public function test_header_or_post_403_endpoints_reject_missing_and_invalid_csrf_token(
        string $modulePath,
        array $baseOptions,
        string $expectedSubstring
    ): void {
        // Missing token
        $resMissing = $this->runLegacyModule($modulePath, $baseOptions);
        $this->assertSame(403, $resMissing['status'], "{$modulePath} should return 403 when CSRF token is missing");
        $this->assertStringContainsString($expectedSubstring, $resMissing['body']);

        // Invalid POST csfr_token
        $invalidPostOpts = $baseOptions;
        $invalidPostOpts['post'] = array_merge($baseOptions['post'] ?? [], ['csfr_token' => self::INVALID_TOKEN]);
        $resInvalidPost = $this->runLegacyModule($modulePath, $invalidPostOpts);
        $this->assertSame(403, $resInvalidPost['status'], "{$modulePath} should return 403 when POST csfr_token is invalid");
        $this->assertStringContainsString($expectedSubstring, $resInvalidPost['body']);

        // Invalid X-CSRFToken header
        $invalidHeaderOpts = $baseOptions;
        $invalidHeaderOpts['server'] = array_merge($baseOptions['server'] ?? [], ['HTTP_X_CSRFTOKEN' => self::INVALID_TOKEN]);
        $resInvalidHeader = $this->runLegacyModule($modulePath, $invalidHeaderOpts);
        $this->assertSame(403, $resInvalidHeader['status'], "{$modulePath} should return 403 when X-CSRFToken header is invalid");
        $this->assertStringContainsString($expectedSubstring, $resInvalidHeader['body']);
    }

    public function test_mailconv_merge_rejects_missing_and_invalid_csrf_token(): void
    {
        $conv = new \erLhcoreClassModelMailconvConversation();
        $conv->dep_id = 1;
        $conv->subject = 'CSRF Merge Test';
        $conv->from_name = 'Tester';
        $conv->from_address = 'tester@example.com';
        $conv->status = \erLhcoreClassModelMailconvConversation::STATUS_ACTIVE;
        $conv->ctime = time();
        $conv->udate = time();
        $conv->saveThis();
        $this->createdMailConvs[] = $conv;

        $baseOpts = [
            'params' => ['user_parameters' => ['id' => $conv->id], 'user_parameters_unordered' => []],
            'post' => ['merge_destination' => $conv->id],
        ];

        $resMissing = $this->runLegacyModule('lhmailconv/merge.php', $baseOpts);
        $this->assertSame(403, $resMissing['status']);
        $this->assertStringContainsString('Invalid CSRF Token', $resMissing['body']);

        $resInvalid = $this->runLegacyModule('lhmailconv/merge.php', array_merge($baseOpts, [
            'post' => ['merge_destination' => $conv->id, 'csfr_token' => self::INVALID_TOKEN],
        ]));
        $this->assertSame(403, $resInvalid['status']);
        $this->assertStringContainsString('Invalid CSRF Token', $resInvalid['body']);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: ?string}>
     */
    public static function formRedirectEndpointsProvider(): array
    {
        return [
            'cannedmsg/import' => [
                'lhcannedmsg/import.php',
                ['post' => ['UploadFileAction' => '1']],
                null,
            ],
            'chat/syncandsoundesetting' => [
                'lhchat/syncandsoundesetting.php',
                ['post' => ['UpdateConfig' => '1', 'OnlineTimeout' => '99999']],
                null,
            ],
            'genericbot/new' => [
                'lhgenericbot/new.php',
                ['post' => ['Save_bot' => '1', 'Name' => 'CSRF Should Not Create Bot']],
                \erLhcoreClassModelGenericBotBot::class,
            ],
            'genericbot/newcommand' => [
                'lhgenericbot/newcommand.php',
                ['post' => ['Save_bot' => '1', 'Name' => 'CSRF Should Not Create Cmd', 'Command' => 'csrfcmd']],
                \erLhcoreClassModelGenericBotCommand::class,
            ],
            'genericbot/newcondition' => [
                'lhgenericbot/newcondition.php',
                ['post' => ['Save_bot' => '1', 'Name' => 'CSRF Should Not Create Cond', 'Identifier' => 'csrfcond']],
                \LiveHelperChat\Models\Bot\Condition::class,
            ],
            'genericbot/newexception' => [
                'lhgenericbot/newexception.php',
                ['post' => ['Save_bot' => '1', 'Name' => 'CSRF Should Not Create Exc']],
                \erLhcoreClassModelGenericBotException::class,
            ],
            'genericbot/newrestapi' => [
                'lhgenericbot/newrestapi.php',
                ['post' => ['Save_bot' => '1', 'Name' => 'CSRF Should Not Create API']],
                \erLhcoreClassModelGenericBotRestAPI::class,
            ],
            'genericbot/newtrgroup' => [
                'lhgenericbot/newtrgroup.php',
                ['post' => ['Save_bot' => '1', 'Name' => 'CSRF Should Not Create TrGroup']],
                \erLhcoreClassModelGenericBotTrGroup::class,
            ],
            'genericbot/newtritem' => [
                'lhgenericbot/newtritem.php',
                [
                    'post' => ['Save_bot' => '1', 'Identifier' => 'csrf_tr_item'],
                    'params' => ['user_parameters' => [], 'user_parameters_unordered' => ['group_id' => 1]],
                ],
                \erLhcoreClassModelGenericBotTrItem::class,
            ],
            'product/index' => [
                'lhproduct/index.php',
                ['post' => ['product_enabled_moduleValueParam' => '1']],
                null,
            ],
            'user/account Save_canned_action' => [
                'lhuser/account.php',
                ['post' => ['Save_canned_action' => '1', 'Message' => 'CSRF Should Not Create Canned']],
                \erLhcoreClassModelCannedMsg::class,
            ],
        ];
    }

    #[DataProvider('formRedirectEndpointsProvider')]
    public function test_form_redirect_endpoints_reject_missing_and_invalid_csrf_token(
        string $modulePath,
        array $baseOptions,
        ?string $modelClass
    ): void {
        $countBefore = $modelClass !== null ? $modelClass::getCount() : null;

        // Missing csfr_token -> must exit early (redirect) without mutating DB
        $resMissing = $this->runLegacyModule($modulePath, $baseOptions);
        $this->assertTrue(
            $resMissing['exited_early'],
            "{$modulePath} must redirect/exit early when csfr_token is missing"
        );
        $this->assertSame('', $resMissing['body'], "{$modulePath} should not render form output on CSRF redirect");

        // Invalid csfr_token -> must also exit early (redirect) without mutating DB
        $invalidOpts = $baseOptions;
        $invalidOpts['post'] = array_merge($baseOptions['post'] ?? [], ['csfr_token' => self::INVALID_TOKEN]);
        $resInvalid = $this->runLegacyModule($modulePath, $invalidOpts);
        $this->assertTrue(
            $resInvalid['exited_early'],
            "{$modulePath} must redirect/exit early when csfr_token is invalid"
        );

        if ($modelClass !== null) {
            $this->assertSame(
                $countBefore,
                $modelClass::getCount(),
                "{$modulePath} must not create {$modelClass} records without a valid CSRF token"
            );
        }
    }

    public function test_genericbot_edit_delete_photo_rejects_missing_and_invalid_csrf(): void
    {
        $bot = new \erLhcoreClassModelGenericBotBot();
        $bot->name = 'CSRF Edit Photo Bot';
        $bot->nick = 'csrfbot';
        $bot->saveThis();
        $this->createdBots[] = $bot;

        $baseOpts = [
            'params' => ['user_parameters' => ['id' => $bot->id], 'user_parameters_unordered' => []],
            'post' => ['DeletePhoto' => '1'],
        ];

        $resMissing = $this->runLegacyModule('lhgenericbot/edit.php', $baseOpts);
        $this->assertTrue($resMissing['exited_early'], 'genericbot/edit DeletePhoto must redirect/exit early without CSRF token');

        $resInvalid = $this->runLegacyModule('lhgenericbot/edit.php', array_merge($baseOpts, [
            'post' => ['DeletePhoto' => '1', 'csfr_token' => self::INVALID_TOKEN],
        ]));
        $this->assertTrue($resInvalid['exited_early'], 'genericbot/edit DeletePhoto must redirect/exit early with invalid CSRF token');
    }

    public function test_loadoperatorjs_enforces_csrf_and_chat_read_access(): void
    {
        $chat = $this->createTestChat(1, 1, 'lhinst.csrfUnitTestOp();');

        // 1. Missing CSRF -> 403 and operation_admin stays intact
        $resMissing = $this->runLegacyModule('lhchat/loadoperatorjs.php', [
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => ['type' => 'chat', 'id' => $chat->id],
            ],
        ]);
        $this->assertSame(403, $resMissing['status']);
        $this->assertSame('', $resMissing['body']);
        $reloaded = \erLhcoreClassModelChat::fetch($chat->id, false);
        $this->assertSame('lhinst.csrfUnitTestOp();', $reloaded->operation_admin);

        // 2. Valid CSRF, but operator lacks read access to this chat -> empty output & operation_admin stays intact
        $resNoAccess = $this->runLegacyModule('lhchat/loadoperatorjs.php', [
            'user_id' => 999998,
            'permissions' => ['lhchat:use' => true],
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => ['type' => 'chat', 'id' => $chat->id, 'csfr' => self::VALID_TOKEN],
            ],
        ]);
        $this->assertSame(200, $resNoAccess['status']);
        $this->assertSame('', $resNoAccess['body']);
        $reloaded = \erLhcoreClassModelChat::fetch($chat->id, false);
        $this->assertSame('lhinst.csrfUnitTestOp();', $reloaded->operation_admin);

        // 3. Valid CSRF + authorized operator -> outputs operation_admin and clears it
        $resAuthorized = $this->runLegacyModule('lhchat/loadoperatorjs.php', [
            'user_id' => 1,
            'permissions' => ['*' => true],
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => ['type' => 'chat', 'id' => $chat->id, 'csfr' => self::VALID_TOKEN],
            ],
        ]);
        $this->assertSame(200, $resAuthorized['status']);
        $this->assertSame('lhinst.csrfUnitTestOp();', $resAuthorized['body']);
        $reloaded = \erLhcoreClassModelChat::fetch($chat->id, false);
        $this->assertSame('', $reloaded->operation_admin);
    }

    public function test_cannedmsg_bulk_delete_enforces_administratecannedmsg_permission(): void
    {
        $canned = new \erLhcoreClassModelCannedMsg();
        $canned->title = 'CSRF Perm Test ' . uniqid();
        $canned->msg = 'Do not delete without administratecannedmsg permission';
        $canned->department_id = 1;
        $canned->saveThis();
        $this->createdCannedMsgs[] = $canned;

        // Valid CSRF token, operator can view canned messages but does NOT have lhchat:administratecannedmsg
        $res = $this->runLegacyModule('lhchat/cannedmsg.php', [
            'user_id' => 1,
            'permissions' => ['lhchat:use' => true, 'lhchat:explorecannedmsg_all' => true],
            'post' => ['csfr_token' => self::VALID_TOKEN],
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => ['tab' => 'cannedmsg', 'export' => '4'],
            ],
        ]);

        // Must NOT enter the bulk delete branch (which exits with JSON left_to_delete)
        $this->assertFalse(
            $res['exited_early'],
            'Expected cannedmsg.php not to exit early; status=' . $res['status'] . ' body=' . $res['body'] . ' stderr=' . $res['stderr']
        );
        $this->assertStringNotContainsString('left_to_delete', $res['body']);

        // Canned message must still exist in DB
        $reloaded = \erLhcoreClassModelCannedMsg::fetch($canned->id);
        $this->assertInstanceOf(\erLhcoreClassModelCannedMsg::class, $reloaded);
    }

    public function test_voicevideo_joinop_enforces_csrf_on_actions_and_guards_operation_admin_update(): void
    {
        $chat = $this->createTestChat(1, 1, '');

        $vvcall = \erLhcoreClassModelChatVoiceVideo::getInstance($chat->id);
        $vvcall->op_status = \erLhcoreClassModelChatVoiceVideo::STATUS_OP_JOINED;
        $vvcall->vi_status = \erLhcoreClassModelChatVoiceVideo::STATUS_VI_JOINED;
        $vvcall->status = \erLhcoreClassModelChatVoiceVideo::STATUS_CONFIRMED;
        $vvcall->saveThis();
        $this->createdVoiceCalls[] = $vvcall;

        // 1. Action without CSRF header -> 403 and no state mutation
        $resMissing = $this->runLegacyModule('lhvoicevideo/joinop.php', [
            'params' => [
                'user_parameters' => ['id' => $chat->id],
                'user_parameters_unordered' => ['action' => 'end'],
            ],
        ]);
        $this->assertSame(403, $resMissing['status']);
        $decodedMissing = json_decode($resMissing['body'], true);
        $this->assertTrue($decodedMissing['error'] ?? false);
        $this->assertSame('Invalid CSRF token!', $decodedMissing['msg'] ?? null);

        $reloadedCall = \erLhcoreClassModelChatVoiceVideo::fetch($vvcall->id);
        $this->assertSame(\erLhcoreClassModelChatVoiceVideo::STATUS_CONFIRMED, (int)$reloadedCall->status);
        $reloadedChat = \erLhcoreClassModelChat::fetch($chat->id, false);
        $this->assertSame('', (string)$reloadedChat->operation_admin);

        // 2. Action with invalid CSRF header -> 403 and no state mutation
        $resInvalid = $this->runLegacyModule('lhvoicevideo/joinop.php', [
            'params' => [
                'user_parameters' => ['id' => $chat->id],
                'user_parameters_unordered' => ['action' => 'end'],
            ],
            'server' => ['HTTP_X_CSRFTOKEN' => self::INVALID_TOKEN],
        ]);
        $this->assertSame(403, $resInvalid['status']);

        // 3. Read-only fetch (no action) -> 200 JSON and does NOT mutate chat->operation_admin
        $resReadOnly = $this->runLegacyModule('lhvoicevideo/joinop.php', [
            'params' => [
                'user_parameters' => ['id' => $chat->id],
                'user_parameters_unordered' => ['action' => ''],
            ],
        ]);
        $this->assertSame(200, $resReadOnly['status']);
        $decodedRead = json_decode($resReadOnly['body'], true);
        $this->assertIsArray($decodedRead);
        $this->assertSame(\erLhcoreClassModelChatVoiceVideo::STATUS_CONFIRMED, (int)$decodedRead['status']);
        $reloadedChat = \erLhcoreClassModelChat::fetch($chat->id, false);
        $this->assertSame(
            '',
            (string)$reloadedChat->operation_admin,
            'Read-only voicevideo/joinop call must not modify chat->operation_admin'
        );

        // 4. Action with valid X-CSRFToken -> 200 JSON, updates call status AND chat->operation_admin
        $resValid = $this->runLegacyModule('lhvoicevideo/joinop.php', [
            'params' => [
                'user_parameters' => ['id' => $chat->id],
                'user_parameters_unordered' => ['action' => 'end'],
            ],
            'server' => ['HTTP_X_CSRFTOKEN' => self::VALID_TOKEN],
        ]);
        $this->assertSame(200, $resValid['status']);
        $decodedValid = json_decode($resValid['body'], true);
        $this->assertSame(\erLhcoreClassModelChatVoiceVideo::STATUS_PENDING, (int)$decodedValid['status']);

        $reloadedChat = \erLhcoreClassModelChat::fetch($chat->id, false);
        $this->assertSame(
            'lhinst.updateVoteStatus(' . $chat->id . ');',
            $reloadedChat->operation_admin
        );
    }
}
