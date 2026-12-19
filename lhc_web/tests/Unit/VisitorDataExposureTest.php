<?php

namespace Tests\Unit;

/**
 * A known online visitor `vid` must not be enough to read another visitor's nick or take over their chat.
 */
class VisitorDataExposureTest extends LegacyTestCase
{
    private function onlineUser($invitationId = 0, array $onlineAttrSystem = [])
    {
        $onlineUser = new \erLhcoreClassModelChatOnlineUser();
        $onlineUser->vid = bin2hex(random_bytes(16));
        $onlineUser->invitation_id = $invitationId;
        $onlineUser->online_attr_system = empty($onlineAttrSystem) ? '' : json_encode($onlineAttrSystem);
        return $onlineUser;
    }

    /**
     * widgetrestapi/getinvitation assigned any invitation id from the payload. Its returning visitor
     * message filled `{nick}` from the visitor's last chat.
     */
    public function test_visitor_cannot_pick_arbitrary_invitation()
    {
        $onlineUser = $this->onlineUser();

        $this->assertFalse($onlineUser->canShowInvitation(5));
        $this->assertFalse($onlineUser->canShowInvitation('5'));
        $this->assertFalse($onlineUser->canShowInvitation(0));
        $this->assertFalse($onlineUser->canShowInvitation(true));
        $this->assertFalse($onlineUser->canShowInvitation(null));
        $this->assertFalse($onlineUser->canShowInvitation('5abc'));
        $this->assertFalse($onlineUser->canShowInvitation('-5'));
        $this->assertFalse($onlineUser->canShowInvitation(5.0));
        $this->assertFalse($onlineUser->canShowInvitation([5]));
    }

    public function test_assigned_invitation_can_be_shown()
    {
        $onlineUser = $this->onlineUser(7);

        $this->assertTrue($onlineUser->canShowInvitation(7));
        $this->assertTrue($onlineUser->canShowInvitation('7'));
        $this->assertFalse($onlineUser->canShowInvitation(8));
        $this->assertFalse($onlineUser->canShowInvitation(true));
    }

    public function test_offered_invitations_can_be_shown()
    {
        $onlineUser = $this->onlineUser(0, ['lhc_ir' => 1]);

        $this->assertTrue($onlineUser->rememberOfferedInvitations([3, '4', 0, -1, 3]));
        $this->assertSame([3, 4], $onlineUser->online_attr_system_array['lhc_inv_offered']);
        $this->assertSame(1, json_decode($onlineUser->online_attr_system, true)['lhc_ir'], 'Other system attributes are kept');

        // Nothing new, nothing to save
        $this->assertFalse($onlineUser->rememberOfferedInvitations([4]));

        // Added to the ones offered earlier during the visit
        $this->assertTrue($onlineUser->rememberOfferedInvitations([9]));
        $this->assertSame([3, 4, 9], json_decode($onlineUser->online_attr_system, true)['lhc_inv_offered']);

        $this->assertTrue($onlineUser->canShowInvitation(3));
        $this->assertTrue($onlineUser->canShowInvitation('9'));
        $this->assertFalse($onlineUser->canShowInvitation(5));
    }

    public function test_offered_invitations_are_limited()
    {
        $onlineUser = $this->onlineUser();
        $onlineUser->rememberOfferedInvitations(range(1, \erLhcoreClassModelChatOnlineUser::OFFERED_INVITATIONS_LIMIT + 10));

        $offered = $onlineUser->online_attr_system_array['lhc_inv_offered'];
        $this->assertCount(\erLhcoreClassModelChatOnlineUser::OFFERED_INVITATIONS_LIMIT, $offered);
        $this->assertFalse($onlineUser->canShowInvitation(1));
        $this->assertTrue($onlineUser->canShowInvitation(\erLhcoreClassModelChatOnlineUser::OFFERED_INVITATIONS_LIMIT + 10));
    }

