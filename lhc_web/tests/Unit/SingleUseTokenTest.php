<?php

namespace Tests\Unit;

/**
 * One time links must be used up atomically. Check-then-update let parallel requests with the
 * same link all pass the check.
 */
class SingleUseTokenTest extends LegacyTestCase
{
    public function test_chat_accept_link_is_claimed_once()
    {
        $accept = new \erLhcoreClassModelChatAccept();
        $accept->chat_id = 1;
        $accept->hash = bin2hex(random_bytes(10));
        $accept->wused = 0;
        $accept->saveThis();

        // Two requests loaded the link before either of them used it
        $first = \erLhcoreClassModelChatAccept::fetchByHash($accept->hash);
        $second = \erLhcoreClassModelChatAccept::fetchByHash($accept->hash);

        try {
            $this->assertSame(0, (int)$second->wused);
            $this->assertTrue($first->claim());
            $this->assertFalse($second->claim(), 'Link can be used only once');
            $this->assertSame(1, (int)\erLhcoreClassModelChatAccept::fetchByHash($accept->hash)->wused);
        } finally {
            $accept->removeThis();
        }
    }

    public function test_password_reset_hash_is_consumed_once()
    {
        $userId = 987654;
        $hash = \erLhcoreClassModelForgotPassword::randomPassword(40);
        \erLhcoreClassModelForgotPassword::setRemindHash($userId, $hash);

        try {
            $this->assertNotFalse(\erLhcoreClassModelForgotPassword::checkHash($hash));
            $this->assertTrue(\erLhcoreClassModelForgotPassword::consumeHash($hash));
            $this->assertFalse(\erLhcoreClassModelForgotPassword::consumeHash($hash), 'Hash can be used only once');
            $this->assertFalse(\erLhcoreClassModelForgotPassword::checkHash($hash));
        } finally {
            \erLhcoreClassModelForgotPassword::deleteHash($userId);
        }
    }

    public function test_expired_password_reset_hash_is_not_consumed()
    {
        $userId = 987655;
        $hash = \erLhcoreClassModelForgotPassword::randomPassword(40);

        $db = \ezcDbInstance::get();
        $stmt = $db->prepare('INSERT INTO lh_forgotpasswordhash (user_id, hash, created) VALUES (:user_id, :hash, :created)');
        $stmt->execute([':user_id' => $userId, ':hash' => $hash, ':created' => time() - 3600]);

        try {
            $this->assertFalse(\erLhcoreClassModelForgotPassword::consumeHash($hash));
        } finally {
            \erLhcoreClassModelForgotPassword::deleteHash($userId);
        }
    }
}
