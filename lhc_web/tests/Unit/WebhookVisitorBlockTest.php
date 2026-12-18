<?php

namespace Tests\Unit;

/**
 * Blocks by online visitor profile (the only blocking option for third party chats) looked visitors up by
 * `md5(incoming_id . '_' . chat_external_id)`, while records are renamed to the signed `vid`, so a blocked
 * third party chat could write again.
 */
class WebhookVisitorBlockTest extends LegacyTestCase
{
    private $createdVids = [];

    protected function tearDown(): void
    {
        foreach ($this->createdVids as $vid) {
            foreach (\erLhcoreClassModelChatOnlineUser::getList(['filter' => ['vid' => $vid]]) as $item) {
                $item->removeThis();
            }
        }

        parent::tearDown();
    }

    private function webhookVisitor($vid)
    {
        $onlineUser = new \erLhcoreClassModelChatOnlineUser();
        $onlineUser->vid = $vid;
        $onlineUser->ip = '127.0.0.1';
        $onlineUser->last_visit = time();
        $onlineUser->saveThis();
        $this->createdVids[] = $vid;
        return $onlineUser;
    }

    public function test_block_lookup_finds_signed_and_legacy_visitor()
    {
        $incomingId = random_int(100000, 999999);

        $externalSigned = 'ext_' . bin2hex(random_bytes(6));
        $signed = $this->webhookVisitor(\erLhcoreClassChatWebhookIncoming::getOnlineVisitorVid($incomingId, $externalSigned));
        $this->assertSame($signed->id, \erLhcoreClassChatWebhookIncoming::fetchOnlineVisitor($incomingId, $externalSigned)->id);

        $externalLegacy = 'ext_' . bin2hex(random_bytes(6));
        $legacy = $this->webhookVisitor(\erLhcoreClassChatWebhookIncoming::getLegacyOnlineVisitorVid($incomingId, $externalLegacy));
        $this->assertSame($legacy->id, \erLhcoreClassChatWebhookIncoming::fetchOnlineVisitor($incomingId, $externalLegacy)->id);

        $this->assertFalse(\erLhcoreClassChatWebhookIncoming::fetchOnlineVisitor($incomingId, 'ext_' . bin2hex(random_bytes(6))));
        $this->assertFalse(\erLhcoreClassChatWebhookIncoming::fetchOnlineVisitor($incomingId + 1, $externalSigned), 'Bound to the webhook');
    }

    public function test_block_lookup_prefers_signed_visitor()
    {
        $incomingId = random_int(100000, 999999);
        $external = 'ext_' . bin2hex(random_bytes(6));

        $legacy = $this->webhookVisitor(\erLhcoreClassChatWebhookIncoming::getLegacyOnlineVisitorVid($incomingId, $external));
        $signed = $this->webhookVisitor(\erLhcoreClassChatWebhookIncoming::getOnlineVisitorVid($incomingId, $external));

        $this->assertSame($signed->id, \erLhcoreClassChatWebhookIncoming::fetchOnlineVisitor($incomingId, $external)->id);
        $this->assertNotSame($legacy->id, $signed->id);
    }
}
