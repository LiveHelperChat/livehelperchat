<?php

namespace Tests\Unit;

use LiveHelperChat\Helpers\LogSanitizer;
use Tests\TestCase;

/**
 * Credentials have to be removed from everything what is written to a log.
 */
class LogSanitizerTest extends TestCase
{
    const SECRET = '0d7c83aa91-fake';

    private function assertMasked($expected, $input)
    {
        $this->assertSame($expected, LogSanitizer::sanitize($input));
    }

    public function test_url_arguments_in_print_r()
    {
        $log = print_r(['request_url' => ['https://example.com/service?login=user206&api_key=' . self::SECRET . '&x=1']], true);
        $result = LogSanitizer::sanitize($log);

        $this->assertStringContainsString('?login=user206&api_key=***&x=1', $result);
        $this->assertStringNotContainsString(self::SECRET, $result);
    }

    public function test_url_argument_variations()
    {
        $this->assertMasked('https://e.com/?key=***&q=1', 'https://e.com/?key=abc123&q=1');
        $this->assertMasked('https://e.com/?apiKey=***', 'https://e.com/?apiKey=abc123');
        $this->assertMasked('https://e.com/?auth%5Bapi_key%5D=***&b=2', 'https://e.com/?auth%5Bapi_key%5D=abc&b=2');
        $this->assertMasked('https:\/\/e.com\/?token=***"', 'https:\/\/e.com\/?token=ab\/cd"');
        $this->assertMasked('https://user:***@e.com/path', 'https://user:pa55@e.com/path');
        $this->assertMasked('https://api.telegram.org/bot123456789:***/getMe', 'https://api.telegram.org/bot123456789:' . str_repeat('Ab1_', 9) . '/getMe');
    }

    public function test_print_r_properties()
    {
        $log = print_r(['api_key' => self::SECRET, 'token' => ['id' => 5], 'login' => 'joe', 'smtp_password' => 'two words'], true);
        $this->assertMasked(str_replace([self::SECRET, 'two words'], '***', $log), $log);
    }

    public function test_json_stays_valid_at_any_depth()
    {
        $data = ['method' => 'GET', 'api_key' => 'a"b\\', 'after' => 'kept', 'params_request' => [
            'url' => 'https://e.com/a?api_key=' . self::SECRET . '&id=7',
            'headers' => ['X-Api-Key: ' . self::SECRET, 'Authorization: Bearer ' . self::SECRET, 'Accept: application/json'],
            'body' => json_encode(['password' => 'x"y/' . self::SECRET, 'id' => 7, 'nested' => json_encode(['client_secret' => 'q"' . self::SECRET, 'id' => 8])]),
        ]];

        foreach ([0, JSON_PRETTY_PRINT, JSON_HEX_AMP] as $flags) {
            $result = LogSanitizer::sanitize(json_encode($data, $flags));
            $this->assertStringNotContainsString(self::SECRET, $result);

            $decoded = json_decode($result, true);
            $this->assertIsArray($decoded, $result);
            $this->assertSame('***', $decoded['api_key']);
            $this->assertSame('kept', $decoded['after']);
            $this->assertSame('https://e.com/a?api_key=***&id=7', $decoded['params_request']['url']);
            $this->assertSame(['X-Api-Key: ***', 'Authorization: Bearer ***', 'Accept: application/json'], $decoded['params_request']['headers']);

            $body = json_decode($decoded['params_request']['body'], true);
            $this->assertSame('***', $body['password']);
            $this->assertSame(7, $body['id']);
            $this->assertSame(['client_secret' => '***', 'id' => 8], json_decode($body['nested'], true));
        }
    }

    public function test_key_value_pairs_and_serialized_data()
    {
        $this->assertMasked('{"key":"api_key","value":"***"}', '{"key":"api_key","value":"abc"}');
        $this->assertStringNotContainsString(self::SECRET, LogSanitizer::sanitize(serialize(['password' => self::SECRET])));
        $this->assertStringNotContainsString(self::SECRET, LogSanitizer::sanitize(var_export(['password' => self::SECRET], true)));
    }

    public function test_known_formats_without_a_name()
    {
        foreach ([
            'sk-proj-' . str_repeat('aB3', 10),
            'AKIA' . str_repeat('A1', 8),
            'AIza' . str_repeat('aB3-x', 7),
            'ghp_' . str_repeat('a1', 18),
            'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0In0.c2lnbmF0dXJl',
        ] as $secret) {
            $this->assertMasked('Rejected *** now', 'Rejected ' . $secret . ' now');
            $this->assertMasked('"line\n***"', '"line\n' . $secret . '"');
        }

        $this->assertMasked('-----BEGIN PRIVATE KEY-----***', "-----BEGIN PRIVATE KEY-----\nabc+/\nabc\n-----END PRIVATE KEY-----");
    }

    public function test_regular_content_is_untouched()
    {
        foreach ([
            "Access denied for user 'lhc'@'localhost' (using password: YES)",
            'SyntaxError: Unexpected token: foo',
            '{"usage":{"prompt_tokens":120,"max_tokens":"500"},"api_key_location":"queryparams","auth_api_key_name":"api_key"}',
            'https://e.com/?monkey=1&keyword=chat&compass=2',
            '{"signature":"Best regards","task":"task-1234567890123456789012345"}',
            'Basic authentication is required',
            "#0 lib/core/lhcore/lhlog.php(90): ezcLog->log('Log entry', 8)",
        ] as $text) {
            $this->assertMasked($text, $text);
        }

        $this->assertSame(0, LogSanitizer::sanitize(0));
        $this->assertNull(LogSanitizer::sanitize(null));
    }

    public function test_large_messages_are_processed()
    {
        foreach (['a', 'a-_.', '\\"', '-', 'token ', 'eyJ', 'https://a:'] as $filler) {
            $big = str_repeat($filler, (int)(3000000 / strlen($filler)));

            $result = LogSanitizer::sanitize($big . ' {"password":"' . str_repeat('x\\"', 500000) . '","id":1}');
            $this->assertStringEndsWith('"password":"***","id":1}', $result);
        }
    }

    public function test_all_audit_writers_are_sanitized()
    {
        $root = dirname(__DIR__, 2) . '/lib/core/';

        $this->assertStringContainsString('LogSanitizer::sanitize($msg)', file_get_contents($root . 'lhcore/lhlog.php'));
        $this->assertStringContainsString('LogSanitizer::sanitize($e->getMessage()', file_get_contents($root . 'lhcore/lhmodule.php'));

        // Rest API requests logged as a system message in a chat
        $restApi = file_get_contents($root . 'lhgenericbot/actionTypes/lhgenericbotactionrestapi.php');
        $this->assertDoesNotMatchRegularExpression("/'debug' => true,\s+'content' => json_encode/", $restApi);
    }
}
