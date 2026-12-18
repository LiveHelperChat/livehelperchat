<?php

namespace Tests\Unit;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ProtectedWidgetArgumentsTest extends TestCase
{
    private const KEY = 'protected_widget_args_key_0123456789_abcdefghij';

    private function load(array $globalStartData = []): void
    {
        require_once __DIR__ . '/fixtures/encrypted_variable_stubs.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhexternal/lhsecurity.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhchat/lhchatvalidator.php';
        \erLhcoreClassModelChatConfig::$mockData['start_chat_data'] = $globalStartData;
    }

    private function token(string $value, string $aad, int $ttl = 600): string
    {
        return \lhSecurity::encrypt($value . '__varex' . (time() + $ttl), self::KEY, $aad);
    }

    public function test_not_protected_arguments_are_passed_as_is(): void
    {
        $this->load();
        $fields = ['priority' => 5, 'bot_id' => 3, 'operator' => '7'];
        Assert::assertSame($fields, \erLhcoreClassChatValidator::sanitizeWidgetArguments($fields, ['custom_fields_encryption' => self::KEY]));
        Assert::assertSame('a,b', \erLhcoreClassChatValidator::sanitizeWidgetTag('a,b', []));
    }

    public function test_protected_plain_values_are_ignored(): void
    {
        $this->load();
        $startData = ['custom_fields_encryption' => self::KEY, 'protected_args' => ['priority', 'bot_id', 'trigger_id', 'subject_id', 'operator', 'survey']];
        $result = \erLhcoreClassChatValidator::sanitizeWidgetArguments(['priority' => 10005, 'bot_id' => '5', 'trigger_id' => 5, 'subject_id' => 5, 'operator' => 1, 'survey' => 1, 'Question' => 'hi'], $startData);
        // Survey is protected by alias, not by encryption
        Assert::assertSame(['survey' => 1, 'Question' => 'hi'], $result);
    }

    public function test_protected_encrypted_values_are_decrypted(): void
    {
        $this->load();
        $startData = ['custom_fields_encryption' => self::KEY, 'protected_args' => ['priority', 'operator']];
        $result = \erLhcoreClassChatValidator::sanitizeWidgetArguments([
            'priority' => $this->token('10005', 'priority'),
            'operator' => $this->token('2', 'operator'),
            'bot_id' => 4,
        ], $startData);
        Assert::assertSame(['priority' => 10005, 'operator' => 2, 'bot_id' => 4], $result);
    }

    public function test_protected_value_requires_binding_expiration_and_v2(): void
    {
        $this->load();
        $startData = ['custom_fields_encryption' => self::KEY, 'protected_args' => ['priority']];

        // Value encrypted for another argument can not be reused
        Assert::assertNull(\erLhcoreClassChatValidator::resolveWidgetArgument('priority', $this->token('10005', 'operator'), $startData));
        // No key binding
        Assert::assertNull(\erLhcoreClassChatValidator::resolveWidgetArgument('priority', $this->token('10005', ''), $startData));
        // Expired
        Assert::assertNull(\erLhcoreClassChatValidator::resolveWidgetArgument('priority', $this->token('10005', 'priority', -10), $startData));
        // No expiration
        Assert::assertNull(\erLhcoreClassChatValidator::resolveWidgetArgument('priority', \lhSecurity::encrypt('10005', self::KEY, 'priority'), $startData));
        // Legacy encryption
        Assert::assertNull(\erLhcoreClassChatValidator::resolveWidgetArgument('priority', \lhSecurity::encryptLegacy('10005__varex' . (time() + 600), self::KEY), $startData));
        // Wrong key
        Assert::assertNull(\erLhcoreClassChatValidator::resolveWidgetArgument('priority', \lhSecurity::encrypt('10005__varex' . (time() + 600), str_repeat('x', 40), 'priority'), $startData));
        // Valid
        Assert::assertSame('10005', \erLhcoreClassChatValidator::resolveWidgetArgument('priority', $this->token('10005', 'priority'), $startData));
    }

