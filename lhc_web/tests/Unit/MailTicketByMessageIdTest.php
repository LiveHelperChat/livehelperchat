<?php

namespace Tests\Unit;

/**
 * After a new e-mail is sent, page waits until the copy from the send folder is imported and shows the ticket.
 */
class MailTicketByMessageIdTest extends LegacyTestCase
{
    private const MESSAGE_ID = '<ticket-by-message-id-test@example.com>';

    private $mailboxes = [];
    private $conversations = [];
    private $userId = null;

    protected function tearDown(): void
    {
        $db = \ezcDbInstance::get();
        $db->prepare('DELETE FROM `lhc_mailconv_msg` WHERE `message_id` = ?')->execute([self::MESSAGE_ID]);
        foreach ($this->conversations as $id) {
            $db->query('DELETE FROM `lhc_mailconv_conversation` WHERE `id` = ' . (int)$id);
        }
        foreach ($this->mailboxes as $id) {
            $db->query('DELETE FROM `lhc_mailconv_mailbox` WHERE `id` = ' . (int)$id);
        }
        if ($this->userId !== null) {
            $db->query('DELETE FROM `lh_users_login` WHERE `user_id` = ' . (int)$this->userId);
            $db->query('DELETE FROM `lh_users` WHERE `id` = ' . (int)$this->userId);
        }
        parent::tearDown();
    }

    private function createMailbox(string $mail, bool $syncSent, ?int $syncStatus = null): int
    {
        $mailbox = new \erLhcoreClassModelMailconvMailbox();
        $mailbox->mail = $mail;
        $mailbox->active = 0;
        // Sync in progress, so endpoint does not start it
        $mailbox->sync_status = $syncStatus ?? \erLhcoreClassModelMailconvMailbox::SYNC_PROGRESS;
        $mailbox->mailbox_sync = json_encode([['path' => 'Sent', 'sync' => $syncSent, 'send_folder' => true]]);
        $mailbox->saveThis();
        return $this->mailboxes[] = (int)$mailbox->id;
    }

    private function import(int $mailboxId): int
    {
        $conversation = new \erLhcoreClassModelMailconvConversation();
        $conversation->dep_id = 1;
        $conversation->mailbox_id = $mailboxId;
        $conversation->saveThis();
        $this->conversations[] = $conversation->id;

        $message = new \erLhcoreClassModelMailconvMessage();
        $message->mailbox_id = $mailboxId;
        $message->conversation_id = $conversation->id;
        $message->message_id = self::MESSAGE_ID;
        $message->saveThis();

        return (int)$conversation->id;
    }

    private function request(int $mailboxId, ?int $userId = null, array $post = []): array
    {
        $args = [
            'module' => 'modules/lhmailconv/geticketbymessageid.php',
            'user_id' => $userId,
            'post' => $post + ['message_id' => self::MESSAGE_ID, 'mailbox_id' => $mailboxId, 'scheduled' => 0, 'copy_id' => 0, 'counter' => 1]
        ];
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__) . '/fixtures/run_module.php', json_encode($args)])), $output, $code);
        $output = implode("\n", $output);
        $this->assertSame(0, $code, $output);

        $response = json_decode($output, true);
        $this->assertIsArray($response, $output);
        return $response;
    }

    public function test_waits_for_the_import_only_if_send_folder_is_synced()
    {
        $response = $this->request($this->createMailbox('synced@example.com', true));
        $this->assertFalse($response['found']);
        $this->assertArrayNotHasKey('stop', $response);

        $response = $this->request($this->createMailbox('notsynced@example.com', false));
        $this->assertFalse($response['found']);
        $this->assertTrue($response['stop']);
        $this->assertStringContainsString('not synced', $response['progress']);
    }

    public function test_waits_without_resque_extension()
    {
        $this->assertFalse(class_exists('erLhcoreClassExtensionLhcphpresque'));

        // Sync has finished, but the ticket was not found. Each fifth request schedules it again.
        $mailboxId = $this->createMailbox('pending@example.com', true, \erLhcoreClassModelMailconvMailbox::SYNC_PENDING);
        $response = $this->request($mailboxId, null, ['scheduled' => 1, 'counter' => 5]);
        $this->assertFalse($response['found']);
        $this->assertArrayNotHasKey('stop', $response);
    }

    public function test_ticket_in_sender_mailbox_is_found()
    {
        // Import was enabled before
        $sender = $this->createMailbox('sender@example.com', false);
        $conversationId = $this->import($sender);

        $response = $this->request($sender);
        $this->assertTrue($response['found']);
        $this->assertStringContainsString('chat-id-mc' . $conversationId . '"', $response['conversation']);
    }

    public function test_ticket_in_other_mailbox_requires_permission()
    {
        $sender = $this->createMailbox('sender@example.com', true);
        $conversationId = $this->import($this->createMailbox('recipient@example.com', true));

        $response = $this->request($sender, 1);
        $this->assertTrue($response['found']);
        $this->assertStringContainsString('chat-id-mc' . $conversationId . '"', $response['conversation']);

        // Operator without departments
        $user = new \erLhcoreClassModelUser();
        $user->username = $user->email = 'ticket-by-message-id@example.com';
        $user->all_departments = 0;
        $user->saveThis();
        $this->userId = (int)$user->id;

        $response = $this->request($sender, $this->userId);
        $this->assertFalse($response['found']);
        $this->assertTrue($response['stop']);
        $this->assertStringContainsString('permission', $response['progress']);
        $this->assertStringNotContainsString((string)$conversationId, $response['progress']);
    }
}
