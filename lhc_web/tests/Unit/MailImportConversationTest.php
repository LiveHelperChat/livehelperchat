<?php

namespace Tests\Unit;

/**
 * Mail import has to assign replies to existing conversations. If the message we have replied to does not exist
 * anymore, our own reply starts an outgoing conversation with the customer as a sender.
 */
class MailImportConversationTest extends LegacyTestCase
{
    private const MESSAGE_ID = '<ME5PR01MB10942CB5BE8AC894439C516B79925A@ME5PR01MB10942.ausprd01.prod.outlook.com>';

    public function test_message_id_is_cleaned()
    {
        $cases = [
            self::MESSAGE_ID => self::MESSAGE_ID,
            ' ' . self::MESSAGE_ID => self::MESSAGE_ID,
            '<A@x.prod.outlook. com>' => '<A@x.prod.outlook.com>',
            "\t<A@x. prod.\r\n outlook.com> " => '<A@x.prod.outlook.com>',
            '<A@x. com> <B@x.com>' => '<A@x.com> <B@x.com>',
            'without brackets' => 'without brackets',
            '' => '',
        ];

        foreach ($cases as $messageId => $expected) {
            $this->assertSame($expected, \erLhcoreClassMailconvParser::cleanMessageId($messageId));
        }
    }

    public function test_our_own_mail_starts_outgoing_conversation()
    {
        $mailbox = new \erLhcoreClassModelMailconvMailbox();
        $mailbox->mail = 'support@example.com';
        $mailbox->user_id = 77;

        foreach ([55 => 55, 0 => 77] as $messageUserId => $expected) {
            $message = new \erLhcoreClassModelMailconvMessage();
            $message->from_address = 'support@example.com';
            $message->to_data = json_encode(['customer@example.org' => 'Customer', 'other@example.org' => '']);
            $message->user_id = $messageUserId;

            $conversation = new \erLhcoreClassModelMailconvConversation();
            $conversation->from_address = 'support@example.com';
            $conversation->from_name = 'Support';

            \erLhcoreClassMailconvParser::setOutgoingConversation($conversation, $message, $mailbox);

            $this->assertSame('customer@example.org', $conversation->from_address);
            $this->assertSame('Customer', $conversation->from_name);
            $this->assertSame(\erLhcoreClassModelMailconvConversation::START_OUT, $conversation->start_type);
            $this->assertSame(\erLhcoreClassModelMailconvConversation::STATUS_CLOSED, $conversation->status);
            $this->assertGreaterThan(0, $conversation->cls_time);
            $this->assertSame($expected, $conversation->user_id);
            $this->assertSame($expected, $message->user_id);
        }
    }
}
