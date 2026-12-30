<?php

namespace Tests\Unit;

/**
 * Mail import has to assign replies to existing conversations. If the message we have replied to does not exist
 * anymore, our own reply starts an outgoing conversation with the customer as a sender.
 */
class MailImportConversationTest extends LegacyTestCase
{
    private const MESSAGE_ID = '<ME5PR01MB10942CB5BE8AC894439C516B79925A@ME5PR01MB10942.ausprd01.prod.outlook.com>';

    private $users = [];

    protected function tearDown(): void
    {
        foreach ($this->users as $id) {
            \ezcDbInstance::get()->query('DELETE FROM `lh_users` WHERE `id` = ' . (int)$id);
        }
        $this->users = [];
        parent::tearDown();
    }

    private function createUser(int $disabled): int
    {
        $user = new \erLhcoreClassModelUser();
        $user->username = $user->email = 'mail-owner-' . bin2hex(random_bytes(6)) . '@example.com';
        $user->disabled = $disabled;
        $user->saveThis();
        $this->users[] = $user->id;
        return (int)$user->id;
    }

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

    public function test_conversation_owner()
    {
        $operator = $this->createUser(0);
        $previousOwner = $this->createUser(0);
        $mailboxUser = $this->createUser(0);
        $disabled = $this->createUser(1);
        $disabledMailboxUser = $this->createUser(1);

        $byMessage = \erLhcoreClassMailconvParser::OWNER_MESSAGE;
        $byFollowUp = \erLhcoreClassMailconvParser::OWNER_FOLLOW_UP;
        $byMailbox = \erLhcoreClassMailconvParser::OWNER_MAILBOX;

        // message user, previous owner, mailbox user => conversation user, message user, source
        $cases = [
            'operator has priority' => [$operator, $previousOwner, $mailboxUser, $operator, $operator, $byMessage],
            'previous owner before mailbox user' => [0, $previousOwner, $mailboxUser, $previousOwner, $previousOwner, $byFollowUp],
            'customer reply to unknown message' => [0, 0, $mailboxUser, $mailboxUser, $mailboxUser, $byMailbox],
            'nobody is set' => [0, 0, 0, 0, 0, null],
            'disabled operator still owns the message' => [$disabled, 0, $mailboxUser, $mailboxUser, $disabled, $byMailbox],
            'disabled operator, previous owner is used' => [$disabled, $previousOwner, $mailboxUser, $previousOwner, $disabled, $byFollowUp],
            'disabled previous owner' => [0, $disabled, $mailboxUser, $mailboxUser, $mailboxUser, $byMailbox],
            'disabled previous owner, no mailbox user' => [0, $disabled, 0, 0, 0, null],
            'disabled mailbox user' => [0, 0, $disabledMailboxUser, 0, 0, null],
            'everyone is disabled' => [$disabled, $disabled, $disabledMailboxUser, 0, $disabled, null],
        ];

        foreach ($cases as $case => [$messageUserId, $followUpUserId, $mailboxUserId, $owner, $messageOwner, $source]) {
            $mailbox = new \erLhcoreClassModelMailconvMailbox();
            $mailbox->user_id = $mailboxUserId;

            $message = new \erLhcoreClassModelMailconvMessage();
            $message->user_id = $messageUserId;

            $conversation = new \erLhcoreClassModelMailconvConversation();

            $this->assertSame($source, \erLhcoreClassMailconvParser::setConversationOwner($conversation, $message, $mailbox, $followUpUserId), $case);
            $this->assertSame($owner, $conversation->user_id, $case);
            $this->assertSame($messageOwner, $message->user_id, $case);
        }
    }

    public function test_our_own_mail_of_disabled_operator_goes_to_mailbox_user()
    {
        $disabled = $this->createUser(1);

        $mailbox = new \erLhcoreClassModelMailconvMailbox();
        $mailbox->mail = 'support@example.com';
        $mailbox->user_id = $this->createUser(0);

        $message = new \erLhcoreClassModelMailconvMessage();
        $message->to_data = json_encode(['customer@example.org' => 'Customer']);
        $message->user_id = $disabled;

        $conversation = new \erLhcoreClassModelMailconvConversation();
        \erLhcoreClassMailconvParser::setOutgoingConversation($conversation, $message, $mailbox);

        $this->assertSame($mailbox->user_id, $conversation->user_id);
        $this->assertSame($disabled, $message->user_id);
    }
}