    public function test_global_key_is_used_if_department_has_no_key(): void
    {
        $this->load(['custom_fields_encryption' => self::KEY]);
        $startData = ['custom_fields_encryption' => '', 'protected_args' => ['bot_id']];
        Assert::assertSame(['bot_id' => 9], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['bot_id' => $this->token('9', 'bot_id')], $startData));
    }

    public function test_url_safe_and_query_mangled_tokens_are_accepted(): void
    {
        $this->load();
        $startData = ['custom_fields_encryption' => self::KEY, 'protected_args' => ['trigger_id']];

        do {
            $token = $this->token('15', 'trigger_id');
        } while (strpbrk($token, '+/=') === false);

        $urlSafe = 'v2:' . strtr(substr($token, 3), ['+' => '-', '/' => '_', '=' => '.']);
        Assert::assertSame('15', \erLhcoreClassChatValidator::resolveWidgetArgument('trigger_id', $urlSafe, $startData));
        Assert::assertSame('15', \erLhcoreClassChatValidator::resolveWidgetArgument('trigger_id', str_replace('+', ' ', $token), $startData));
    }

    public function test_protected_tag_keeps_only_encrypted_parts(): void
    {
        $this->load();
        $startData = ['custom_fields_encryption' => self::KEY, 'protected_args' => ['tag']];
        $tag = $this->token('vip', 'tag') . ',spoofed,' . $this->token('gold', 'tag');
        Assert::assertSame('vip,gold', \erLhcoreClassChatValidator::sanitizeWidgetTag($tag, $startData));
        Assert::assertSame('', \erLhcoreClassChatValidator::sanitizeWidgetTag('spoofed', $startData));
        Assert::assertSame([], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['tag' => 'spoofed'], $startData));
    }

    public function test_protected_ignore_bot(): void
    {
        $this->load();
        $startData = ['custom_fields_encryption' => self::KEY, 'protected_args' => ['ignore_bot']];
        Assert::assertSame([], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['ignore_bot' => true], $startData), 'Plain boolean is ignored');
        Assert::assertSame([], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['ignore_bot' => 'true'], $startData), 'Plain string is ignored');
        Assert::assertSame(['ignore_bot' => true], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['ignore_bot' => $this->token('1', 'ignore_bot')], $startData));
        Assert::assertSame(['ignore_bot' => true], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['ignore_bot' => $this->token('true', 'ignore_bot')], $startData));
        Assert::assertSame([], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['ignore_bot' => $this->token('0', 'ignore_bot')], $startData));
        Assert::assertSame([], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['ignore_bot' => $this->token('1', 'bot_id')], $startData), 'Token bound to another argument');
        // Not protected - passed as is
        Assert::assertSame(['ignore_bot' => true], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['ignore_bot' => true], ['custom_fields_encryption' => self::KEY]));
    }

    public function test_protected_identifier(): void
    {
        $this->load();
        $startData = ['custom_fields_encryption' => self::KEY, 'protected_args' => ['identifier']];
        Assert::assertSame('', \erLhcoreClassChatValidator::sanitizeWidgetString('identifier', 'vip_page', $startData));
        Assert::assertSame('vip_page', \erLhcoreClassChatValidator::sanitizeWidgetString('identifier', $this->token('vip_page', 'identifier'), $startData));
        Assert::assertSame('', \erLhcoreClassChatValidator::sanitizeWidgetString('identifier', $this->token('vip_page', 'identifier', -5), $startData), 'Expired');
        Assert::assertSame('lhc', \erLhcoreClassChatValidator::sanitizeWidgetString('identifier', 'lhc', ['custom_fields_encryption' => self::KEY]), 'Not protected');
        Assert::assertSame(['identifier' => 'vip_page'], \erLhcoreClassChatValidator::sanitizeWidgetArguments(['identifier' => $this->token('vip_page', 'identifier')], $startData));
    }

    public function test_unknown_protected_argument_names_are_ignored(): void
    {
        $this->load();
        Assert::assertSame(['priority'], \erLhcoreClassChatValidator::getProtectedWidgetArguments(['protected_args' => ['priority', 'Question', 'jsvar', 'survey']]));
        Assert::assertSame([], \erLhcoreClassChatValidator::getProtectedWidgetArguments([]));
    }
}