    public function test_tampered_offered_list_is_ignored()
    {
        $onlineUser = $this->onlineUser(0, ['lhc_inv_offered' => 'all']);
        $this->assertFalse($onlineUser->canShowInvitation(1));

        $this->assertTrue($onlineUser->rememberOfferedInvitations([2]));
        $this->assertSame([2], $onlineUser->online_attr_system_array['lhc_inv_offered']);
    }

    /**
     * Incoming webhook visitors had `vid = md5(incoming_id . '_' . chat_external_id)`, which anyone
     * knowing a Telegram chat id or WhatsApp number could compute.
     */
    public function test_webhook_visitor_vid_is_not_derivable()
    {
        $vid = \erLhcoreClassChatWebhookIncoming::getOnlineVisitorVid(3, '123456789');

        $this->assertTrue(\erLhcoreClassModelChatOnlineUser::isValidVid($vid));
        $this->assertSame(40, strlen($vid));
        $this->assertNotSame(md5('3_123456789'), $vid);
        $this->assertSame(md5('3_123456789'), \erLhcoreClassChatWebhookIncoming::getLegacyOnlineVisitorVid(3, '123456789'));

        // Stable for the same chat, different for another one
        $this->assertSame($vid, \erLhcoreClassChatWebhookIncoming::getOnlineVisitorVid(3, '123456789'));
        $this->assertNotSame($vid, \erLhcoreClassChatWebhookIncoming::getOnlineVisitorVid(3, '123456780'));
        $this->assertNotSame($vid, \erLhcoreClassChatWebhookIncoming::getOnlineVisitorVid(4, '123456789'));

        // Depends on the installation secret
        $secret = (string)\erConfigClassLhConfig::getInstance()->getSetting('site', 'secrethash');
        $this->assertSame(substr(hash_hmac('sha256', 'webhook_vid_3_123456789', $secret), 0, 40), $vid);
        $this->assertNotSame(substr(hash_hmac('sha256', 'webhook_vid_3_123456789', $secret . 'x'), 0, 40), $vid);
    }

    /**
     * chat/start issued 20 char `lhc_vid` cookies. handleRequest replaces such vid, the new one must be stored
     * and handed back so the returning visitor keeps one online visitor record instead of a new one per chat.
     */
    public function test_legacy_short_vid_is_replaced_and_persisted()
    {
        $serverBackup = $_SERVER;
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $legacyVid = substr(sha1(random_bytes(16)), 0, 20);

        $onlineUser = new \erLhcoreClassModelChatOnlineUser();
        $onlineUser->vid = $legacyVid;
        $onlineUser->ip = \erLhcoreClassIPDetect::getIP();
        $onlineUser->last_visit = time();
        $onlineUser->last_check_time = time();
        $onlineUser->first_visit = time();
        $onlineUser->total_visits = 1;
        $onlineUser->saveThis();

        try {
            // Same as widgetrestapi/submitonline, no page view is logged
            $params = ['check_message_operator' => true, 'message_seen_timeout' => 24];

            $item = \erLhcoreClassModelChatOnlineUser::handleRequest($params + ['vid' => $legacyVid]);

            $this->assertInstanceOf(\erLhcoreClassModelChatOnlineUser::class, $item);
            $this->assertSame($onlineUser->id, $item->id, 'Existing record is reused');
            $this->assertSame(32, strlen($item->vid));
            $this->assertNotSame($legacyVid, $item->vid);

            // Stored even without a page view, otherwise the visitor would get the new vid but the record would keep the old one
            $this->assertSame($item->vid, \erLhcoreClassModelChatOnlineUser::fetch($onlineUser->id)->vid);

            // Next request with the vid handed back finds the same record
            $again = \erLhcoreClassModelChatOnlineUser::handleRequest($params + ['vid' => $item->vid]);
            $this->assertSame($onlineUser->id, $again->id);
            $this->assertSame($item->vid, $again->vid);
        } finally {
            $_SERVER = $serverBackup;
            \erLhcoreClassModelChatOnlineUser::fetch($onlineUser->id)->removeThis();
        }
    }
}
