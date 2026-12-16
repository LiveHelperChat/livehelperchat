<?php

namespace Tests\Unit;

/**
 * Failed login throttling by IP (Password requirements → Failed login throttling by IP).
 */
class LoginThrottleTest extends LegacyTestCase
{
    private const TEST_IP = '203.0.113.77';

    private $originalPasswordValue;
    private $originalRemoteAddr;

    protected function setUp(): void
    {
        parent::setUp();

        // Translations need the site directory, which a web request would set
        $sys = \erLhcoreClassSystem::instance();
        if (self::$legacyBasePath && (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations'))) {
            $sys->SiteDir = self::$legacyBasePath . '/';
        }
        if (empty($sys->Language)) {
            $sys->Language = 'en_EN';
        }

        $this->originalRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = self::TEST_IP;

        $this->originalPasswordValue = \erLhcoreClassModelChatConfig::fetch('password_data')->value;

        $this->cleanLog();
        $this->setThrottle(array('ip_throttle_attempts' => 3, 'ip_throttle_window' => 15, 'ip_throttle_block' => 15));
    }

    protected function tearDown(): void
    {
        $this->cleanLog();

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

    private function setThrottle(array $settings)
    {
        // In memory only, the stored configuration is not changed
        $config = \erLhcoreClassModelChatConfig::fetch('password_data');
        $config->value = serialize(array_merge(array('allow_login_from_ip' => '', 'max_attempts' => 0), $settings));
        unset($config->data);
    }

    private function cleanLog()
    {
        $stmt = \ezcDbInstance::get()->prepare('DELETE FROM lh_users_login WHERE ip = :ip');
        $stmt->bindValue(':ip', self::TEST_IP);
        $stmt->execute();
    }

    private function countLog($type)
    {
        return \erLhcoreClassModelUserLogin::getCount(array('filter' => array('ip' => self::TEST_IP, 'type' => $type)));
    }

    private function failLogin()
    {
        return \erLhcoreClassUserUtils::authenticateNonInteractive('lhc_throttle_test_unknown_user', 'wrong-password', 'TEST');
    }

    private function moveLogBack($seconds)
    {
        $stmt = \ezcDbInstance::get()->prepare('UPDATE lh_users_login SET ctime = ctime - :seconds WHERE ip = :ip');
        $stmt->bindValue(':seconds', $seconds, \PDO::PARAM_INT);
        $stmt->bindValue(':ip', self::TEST_IP);
        $stmt->execute();
    }

    public function test_unknown_user_failures_are_logged_without_user()
    {
        $this->assertFalse($this->failLogin());

        $log = \erLhcoreClassModelUserLogin::findOne(array('filter' => array('ip' => self::TEST_IP, 'type' => \erLhcoreClassModelUserLogin::TYPE_LOGIN_ATTEMPT)));
        $this->assertInstanceOf(\erLhcoreClassModelUserLogin::class, $log);
        $this->assertSame(0, (int)$log->user_id);
        $this->assertStringNotContainsString('lhc_throttle_test_unknown_user', $log->msg, 'attempted username is not stored');
    }

    public function test_ip_is_blocked_after_threshold_and_refused_before_password_check()
    {
        $this->failLogin();
        $this->failLogin();
        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft(), 'not blocked below the threshold');

        $this->failLogin();
        $this->assertSame(1, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_IP_THROTTLED), 'block is logged once');

        $secondsLeft = \erLhcoreClassModelUserLogin::getThrottleSecondsLeft();
        $this->assertGreaterThan(14 * 60, $secondsLeft);
        $this->assertLessThanOrEqual(15 * 60, $secondsLeft);

        // Blocked attempts are refused before authentication and are not logged again
        $this->assertFalse($this->failLogin());
        $this->assertFalse($this->failLogin());
        $this->assertSame(3, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_LOGIN_ATTEMPT));
        $this->assertSame(1, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_IP_THROTTLED));

        $this->assertStringContainsString('15', \erLhcoreClassModelUserLogin::getThrottleMessage($secondsLeft));
    }

    public function test_other_ip_is_not_blocked()
    {
        for ($i = 0; $i < 3; $i++) {
            $this->failLogin();
        }

        $this->assertGreaterThan(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft());
        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft('203.0.113.78'));
    }

    public function test_block_expires_and_counter_starts_over()
    {
        $this->setThrottle(array('ip_throttle_attempts' => 3, 'ip_throttle_window' => 60, 'ip_throttle_block' => 15));

        for ($i = 0; $i < 3; $i++) {
            $this->failLogin();
        }
        $this->assertGreaterThan(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft());

        $this->moveLogBack(16 * 60);
        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft(), 'block ended');

        // The three failures are still inside the 60 minute window, but they caused the last block
        $this->failLogin();
        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft(), 'one new failure does not block again');

        $this->failLogin();
        $this->failLogin();
        $this->assertGreaterThan(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft(), 'three new failures block again');
        $this->assertSame(2, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_IP_THROTTLED));
    }

    public function test_failures_outside_window_are_not_counted()
    {
        $this->failLogin();
        $this->failLogin();
        $this->moveLogBack(16 * 60);

        $this->failLogin();
        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft());
    }

    public function test_password_reset_requests_block_the_ip()
    {
        \erLhcoreClassModelUserLogin::logForgotPasswordRequest(false);
        \erLhcoreClassModelUserLogin::logForgotPasswordRequest(false);
        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft());

        \erLhcoreClassModelUserLogin::logForgotPasswordRequest(false);
        $this->assertGreaterThan(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft(), 'reset requests start a block');

        $log = \erLhcoreClassModelUserLogin::findOne(array('filter' => array('ip' => self::TEST_IP, 'type' => \erLhcoreClassModelUserLogin::TYPE_FORGOT_PASSWORD_REQUEST)));
        $this->assertSame(0, (int)$log->user_id, 'unknown e-mail is logged without user');

        // The block is shared, so login is refused too, before the password is checked
        $this->assertFalse($this->failLogin());
        $this->assertSame(0, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_LOGIN_ATTEMPT));
    }

    public function test_failed_logins_and_reset_requests_are_counted_separately()
    {
        $this->failLogin();
        $this->failLogin();
        \erLhcoreClassModelUserLogin::logForgotPasswordRequest(false);
        \erLhcoreClassModelUserLogin::logForgotPasswordRequest(false);

        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft(), 'two of each stays under a limit of three');
    }

    public function test_reset_request_does_not_create_pending_forced_reset()
    {
        // TYPE_PASSWORD_RESET_REQUEST with pending status forces a password change on next login, so self-service requests must not use it
        \erLhcoreClassModelUserLogin::logForgotPasswordRequest(1);
        $this->assertSame(0, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_PASSWORD_RESET_REQUEST));
        $this->assertSame(1, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_FORGOT_PASSWORD_REQUEST));
    }

    public function test_whitelisted_ip_is_never_blocked()
    {
        $this->setThrottle(array('ip_throttle_attempts' => 3, 'ip_throttle_whitelist' => '10.0.0.0/8, 203.0.113.0/24'));

        for ($i = 0; $i < 5; $i++) {
            $this->failLogin();
        }

        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft());
        $this->assertSame(0, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_IP_THROTTLED));
        $this->assertSame(5, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_LOGIN_ATTEMPT), 'failures are still logged');
    }

    public function test_throttling_is_off_by_default()
    {
        $this->setThrottle(array());

        for ($i = 0; $i < 5; $i++) {
            $this->failLogin();
        }

        $this->assertSame(0, \erLhcoreClassModelUserLogin::getThrottleSecondsLeft());
        $this->assertSame(0, $this->countLog(\erLhcoreClassModelUserLogin::TYPE_IP_THROTTLED));
    }
}
