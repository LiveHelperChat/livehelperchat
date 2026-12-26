<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Anyone can call these endpoints. An array where text is expected, or text where an array is expected, ended with
 * a TypeError and a 503 page.
 */
class PublicEndpointParameterTypeTest extends LegacyTestCase
{
    private const VID = 'a1b2c3d4e5f6a7b8c9d0a1b2c3d4e5f6';

    protected function setUp(): void
    {
        parent::setUp();
        $this->removeVisitor();

        $visitor = new \erLhcoreClassModelChatOnlineUser();
        $visitor->vid = self::VID;
        $visitor->first_visit = $visitor->last_visit = time();
        $visitor->saveThis();
    }

    protected function tearDown(): void
    {
        $this->removeVisitor();
        parent::tearDown();
    }

    private function removeVisitor(): void
    {
        \ezcDbInstance::get()->prepare('DELETE FROM `lh_chat_online_user` WHERE `vid` = :vid')->execute([':vid' => self::VID]);
    }

    private function runModule(string $module, array $args): string
    {
        $command = [PHP_BINARY, dirname(__DIR__) . '/fixtures/run_module.php', json_encode($args + ['module' => 'modules/' . $module . '.php'])];
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $output, $code);
        $output = implode("\n", $output);

        $this->assertSame(0, $code, $output);
        $this->assertStringNotContainsString('TypeError', $output);

        return $output;
    }

    public static function invalidRequests(): array
    {
        $visitor = ['user_parameters_unordered' => ['vid' => self::VID]];
        $offline = ['user_parameters_unordered' => ['priority' => null]];

        return [
            'form embed identifier' => ['lhform/embed', ['params' => ['user_parameters' => ['form_id' => '1']], 'get' => ['identifier' => ['x']]], '/form/formwidget/1"'],
            'log event data' => ['lhchat/logevent', ['params' => $visitor, 'get' => ['data' => ['x']]], '{"stored":"true"}'],
            'log event is not a list' => ['lhchat/logevent', ['params' => $visitor, 'get' => ['data' => '"x"']], '{"stored":"true"}'],
            'log event items' => ['lhchat/logevent', ['params' => $visitor, 'get' => ['data' => '["a",{"id":["a"]},{"id":"a","val":["a"]}]']], '{"stored":"true"}'],
            'log conversion data' => ['lhwidgetrestapi/logconversions', ['params' => $visitor, 'get' => ['data' => ['x']]], '{"stored":"true"}'],
            'chat status department' => ['lhwidgetrestapi/chatcheckstatus', ['get' => ['dep' => ['1'], 'dot' => '1']], '"change_status":true'],
            'invitation department' => ['lhwidgetrestapi/checkinvitation', ['get' => ['vid' => self::VID, 'dep' => ['1']]], '"status":'],
            'invitation arguments' => ['lhwidgetrestapi/checkinvitation', ['get' => ['vid' => self::VID, 'ua' => ['1']]], '"status":'],
            'invitation shown before' => ['lhwidgetrestapi/checkinvitation', ['get' => ['vid' => self::VID, 'init' => '1', 'dyn' => ['1']]], '"status":'],
            'start chat fields' => ['lhwidgetrestapi/submitonline', ['body' => '{"department":["1"],"fields":"1"}'], '"success":false'],
            'offline fields' => ['lhwidgetrestapi/submitoffline', ['params' => $offline, 'body' => '{"department":["1"],"fields":"1"}'], '"success":false'],
            'offline document' => ['lhwidgetrestapi/submitoffline', ['params' => $offline, 'post' => ['document' => ['x']], 'body' => '{}'], '"success":false'],
            'captcha timestamp' => ['lhcaptcha/captchastring', ['params' => ['user_parameters' => ['captcha_name' => 'a', 'timets' => 'xyz']]], '{"result":"false"}'],
        ];
    }

    #[DataProvider('invalidRequests')]
    public function test_invalid_type_is_ignored(string $module, array $args, string $expected): void
    {
        $this->assertStringContainsString($expected, $this->runModule($module, $args));
    }

    public function test_valid_values_still_work(): void
    {
        $this->assertStringContainsString('/form/formwidget/1?identifier=abc"', $this->runModule('lhform/embed', ['params' => ['user_parameters' => ['form_id' => '1']], 'get' => ['identifier' => 'abc']]));
        $this->assertMatchesRegularExpression('/"result":"[0-9a-f]{64}"/', $this->runModule('lhcaptcha/captchastring', ['params' => ['user_parameters' => ['captcha_name' => 'a', 'timets' => (string)time()]]]));
    }
}
