<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class WidgetOriginTest extends TestCase
{
    private function runControllerScenario(array $scenario): array
    {
        $basePath = dirname(__DIR__, 2);
        $scenario['base_path'] = $basePath;

        $script = <<<'PHP'
$scenario = json_decode(stream_get_contents(STDIN), true);
$GLOBALS['scenario'] = $scenario;
$basePath = $scenario['base_path'];

if (!empty($scenario['skip_validator'])) {
    class erLhcoreClassChatValidator {
        public static function isAllowedWidgetOrigin($origin, $domains) { throw new Exception('VALIDATOR CALLED'); }
        // Protected widget arguments are resolved before the controller reaches the stubbed dispatcher.
        public static function getStartChatSettingsByDepartment($departmentId) { return []; }
        public static function sanitizeWidgetTag($tag, $startData) { return $tag; }
        public static function sanitizeWidgetString($name, $value, $startData) { return $value; }
    }
} else {
    require $basePath . '/lib/core/lhchat/lhchatvalidator.php';
}

class erLhcoreClassModelChatConfig {
    public static function fetch($key) {
        return (object)['current_value' => $key === 'valid_domains' ? $GLOBALS['scenario']['domains'] : 0];
    }
}
class erLhcoreClassRestAPIHandler {
    public static function setHeaders(...$arguments) {}
    public static function outputResponse($response) { echo 'DENIED'; }
}
class erTranslationClassLhTranslation {
    public static $htmlEscape;
}
class erLhcoreClassChatEventDispatcher {
    public static function getInstance() { throw new Exception('ALLOWED'); }
}
class erLhcoreClassModelChat {
    public function __construct() { throw new Exception('ALLOWED'); }
}
class erLhcoreClassIPDetect {
    public static function getFingerprint() { throw new Exception('ALLOWED'); }
}
class erLhcoreClassTemplate {
    public static function getInstance($template) { throw new Exception('ALLOWED'); }
}

$_SERVER = $scenario['server'];
$_POST = isset($scenario['post']) ? $scenario['post'] : [];
$Params = ['user_parameters_unordered' => array_fill_keys(['sound', 'mode', 'mobile', 'ua', 'phash', 'pvhash', 'hash', 'department'], null)];
register_shutdown_function(function () {
    if (http_response_code() === 403) {
        echo 'DENIED';
    }
});
if (!empty($scenario['rest'])) {
    $restAPI = [];
}
try {
    include $basePath . '/modules/' . $scenario['controller'] . '.php';
} catch (Exception $exception) {
    echo $exception->getMessage();
}
PHP;

        $process = proc_open(
            [PHP_BINARY, '-r', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);

        fwrite($pipes[0], json_encode($scenario));
        fclose($pipes[0]);

        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        return [$status, $output, $errors];
    }

    public function test_widget_origin_hostname_matching(): void
    {
        $cases = [
            ['', '', true],
            ['', 'example.com', false],
            ['null', 'example.com', false],
            ['https://example.com', 'example.com', true],
            ['https://EXAMPLE.COM:443', 'example.com', true],
            ['https://example.com.', 'example.com', true],
            ['https://chat.example.com', 'example.com', false],
            ['https://chat.example.com', 'example.com, chat.example.com', true],
            ['https://evil-example.com.attacker.test', 'example.com', false],
            ['https://example.com.attacker.test', 'example.com', false],
            ['https://example.com@attacker.test', 'example.com', false],
            ['https://example.com/path', 'example.com', false],
            ['https://example.com:99999', 'example.com', false],
            ['https://attacker.test', 'example.com, ', false],
            ['https://[::1]:8080', '[::1]', true],
        ];

        foreach ($cases as [$origin, $domains, $expected]) {
            $this->assertSame(
                $expected,
                \erLhcoreClassChatValidator::isAllowedWidgetOrigin($origin, $domains),
                var_export($origin, true) . ' against ' . var_export($domains, true)
            );
        }
    }

    public function test_widget_origin_resolution(): void
    {
        $previousServer = $_SERVER;

        try {
            $cases = [
                [['HTTP_ORIGIN' => 'https://example.com', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_HOST' => 'chat.example.com'], 'https://example.com'],
                [['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_HOST' => 'chat.example.com'], 'http://chat.example.com'],
                [['HTTP_SEC_FETCH_SITE' => 'cross-site'], ''],
                [['HTTP_SEC_FETCH_SITE' => 'same-origin'], ''],
                [[], ''],
            ];

            foreach ($cases as [$server, $expected]) {
                $_SERVER = $server;
                $this->assertSame($expected, \erLhcoreClassChatValidator::getWidgetOrigin(), 'origin for ' . json_encode($server));
            }
        } finally {
            $_SERVER = $previousServer;
        }
    }

    public function test_widget_origin_controller_checks(): void
    {
        $cases = [
            ['lhwidgetrestapi/settings', [], 'example.com', false, 'DENIED'],
            ['lhwidgetrestapi/settings', ['HTTP_ORIGIN' => 'https://evil-example.com.attacker.test'], 'example.com', false, 'DENIED'],
            ['lhwidgetrestapi/settings', ['HTTP_ORIGIN' => 'https://example.com'], 'example.com', false, 'ALLOWED'],
            ['lhwidgetrestapi/settings', ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_HOST' => 'example.com'], 'example.com', false, 'ALLOWED'],
            ['lhwidgetrestapi/settings', ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_HOST' => 'example.com'], 'example.com', false, 'DENIED'],
            ['lhwidgetrestapi/submitonline', [], 'example.com', false, 'DENIED'],
            ['lhwidgetrestapi/submitonline', ['HTTP_ORIGIN' => 'https://attacker.test'], 'example.com', false, 'DENIED'],
            ['lhwidgetrestapi/submitonline', ['HTTP_ORIGIN' => 'https://example.com'], 'example.com', false, 'ALLOWED'],
            ['lhwidgetrestapi/submitonline', [], 'example.com', true, 'ALLOWED'],
            ['lhwidgetrestapi/submitonline', [], '', false, 'ALLOWED'],
            ['lhwidgetrestapi/submitoffline', [], 'example.com', false, 'DENIED'],
            ['lhwidgetrestapi/submitoffline', ['HTTP_ORIGIN' => 'https://evil-example.com.attacker.test'], 'example.com', false, 'DENIED'],
            ['lhwidgetrestapi/submitoffline', ['HTTP_ORIGIN' => 'https://example.com'], 'example.com', false, 'ALLOWED'],
            ['lhcaptcha/captchastring', [], 'example.com', false, '{"result":"false"}'],
            ['lhcaptcha/captchastring', ['HTTP_ORIGIN' => 'https://evil-example.com.attacker.test'], 'example.com', false, '{"result":"false"}'],
            ['lhcaptcha/captchastring', ['HTTP_ORIGIN' => 'https://example.com'], 'example.com', false, 'ALLOWED'],
            ['lhcaptcha/captchastring', ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_HOST' => 'example.com'], 'example.com', false, 'ALLOWED'],
            ['lhcaptcha/captchastring', ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_HOST' => 'example.com'], 'example.com', false, '{"result":"false"}'],
            ['lhchat/getstatus', [], 'example.com', false, 'ALLOWED'],
            ['lhchat/getstatus', ['HTTP_ORIGIN' => 'https://evil-example.com.attacker.test'], 'example.com', false, ''],
        ];

        foreach ($cases as [$controller, $server, $domains, $rest, $expected]) {
            [$status, $output, $errors] = $this->runControllerScenario(compact('controller', 'server', 'domains', 'rest'));
            $this->assertSame(0, $status, $controller . ' exits successfully: ' . $errors);
            $this->assertSame($expected, $output, $controller . ' with ' . json_encode($server) . ($rest ? ' as REST API' : ''));
        }
    }

    public function test_empty_domain_list_skips_validation(): void
    {
        $controllers = [
            'lhwidgetrestapi/settings' => null,
            'lhwidgetrestapi/submitonline' => null,
            'lhwidgetrestapi/submitoffline' => null,
            'lhcaptcha/captchastring' => null,
            'lhchat/getstatus' => null,
        ];

        foreach ($controllers as $controller => $field) {
            foreach (['', '  '] as $domains) {
                $server = ['HTTP_ORIGIN' => 'https://example.com'];
                $post = $field === null ? [] : [$field => '1'];
                $skip_validator = true;
                [$status, $output, $errors] = $this->runControllerScenario(compact('controller', 'server', 'domains', 'post', 'skip_validator'));
                $this->assertSame(0, $status, $controller . ' exits successfully: ' . $errors);
                $this->assertSame('ALLOWED', $output, $controller . ' skips validation for ' . var_export($domains, true));
            }
        }
    }
}
