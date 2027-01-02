<?php

namespace Tests\Unit;

/**
 * Disabling an account has to terminate its existing sessions and move its departments.
 */
class DisabledUserSessionTest extends LegacyTestCase
{
    private $user;
    private $originalSession;
    private $originalInstance;
    private $originalPasswordValue;

    protected function setUp(): void
    {
        parent::setUp();

        $sys = \erLhcoreClassSystem::instance();
        if (self::$legacyBasePath && (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations'))) {
            $sys->SiteDir = self::$legacyBasePath . '/';
        }
        if (empty($sys->Language)) {
            $sys->Language = 'en_EN';
        }

        $this->originalSession = $_SESSION ?? null;
        $this->originalInstance = $GLOBALS['LhUserInstance'] ?? null;
        $this->originalPasswordValue = \erLhcoreClassModelChatConfig::fetch('password_data')->value;

        $this->user = new \erLhcoreClassModelUser();
        $this->user->username = 'disabled_session_' . bin2hex(random_bytes(6));
        $this->user->email = $this->user->username . '@example.com';
        $this->user->password = password_hash('irrelevant', PASSWORD_DEFAULT);
        $this->user->saveThis();

        $db = \ezcDbInstance::get();

        // Administrators group, so the permissions are never empty while the session is valid
        $db->query('INSERT INTO lh_groupuser (group_id, user_id) VALUES (1, ' . (int)$this->user->id . ')');

        $dep = new \erLhcoreClassModelUserDep();
        $dep->user_id = $this->user->id;
        $dep->dep_id = 1;
        $dep->saveThis();
    }

    protected function tearDown(): void
    {
        $db = \ezcDbInstance::get();
        $id = (int)$this->user->id;
        foreach (['lh_groupuser', 'lh_userdep', 'lh_userdep_disabled', 'lh_users_login', 'lh_notification_op_subscriber'] as $table) {
            $db->query("DELETE FROM {$table} WHERE user_id = {$id}");
        }
        $db->query("DELETE FROM lh_users WHERE id = {$id}");

        $config = \erLhcoreClassModelChatConfig::fetch('password_data');
        $config->value = $this->originalPasswordValue;
        unset($config->data);

        unset($GLOBALS['UserModelCache_' . $id]);
        $GLOBALS['LhUserInstance'] = $this->originalInstance;
        if ($this->originalSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->originalSession;
        }

        parent::tearDown();
    }

    private function restoreSession()
    {
        \erLhcoreClassUser::resetSession();
        unset($GLOBALS['UserModelCache_' . $this->user->id]);

        $_SESSION = [
            'lhc_ezcAuth_id' => $this->user->username,
            'lhc_ezcAuth_timestamp' => time(),
            'lhc_user_id' => $this->user->id,
            'lhc_user_pswd_hash' => $this->user->password,
        ];

        return new \erLhcoreClassUser();
    }

    private function countRows($table)
    {
        return (int)\ezcDbInstance::get()->query("SELECT COUNT(*) FROM {$table} WHERE user_id = " . (int)$this->user->id)->fetchColumn();
    }

    private function column($name)
    {
        return (int)\ezcDbInstance::get()->query("SELECT {$name} FROM lh_users WHERE id = " . (int)$this->user->id)->fetchColumn();
    }

    private function assertAnonymous($session)
    {
        $this->assertFalse($session->isLogged());
        $this->assertNull($session->getUserID());
        $this->assertArrayNotHasKey('lhc_user_id', $_SESSION);
        // Module dispatcher relies only on permissions, so the current request has to lose them too
        $this->assertFalse($session->hasAccessTo('lhuser', 'edituser'));
    }

    public function test_enabled_user_session_is_restored()
    {
        $session = $this->restoreSession();

        $this->assertTrue($session->isLogged());
        $this->assertEquals($this->user->id, $session->getUserID());
        $this->assertTrue($session->hasAccessTo('lhuser', 'edituser'));
    }

    public function test_disabled_user_session_is_terminated_in_the_same_request()
    {
        \ezcDbInstance::get()->query('UPDATE lh_users SET disabled = 1 WHERE id = ' . (int)$this->user->id);

        $this->assertAnonymous($this->restoreSession());
    }

    public function test_changed_password_terminates_session_in_the_same_request()
    {
        \ezcDbInstance::get()->query("UPDATE lh_users SET password = 'changed' WHERE id = " . (int)$this->user->id);

        $this->assertAnonymous($this->restoreSession());
    }

    public function test_bulk_disable_moves_departments()
    {
        $disabled = \LiveHelperChat\Helpers\User\Status::disableUsers(['filter' => ['id' => $this->user->id, 'disabled' => 0]]);

        $this->assertSame(1, $disabled);
        $this->assertSame(1, $this->column('disabled'));
        $this->assertSame(1, $this->column('force_logout'));
        $this->assertSame(0, $this->countRows('lh_userdep'));
        $this->assertSame(1, $this->countRows('lh_userdep_disabled'));

        \erLhcoreClassUserDep::changeDisableStatus($this->user->id, false);
        $this->assertSame(1, $this->countRows('lh_userdep'));
    }

    public function test_bulk_disable_skips_excluded_user()
    {
        $this->assertSame(0, \LiveHelperChat\Helpers\User\Status::disableUsers(['filter' => ['id' => $this->user->id]], $this->user->id));
        $this->assertSame(0, $this->column('disabled'));
        $this->assertSame(1, $this->countRows('lh_userdep'));
    }

    public function test_too_many_failed_logins_moves_departments()
    {
        $config = \erLhcoreClassModelChatConfig::fetch('password_data');
        $config->value = serialize(['max_attempts' => 1]);
        unset($config->data);

        \erLhcoreClassModelUserLogin::logUserAction(['type' => \erLhcoreClassModelUserLogin::TYPE_LOGIN_ATTEMPT, 'user_id' => $this->user->id, 'msg' => 'test', 'ip' => '203.0.113.78']);
        \erLhcoreClassModelUserLogin::disableIfRequired($this->user);

        $this->assertSame(1, $this->column('disabled'));
        $this->assertSame(0, $this->countRows('lh_userdep'));
        $this->assertSame(1, $this->countRows('lh_userdep_disabled'));
    }
}
