<?php

namespace Tests\Unit;

use LiveHelperChat\mailConv\helpers\MergeHelper;
use LiveHelperChat\mailConv\workers\SentCopyWorker;
use LiveHelperChat\Models\mailConv\SentCopy;

/**
 * `pending_import` means that operator reply was sent, but was not imported back from the send folder yet.
 */
class MailPendingImportTest extends LegacyTestCase
{
    private const SEND_FOLDER = '{imap.example.com:993/imap/ssl}Sent';

    private $mailbox;
    private $conversations = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailbox = $this->createMailbox();
    }

    protected function tearDown(): void
    {
        $db = \ezcDbInstance::get();
        foreach ($this->conversations as $id) {
            $db->query('DELETE FROM `lhc_mailconv_msg` WHERE `conversation_id` = ' . (int)$id);
            $db->query('DELETE FROM `lhc_mailconv_msg_internal` WHERE `chat_id` = ' . (int)$id);
            $db->query('DELETE FROM `lhc_mailconv_conversation` WHERE `id` = ' . (int)$id);
        }
        $db->query('DELETE FROM `lhc_mailconv_sent_copy` WHERE `mailbox_id` IN (999999,' . (int)$this->mailbox->id . ')');
        $db->query('DELETE FROM `lhc_mailconv_mailbox` WHERE `id` = ' . (int)$this->mailbox->id);
        parent::tearDown();
    }

    private function createMailbox(array $folder = []): \erLhcoreClassModelMailconvMailbox
    {
        $mailbox = new \erLhcoreClassModelMailconvMailbox();
        $mailbox->mail = 'support@example.com';
        $mailbox->active = 0;
        $mailbox->mailbox_sync = json_encode([
            ['path' => '{imap.example.com:993/imap/ssl}INBOX', 'sync' => true, 'send_folder' => false],
            array_merge(['path' => self::SEND_FOLDER, 'sync' => true, 'send_folder' => true], $folder)
        ]);
        $mailbox->saveThis();
        return $mailbox;
    }

    /**
     * MySQL can end transaction itself (deadlock, lost connection). In that case mailbox can't be locked and
     * rollback throws an exception also. Sync has to be skipped, next one will try again.
     */
    public function testSyncIsSkippedIfMailboxLockAndRollbackFails(): void
    {
        $db = \ezcDbInstance::get();

        $mailbox = new class extends \erLhcoreClassModelMailconvMailbox {
            public $rolledBack = false;

            public function __get($var)
            {
                if ($var === 'id') {
                    // Id is read just before locking. Transaction is ended without PDO wrapper knowing it.
                    if (\ezcDbInstance::get()->inTransaction()) {
                        \ezcDbInstance::get()->query('ROLLBACK');
                        $this->rolledBack = true;
                    }
                    return 999999999;
                }
                return parent::__get($var);
            }
        };
        unset($mailbox->id);
        $mailbox->active = 1;
        $mailbox->mailbox_sync = json_encode([['path' => self::SEND_FOLDER, 'sync' => true, 'send_folder' => true]]);

        try {
            \erLhcoreClassMailconvParser::syncMailbox($mailbox);
        } finally {
            // Failed rollback leaves nesting level untouched
            $level = new \ReflectionProperty(\ezcDbHandler::class, 'transactionNestingLevel');
            $level->setValue($db, 0);
        }

        $this->assertTrue($mailbox->rolledBack);
        $this->assertFalse($db->inTransaction());
    }

    private function createConversation(int $pendingImport, int $udate = 1000): \erLhcoreClassModelMailconvConversation
    {
        $conversation = new \erLhcoreClassModelMailconvConversation();
        $conversation->dep_id = 1;
        $conversation->mailbox_id = $this->mailbox->id;
        $conversation->from_address = 'customer@example.org';
        $conversation->subject = 'Pending import';
        $conversation->udate = $udate;
        $conversation->pending_import = $pendingImport;
        $conversation->saveThis();
        $this->conversations[] = $conversation->id;
        return $conversation;
    }

    private function createMessage($conversationId, array $attributes = []): \erLhcoreClassModelMailconvMessage
    {
        $message = new \erLhcoreClassModelMailconvMessage();
        $message->conversation_id = $conversationId;
        $message->mailbox_id = $this->mailbox->id;
        $message->dep_id = 1;
        $message->message_id = '<' . bin2hex(random_bytes(8)) . '@example.com>';
        $message->subject = 'Pending import';
        $message->udate = 1000;
        $message->ctime = 1000;
        foreach ($attributes as $attribute => $value) {
            $message->{$attribute} = $value;
        }
        $message->saveThis();
        return $message;
    }

    private function pendingImport($id): int
    {
        return (int)\ezcDbInstance::get()->query('SELECT `pending_import` FROM `lhc_mailconv_conversation` WHERE `id` = ' . (int)$id)->fetchColumn();
    }

    public function test_only_operator_reply_resets_the_flag()
    {
        $internal = \erLhcoreClassModelMailconvMessage::RESPONSE_INTERNAL;
        $cases = [
            'customer mail' => [['mb_folder' => 'INBOX'], 1],
            'operator reply' => [['response_type' => $internal], 0],
            'operator reply sent from other address' => [['mb_folder' => self::SEND_FOLDER], 0],
            'automatic reply' => [['response_type' => $internal, 'auto_submitted' => \erLhcoreClassModelMailconvMessage::AUTO_SUBMITTED_REPLIED], 1],
        ];

        foreach ($cases as $name => [$attributes, $expected]) {
            $conversation = $this->createConversation(1);
            \erLhcoreClassMailconvParser::resetPendingImport($conversation, $this->createMessage($conversation->id, $attributes), $this->mailbox);
            $this->assertSame($expected, $this->pendingImport($conversation->id), $name);
        }
    }

    public function test_reply_attached_later_resets_the_flag_even_if_it_is_older()
    {
        $conversation = $this->createConversation(1, 5000);
        $customer = $this->createMessage($conversation->id, ['udate' => 5000]);
        $reply = $this->createMessage(0, [
            'udate' => 4000,
            'in_reply_to' => $customer->message_id,
            'response_type' => \erLhcoreClassModelMailconvMessage::RESPONSE_INTERNAL
        ]);

        \erLhcoreClassMailconvParser::setConversation($reply);

        $this->assertEquals($conversation->id, $reply->conversation_id);
        $this->assertSame(0, $this->pendingImport($conversation->id));
    }

    public function test_outdated_conversation_does_not_overwrite_the_flag()
    {
        $conversation = $this->createConversation(1);
        $this->createMessage($conversation->id);

        // Reply was imported by other process
        \ezcDbInstance::get()->query('UPDATE `lhc_mailconv_conversation` SET `pending_import` = 0 WHERE `id` = ' . (int)$conversation->id);
        \erLhcoreClassMailconvWorkflow::closeConversation(['conv' => &$conversation]);

        $this->assertSame(0, $this->pendingImport($conversation->id));
        $this->assertEquals(2, \erLhcoreClassModelMailconvConversation::fetch($conversation->id, false)->status);

        // Operator has sent a reply while customer mail was being imported
        $conversation = $this->createConversation(0);
        $message = $this->createMessage($conversation->id, ['udate' => 2000]);
        \ezcDbInstance::get()->query('UPDATE `lhc_mailconv_conversation` SET `pending_import` = 1 WHERE `id` = ' . (int)$conversation->id);
        \erLhcoreClassMailconvParser::setLastConversationByMessage($conversation, $message);

        $this->assertSame(1, $this->pendingImport($conversation->id));
    }

    public function test_merge_and_unmerge_move_the_flag()
    {
        $target = $this->createConversation(0);
        $source = $this->createConversation(1);
        $this->createMessage($target->id);
        $replied = $this->createMessage($source->id, ['response_type' => \erLhcoreClassModelMailconvMessage::RESPONSE_NORMAL, 'lr_time' => 3000]);

        MergeHelper::merge($target, [$source->id => $source]);
        $this->assertSame(1, $this->pendingImport($target->id));

        // Operator has replied to the message which is moved out
        MergeHelper::unMerge(\erLhcoreClassModelMailconvMessage::fetch($replied->id, false));
        $this->assertSame(1, $this->pendingImport($source->id));
        $this->assertSame(0, $this->pendingImport($target->id));
    }

    public function test_unmerge_keeps_the_flag_if_reply_belongs_to_the_remaining_conversation()
    {
        $normal = \erLhcoreClassModelMailconvMessage::RESPONSE_NORMAL;
        $target = $this->createConversation(1);
        $source = $this->createConversation(0);
        $this->createMessage($target->id, ['response_type' => $normal, 'lr_time' => 4000]);
        $moved = $this->createMessage($source->id, ['response_type' => $normal, 'lr_time' => 3000]);

        MergeHelper::merge($target, [$source->id => $source]);
        MergeHelper::unMerge(\erLhcoreClassModelMailconvMessage::fetch($moved->id, false));

        $this->assertSame(0, $this->pendingImport($source->id));
        $this->assertSame(1, $this->pendingImport($target->id));
    }

    public function test_send_folder_has_to_be_synced()
    {
        $this->assertTrue(\erLhcoreClassMailconvValidator::isSendFolderSynced($this->mailbox));

        $mailbox = new \erLhcoreClassModelMailconvMailbox();
        $mailbox->mailbox_sync = json_encode([['path' => self::SEND_FOLDER, 'sync' => false, 'send_folder' => true]]);
        $this->assertFalse(\erLhcoreClassMailconvValidator::isSendFolderSynced($mailbox));
        $this->assertFalse(\erLhcoreClassMailconvValidator::isSendFolderSynced(new \erLhcoreClassModelMailconvMailbox()));
    }

    public function test_worker_retries_stuck_copies_and_survives_errors()
    {
        // Folder is requested from a mailbox without valid OAuth settings, so an error is thrown
        $this->mailbox->auth_method = \erLhcoreClassModelMailconvMailbox::AUTH_OAUTH2;
        $this->mailbox->saveThis();

        $create = function ($mailboxId, $status, $utime) {
            $copy = new SentCopy();
            $copy->mailbox_id = $mailboxId;
            $copy->status = $status;
            $copy->utime = $utime;
            $copy->body = 'Subject: test';
            $copy->saveThis();
            return $copy->id;
        };

        $now = time();
        $throws = $create($this->mailbox->id, SentCopy::STATUS_PENDING, 0);
        $stuck = $create(999999, SentCopy::STATUS_IN_PROGRESS, $now - SentCopyWorker::STUCK_TIMEOUT - 10);
        $running = $create(999999, SentCopy::STATUS_IN_PROGRESS, $now - 10);

        (new SentCopyWorker())->perform();

        foreach ([$throws, $stuck] as $id) {
            $copy = SentCopy::fetch($id, false);
            $this->assertEquals(SentCopy::STATUS_PENDING, $copy->status);
            $this->assertGreaterThanOrEqual($now, $copy->utime);
        }

        $copy = SentCopy::fetch($running, false);
        $this->assertEquals(SentCopy::STATUS_IN_PROGRESS, $copy->status);
        $this->assertEquals($now - 10, $copy->utime);
    }
}
