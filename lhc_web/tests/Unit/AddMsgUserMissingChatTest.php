<?php

namespace Tests\Unit;

/**
 * Visitor message endpoints must not store a message for a chat which does not exist. A missing chat
 * was compared as `null == ""` with an empty hash, so a message could be stored under a future chat id
 * and was shown to the visitor who got that id later.
 */
class AddMsgUserMissingChatTest extends LegacyTestCase
{
    private $chat;
    private $missingChatId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Missing Chat Visitor';
        $this->chat->time = time();
        $this->chat->hash = 'missing-chat-hash';
        $this->chat->status = \erLhcoreClassModelChat::STATUS_PENDING_CHAT;
        $this->chat->saveThis();

        // Not used by any chat, the same as an id of a future chat
        $this->missingChatId = (int)$this->chat->id + 1000000;
        $this->assertFalse(\erLhcoreClassModelChat::fetch($this->missingChatId, false));
        $this->assertSame([], $this->messages($this->missingChatId));
    }

    protected function tearDown(): void
    {
        $db = \ezcDbInstance::get();
        $stmt = $db->prepare('DELETE FROM `lh_msg` WHERE `chat_id` IN (:id, :missing)');
        $stmt->execute([':id' => $this->chat->id, ':missing' => $this->missingChatId]);
        $stmt = $db->prepare('DELETE FROM `lh_chat` WHERE `id` = :id');
        $stmt->execute([':id' => $this->chat->id]);

        parent::tearDown();
    }

    private function messages($chatId)
    {
        $stmt = \ezcDbInstance::get()->prepare('SELECT `msg` FROM `lh_msg` WHERE `chat_id` = :id ORDER BY `id` ASC');
        $stmt->execute([':id' => $chatId]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * Modules end with `exit`
     */
    private function runModule(array $args)
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/fixtures/run_module.php') . ' ' . escapeshellarg(json_encode($args));
        exec($command . ' 2>&1', $output, $code);
        $output = implode("\n", $output);
        $this->assertSame(0, $code, $output);
        return $output;
    }

    private function publicEndpoint(array $post)
    {
        return $this->runModule(['module' => 'modules/lhrestapipublic/addmsguser.php', 'form_post' => $post]);
    }

    private function widgetEndpoint(array $payload)
    {
        return $this->runModule(['module' => 'modules/lhwidgetrestapi/addmsguser.php', 'body' => json_encode($payload)]);
    }

    public function test_public_endpoint_rejects_missing_chat()
    {
        foreach ([['hash' => ''], ['hash' => '0'], ['hash' => 'x'], []] as $hash) {
            $output = $this->publicEndpoint(['chat_id' => (string)$this->missingChatId, 'msg' => 'planted'] + $hash);
            $this->assertStringContainsString('"error":true', $output, $output);
            $this->assertSame([], $this->messages($this->missingChatId), 'Message stored for a missing chat, hash: ' . json_encode($hash));
        }
    }

    public function test_public_endpoint_requires_hash_of_existing_chat()
    {
        foreach (['', 'x'] as $hash) {
            $output = $this->publicEndpoint(['chat_id' => (string)$this->chat->id, 'msg' => 'foreign', 'hash' => $hash]);
            $this->assertStringContainsString('"error":true', $output, $output);
        }
        $this->assertSame([], $this->messages($this->chat->id));

        $output = $this->publicEndpoint(['chat_id' => (string)$this->chat->id, 'msg' => 'own', 'hash' => $this->chat->hash]);
        $this->assertStringContainsString('"error":false', $output, $output);
        $this->assertSame(['own'], $this->messages($this->chat->id));
    }

    public function test_widget_endpoint_rejects_missing_chat()
    {
        foreach ([null, '', 'x'] as $hash) {
            $output = $this->widgetEndpoint(['id' => $this->missingChatId, 'hash' => $hash, 'msg' => 'planted']);
            $this->assertStringContainsString('"error":true', $output, $output);
            $this->assertSame([], $this->messages($this->missingChatId), 'Message stored for a missing chat, hash: ' . json_encode($hash));
        }
    }

    public function test_widget_endpoint_stores_message_for_the_verified_chat()
    {
        $output = $this->widgetEndpoint(['id' => $this->chat->id, 'hash' => $this->chat->hash, 'msg' => 'own']);
        $this->assertStringNotContainsString('"error"', $output, $output);
        $this->assertSame(['own'], $this->messages($this->chat->id));
    }
}
