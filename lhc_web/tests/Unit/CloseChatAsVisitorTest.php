<?php

namespace Tests\Unit;

/**
 * Chat was loaded without a lock and every column was saved, so a change made at the same moment was lost.
 */
class CloseChatAsVisitorTest extends LegacyTestCase
{
    private $chat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Closing Visitor';
        $this->chat->time = time();
        $this->chat->hash = 'close-chat-hash';
        $this->chat->status = \erLhcoreClassModelChat::STATUS_PENDING_CHAT;
        $this->chat->saveThis();
    }

    protected function tearDown(): void
    {
        $db = \ezcDbInstance::get();
        $db->prepare('DELETE FROM `lh_msg` WHERE `chat_id` = :id')->execute([':id' => $this->chat->id]);
        $db->prepare('DELETE FROM `lh_chat` WHERE `id` = :id')->execute([':id' => $this->chat->id]);

        parent::tearDown();
    }

    private function command(array $get)
    {
        $args = ['module' => 'modules/lhrestapipublic/closechatasvisitor.php', 'get' => $get + ['vid' => '', 'chat_id' => $this->chat->id, 'hash' => $this->chat->hash]];
        return [PHP_BINARY, dirname(__DIR__) . '/fixtures/run_module.php', json_encode($args)];
    }

    private function close(array $get = [])
    {
        exec(implode(' ', array_map('escapeshellarg', $this->command($get))) . ' 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
        return implode("\n", $output);
    }

    private function row()
    {
        $stmt = \ezcDbInstance::get()->prepare('SELECT * FROM `lh_chat` WHERE `id` = :id');
        $stmt->execute([':id' => $this->chat->id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }

    public function test_chat_is_closed_by_visitor(): void
    {
        $this->assertStringContainsString('"error":false', $this->close(['eclose' => '1']));

        $row = $this->row();
        $this->assertSame(\erLhcoreClassModelChat::USER_STATUS_CLOSED_CHAT, (int)$row['user_status']);
        $this->assertSame(\erLhcoreClassModelChat::STATUS_SUB_USER_CLOSED_CHAT, (int)$row['status_sub']);
        $this->assertGreaterThan(0, (int)$row['last_msg_id']);
        $this->assertGreaterThan(0, (int)$row['user_closed_ts']);
        $this->assertNotSame('', $row['user_typing_txt']);
    }

    public function test_invalid_hash_and_missing_chat_change_nothing(): void
    {
        $before = $this->row();
        $this->close(['hash' => 'x']);
        $this->assertSame($before, $this->row());

        $this->assertStringContainsString('"error":true', $this->close(['chat_id' => $this->chat->id + 1000000]));
    }

    public function test_concurrent_change_is_not_overwritten(): void
    {
        $db = \ezcDbInstance::get();
        $db->beginTransaction();
        $db->prepare('UPDATE `lh_chat` SET `status` = 1, `user_id` = 77, `last_msg_id` = 5000 WHERE `id` = :id')->execute([':id' => $this->chat->id]);

        // Operator accepts the chat while visitor request is waiting
        $process = proc_open($this->command([]), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        sleep(2);
        $running = proc_get_status($process)['running'];
        $db->commit();

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($process);

        $this->assertTrue($running, 'Request has to wait for the lock. ' . $output);

        $row = $this->row();
        $this->assertSame(\erLhcoreClassModelChat::USER_STATUS_CLOSED_CHAT, (int)$row['user_status'], $output);
        $this->assertSame([1, 77, 5000], [(int)$row['status'], (int)$row['user_id'], (int)$row['last_msg_id']]);
    }
}
