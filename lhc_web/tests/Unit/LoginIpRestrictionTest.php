<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Login IP restrictions (Password requirements → Allow to login only from these IP).
 */
class LoginIpRestrictionTest extends LegacyTestCase
{
    private const TEST_IP = '203.0.113.78';

    private $originalPasswordValue;
    private $originalRemoteAddr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = self::TEST_IP;
        $this->originalPasswordValue = \erLhcoreClassModelChatConfig::fetch('password_data')->value;
    }

    protected function tearDown(): void
    {
        $config = \erLhcoreClassModelChatConfig::fetch('password_data');
        $config->value = $this->originalPasswordValue;
        unset($config->data);

        if ($this->originalRemoteAddr === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->originalRemoteAddr;
        }

        parent::tearDown();
    }

    #[DataProvider('restrictionProvider')]
    public function test_ip_restrictions($allowedIp, $expected)
    {
        // In memory only, the stored configuration is not changed
        $config = \erLhcoreClassModelChatConfig::fetch('password_data');
        $config->value = serialize(array('allow_login_from_ip' => $allowedIp));
        unset($config->data);

        $this->assertSame($expected, \erLhcoreClassUserUtils::isLoginIpAllowed());
    }

    /**
     * setLoggedUser is the last guard for every login, including the ones where credentials were verified (passkey, 2FA)
     */
    public function test_set_logged_user_refuses_not_allowed_ip()
    {
        $config = \erLhcoreClassModelChatConfig::fetch('password_data');
        $config->value = serialize(array('allow_login_from_ip' => '10.0.0.1'));
        unset($config->data);

        $user = \erLhcoreClassUser::instance();
        $userId = (int)$user->getUserID() + 1;

        $this->assertFalse($user->setLoggedUser($userId));
        $this->assertFalse($user->setLoggedUser($userId, false, true));
        $this->assertNotEquals($userId, $user->getUserID());
    }

    public static function restrictionProvider()
    {
        return array(
            'no restrictions' => array('', true),
            'blank restrictions' => array(' ', true),
            'allowed IP' => array('10.0.0.1, 203.0.113.*', true),
            'refused IP' => array('10.0.0.1', false),
        );
    }
}
