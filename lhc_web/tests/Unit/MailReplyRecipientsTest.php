<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Operator without a permission to change recipients can reply only to the recipients of the original mail.
 */
class MailReplyRecipientsTest extends LegacyTestCase
{
    private const USER_ID = 2000000201;
    private const FILE_ID = 2000000211;

    private $globals = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Translations are loaded from the site directory
        $sys = \erLhcoreClassSystem::instance();
        if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
            $sys->SiteDir = self::$legacyBasePath . '/';
        }

        // Recipients are added before attachments. This file does not exist, so mail is never sent.
        $file = new \erLhcoreClassModelChatFile();
        $file->id = self::FILE_ID;
        $file->chat_id = 0;
        $file->file_path = 'var/';
        $file->name = 'missing-attachment.png';
        $this->setGlobal('erLhcoreClassModelChatFile' . self::FILE_ID, $file);
        $this->setGlobal('lhCacheUserDepartaments_' . self::USER_ID . '_0', [1]);
    }

    protected function tearDown(): void
    {
        foreach ($this->globals as $key => $value) {
            if ($value === null) {
                unset($GLOBALS[$key]);
            } else {
                $GLOBALS[$key] = $value;
            }
        }
        \Mockery::close();
        parent::tearDown();
    }

    private function setGlobal($key, $value): void
    {
        if (!array_key_exists($key, $this->globals)) {
            $this->globals[$key] = $GLOBALS[$key] ?? null;
        }
        $GLOBALS[$key] = $value;
    }

    private function sendReply(array $permissions, array $recipients, array $original = [], $mode = 'reply'): string
    {
        $permissions[] = 'allow_attach_files';
        $user = $this->createMockUser(self::USER_ID, ['all_departments' => 0, 'cache_version' => 0]);
        $user->cache_version = 0;
        $user->shouldReceive('hasAccessTo')->andReturnUsing(fn($module, $function) => $module === 'lhmailconv' && in_array($function, $permissions, true));
        $this->setGlobal('LhUserInstance', $user);

        $mailbox = new \erLhcoreClassModelMailconvMailbox();
        $mailbox->mail = 'support@example.com';
        $conversation = new \erLhcoreClassModelMailconvConversation();
        $conversation->mailbox = $mailbox;

        $mail = new \erLhcoreClassModelMailconvMessage();
        $mail->conversation = $conversation;
        $mail->reply_to_data = json_encode(['customer@example.org' => 'Customer']);
        foreach ($original as $type => $emails) {
            $mail->{$type . '_data'} = json_encode(array_fill_keys($emails, ''));
        }

        $response = null;
        \erLhcoreClassMailconvValidator::sendReply([
            'content' => '<p>Reply</p>',
            'mode' => $mode,
            'recipients' => $recipients + ['reply' => [['email' => 'customer@example.org']]],
            'attatchements' => [['id' => self::FILE_ID]],
        ], $response, $mail, self::USER_ID);

        $this->assertFalse($response['send']);

        return implode(' ', $response['errors']);
    }

    public static function types(): array
    {
        return ['cc' => ['cc'], 'bcc' => ['bcc']];
    }

    /**
     * Mailer refuses an invalid address as soon as it's added, so the error shows was the recipient used.
     */
    #[DataProvider('types')]
    public function test_only_original_recipients_are_used_without_permission($type)
    {
        $missingPermission = [[], ['manage_reply_recipients'], ['mail_see_unhidden_email']];

        foreach ($missingPermission as $permissions) {
            $added = [$type => [['email' => 'added-address']]];
            $this->assertStringContainsString('missing-attachment.png', $this->sendReply($permissions, $added), 'new recipient is ignored');
            $this->assertStringContainsString('missing-attachment.png', $this->sendReply($permissions, $added, [], 'forward'), 'forward without a permission is a reply');

            $original = [$type => ['original-address']];
            $this->assertStringContainsString('original-address', $this->sendReply($permissions, [$type => [['email' => 'Original-Address']]], $original), 'original recipient is kept');
            $this->assertStringContainsString('missing-attachment.png', $this->sendReply($permissions, [$type => []], $original), 'removed recipient is not added back');
        }

        foreach (['text', [null], ['text'], [['email' => ['a']]], [[]]] as $invalid) {
            $this->assertStringContainsString('missing-attachment.png', $this->sendReply([], [$type => $invalid]), json_encode($invalid));
        }
    }

    #[DataProvider('types')]
    public function test_recipients_can_be_changed_with_permission($type)
    {
        $permissions = ['manage_reply_recipients', 'mail_see_unhidden_email'];

        $this->assertStringContainsString('missing-attachment.png', $this->sendReply($permissions, [$type => [['email' => 'new@example.org']]]));
        $this->assertStringContainsString('Invalid e-mail recipient', $this->sendReply($permissions, [$type => [['email' => 'added-address']]]), 'new recipient is used');
    }
}
