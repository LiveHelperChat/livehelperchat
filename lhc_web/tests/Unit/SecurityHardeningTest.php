<?php

namespace Tests\Unit;

/**
 * Hardening added after reviewing attack traffic (loose hash comparisons, visitor ID validation,
 * autologin secrets, non interactive login guard).
 */
class SecurityHardeningTest extends LegacyTestCase
{
    public function test_safe_hash_equals_rejects_type_juggling()
    {
        $this->assertTrue(\erLhcoreClassChat::safeHashEquals('abc123', 'abc123'));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc123', 'abc124'));

        // Magic hashes. Loose comparison treats both as 0
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('0e462097431906509019562988736854', '0'));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('0e462097431906509019562988736854', '0e830400451993494058024219903391'));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('1000', '1e3'));

        // Non scalar and empty values
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc', ['abc']));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc', null));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc', true));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('', ''));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals(null, ''));
    }

    public function test_visitor_id_validation()
    {
        $this->assertTrue(\erLhcoreClassModelChatOnlineUser::isValidVid(bin2hex(random_bytes(16))));
        $this->assertTrue(\erLhcoreClassModelChatOnlineUser::isValidVid('abc-DEF_123.x'));

        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid('"><svg onload=fetch(\'/index.php/aimcp/key\')>'));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid(''));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid(str_repeat('a', 51)));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid(['abc']));
    }

    public function test_autologin_secret_validation()
    {
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid('please_change_me'));
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid(''));
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid(null));
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid('short'));

        // Existing installations with 10+ characters secret keep working
        $this->assertTrue(\erLhcoreClassUserUtils::isAutologinSecretValid('0123456789'));

        // New secrets have to be at least 32 characters
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid('0123456789', true));
        $this->assertTrue(\erLhcoreClassUserUtils::isAutologinSecretValid(bin2hex(random_bytes(16)), true));
    }

    public function test_non_interactive_login_rejects_invalid_input()
    {
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive('', '', 'TEST'));
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive(['admin'], 'x', 'TEST'));
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive('admin', ['x'], 'TEST'));
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive(null, null, 'TEST'));
    }
}
