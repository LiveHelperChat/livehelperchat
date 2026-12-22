<?php

namespace Tests\Unit;

/**
 * Chat removal must not leave messages without a chat. A message stored while the chat was being
 * removed survived it and was shown to the next visitor who got the same chat id.
 */
class ChatRemoveLockTest extends LegacyTestCase
{
    private $chat;
    private $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Remove Lock Visitor';
        $this->chat->time = time();
        $this->chat->hash = 'remove-lock-hash';
        $this->chat->saveThis();

        $msg = new \erLhcoreClassModelmsg();
        $msg->chat_id = $this->chat->id;
        $msg->user_id = 0;
        $msg->msg = 'Existing message';
        $msg->time = time();
        $msg->saveThis();

        // A file of the chat, its removal fires `file.remove_file` in the middle of chat removal
        $dir = 'var/storage/chatremovelocktest/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $file = new \erLhcoreClassModelChatFile();
        $file->chat_id = $this->chat->id;
        $file->name = bin2hex(random_bytes(8)) . '.txt';
        $file->upload_name = 'remove-lock.txt';
        $file->file_path = $dir;
        $file->extension = 'txt';
        $file->type = 'text/plain';
        $file->size = 4;
        $file->date = time();
        file_put_contents($file->file_path_server, 'test');
        $file->saveThis();
        $this->files[] = $file;
    }

    protected function tearDown(): void
    {
        $db = \ezcDbInstance::get();
        $stmt = $db->prepare('DELETE FROM `lh_msg` WHERE `chat_id` = :id');
        $stmt->execute([':id' => $this->chat->id]);
        $stmt = $db->prepare('DELETE FROM `lh_chat` WHERE `id` = :id');
        $stmt->execute([':id' => $this->chat->id]);

        parent::tearDown();
    }

    private function secondConnection()
    {
        $cfg = \erConfigClassLhConfig::getInstance();
        $port = (int)$cfg->getSetting('db', 'port', false);
        $dsn = 'mysql:host=' . $cfg->getSetting('db', 'host') . ';dbname=' . $cfg->getSetting('db', 'database') . ($port > 0 ? ';port=' . $port : '') . ';charset=utf8mb4';
        $pdo = new \PDO($dsn, $cfg->getSetting('db', 'user'), $cfg->getSetting('db', 'password'), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
        return $pdo;
    }

    public function test_chat_row_is_locked_and_late_messages_are_removed()
    {
        $chatId = (int)$this->chat->id;
        $other = $this->secondConnection();
        $lockedDuringRemove = null;
        $active = true;

        $dispatcher = \erLhcoreClassChatEventDispatcher::getInstance();
        $dispatcher->listen('file.remove_file', function () use ($other, $chatId, &$lockedDuringRemove, &$active) {
            if ($active === false) {
                return;
            }
            $active = false;

            // What `addmsguser` does: lock chat row before storing a message
            $other->beginTransaction();
            try {
                $stmt = $other->prepare('SELECT `id` FROM `lh_chat` WHERE `id` = :id FOR UPDATE');
                $stmt->execute([':id' => $chatId]);
                $lockedDuringRemove = false;
            } catch (\PDOException $e) {
                $lockedDuringRemove = true; // Lock wait timeout
            }
            $other->rollBack();

            // A path which stores a message without locking the chat row
            // Index gap locks held by the remover may block the insert (lock wait timeout), which is also fine
            try {
                $stmt = $other->prepare('INSERT INTO `lh_msg` (`chat_id`, `user_id`, `msg`, `time`, `meta_msg`, `name_support`) VALUES (:id, 0, \'late message\', :time, \'\', \'\')');
                $stmt->execute([':id' => $chatId, ':time' => time()]);
            } catch (\PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) !== 1205) {
                    throw $e;
                }
            }
        });

        try {
            $this->chat->removeThis();
        } finally {
            $active = false; // Dispatcher listeners cannot be removed
        }

        $this->assertTrue($lockedDuringRemove, 'Chat row must be locked while chat is removed');

        $stmt = \ezcDbInstance::get()->prepare('SELECT COUNT(*) FROM `lh_msg` WHERE `chat_id` = :id');
        $stmt->execute([':id' => $chatId]);
        $this->assertSame(0, (int)$stmt->fetchColumn(), 'No message may outlive its chat');

        $this->assertFalse(\erLhcoreClassModelChat::fetch($chatId, false));
    }

    public function test_remove_inside_outer_transaction()
    {
        $db = \ezcDbInstance::get();
        $db->beginTransaction();
        $this->chat->removeThis();
        $db->commit();

        $stmt = $db->prepare('SELECT COUNT(*) FROM `lh_msg` WHERE `chat_id` = :id');
        $stmt->execute([':id' => $this->chat->id]);
        $this->assertSame(0, (int)$stmt->fetchColumn());
        $this->assertFalse(\erLhcoreClassModelChat::fetch($this->chat->id, false));
    }
}
