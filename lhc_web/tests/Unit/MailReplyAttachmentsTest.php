<?php

namespace Tests\Unit;

/**
 * File ids of reply attachments come from the request, so access to every file has to be checked on sending.
 */
class MailReplyAttachmentsTest extends LegacyTestCase
{
    private const USER_ID = 2000000001;
    private const OWN_DEP = 2000000001;
    private const FOREIGN_DEP = 2000000002;

    private const FILE_OWN = 2000000011;
    private const FILE_FOREIGN = 2000000012;
    private const FILE_UPLOADED = 2000000013;
    private const FILE_MISSING = 2000000014;

    private $globals = [];
    private $previousUser = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Translations are loaded from the site directory
        $sys = \erLhcoreClassSystem::instance();
        if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
            $sys->SiteDir = self::$legacyBasePath . '/';
        }

        // Records are never saved, only put in the `fetch` cache
        foreach ([self::OWN_DEP, self::FOREIGN_DEP] as $depId) {
            $chat = new \erLhcoreClassModelChat();
            $chat->id = $depId;
            $chat->dep_id = $depId;
            $chat->user_id = 0;
            $chat->status = \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT;
            $this->setGlobal('erLhcoreClassModelChat' . $depId, $chat);
        }

        foreach ([self::FILE_OWN => self::OWN_DEP, self::FILE_FOREIGN => self::FOREIGN_DEP, self::FILE_UPLOADED => 0] as $id => $chatId) {
            $file = new \erLhcoreClassModelChatFile();
            $file->id = $id;
            $file->chat_id = $chatId;
            $file->user_id = 0;
            $this->setGlobal('erLhcoreClassModelChatFile' . $id, $file);
        }

        $this->setGlobal('erLhcoreClassModelChatFile' . self::FILE_MISSING, false);
        $this->setGlobal('lhCacheUserDepartaments_' . self::USER_ID . '_0', [self::OWN_DEP]);

        $this->previousUser = $GLOBALS['LhUserInstance'] ?? null;
    }

    protected function tearDown(): void
    {
        foreach ($this->globals as $key) {
            unset($GLOBALS[$key]);
        }
        $GLOBALS['LhUserInstance'] = $this->previousUser;
        \Mockery::close();
        parent::tearDown();
    }

    private function setGlobal($key, $value): void
    {
        $GLOBALS[$key] = $value;
        $this->globals[] = $key;
    }

    private function loginOperator(array $permissions = ['allow_attach_files', 'send_as_forward'])
    {
        $user = $this->createMockUser(self::USER_ID, ['all_departments' => 0, 'cache_version' => 0]);
        $user->cache_version = 0;
        $user->shouldReceive('hasAccessTo')->andReturnUsing(function ($module, $function) use ($permissions) {
            return $module === 'lhmailconv' && in_array($function, $permissions, true);
        });

        return $GLOBALS['LhUserInstance'] = $user;
    }

    private function attachments($attachments, $user, & $errors = [])
    {
        $errors = [];
        return array_map(function ($file) {
            return $file->id;
        }, \erLhcoreClassMailconvValidator::getReplyAttachments($attachments, $user, $errors));
    }

    private function sendReply($attachments): array
    {
        $response = null;
        \erLhcoreClassMailconvValidator::sendReply([
            'content' => '<p>Reply</p>',
            'mode' => 'forward',
            'recipients' => ['reply' => [['email' => 'recipient@example.org']]],
            'attatchements' => $attachments,
        ], $response, new \erLhcoreClassModelMailconvMessage(), self::USER_ID);

        return $response;
    }

    public function test_accessible_files_are_attached()
    {
        $user = $this->loginOperator();

        $this->assertSame([self::FILE_OWN, self::FILE_UPLOADED], $this->attachments([['id' => self::FILE_OWN], ['id' => (string)self::FILE_UPLOADED]], $user, $errors));
        $this->assertSame([], $errors);
    }

    public function test_reply_with_foreign_department_file_is_not_sent()
    {
        $this->loginOperator();

        $foreign = $this->sendReply([['id' => self::FILE_OWN], ['id' => self::FILE_FOREIGN]]);
        $this->assertFalse($foreign['send']);
        $this->assertSame(['general' => 'Attached file was not found or you do not have permission to access it!'], $foreign['errors']);

        // Response can't be used to find out does file exists
        $this->assertSame($foreign, $this->sendReply([['id' => self::FILE_MISSING]]));
    }

    public function test_invalid_attachments_are_refused()
    {
        $user = $this->loginOperator();

        foreach (['1', [self::FILE_OWN], [[]], [['id' => [self::FILE_OWN]]], [['id' => 'abc']], [['id' => -1]]] as $attachments) {
            $this->assertSame([], $this->attachments($attachments, $user, $errors));
            $this->assertArrayHasKey('general', $errors, json_encode($attachments));
        }
    }

    public function test_attach_permission_is_required()
    {
        $user = $this->loginOperator(['send_as_forward']);

        $response = $this->sendReply([['id' => self::FILE_OWN]]);
        $this->assertFalse($response['send']);
        $this->assertSame(['general' => 'You do not have permission to attach files!'], $response['errors']);

        // Reply without files does not require it
        $this->assertSame([], $this->attachments([], $user, $errors));
        $this->assertSame([], $errors);
    }
}
