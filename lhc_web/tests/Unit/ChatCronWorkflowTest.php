<?php

namespace Tests\Unit;

/**
 * Automatic closing selects up to 500 chats at once. A chat has to match the same conditions
 * when its turn comes, otherwise a chat of a visitor who is back was closed.
 */
class ChatCronWorkflowTest extends LegacyTestCase
{
    private const OPTIONS = ['autoclose_timeout', 'autoclose_timeout_pending', 'autoclose_timeout_active', 'autoclose_timeout_bot', 'autoclose_activity_timeout', 'autoclose_abandon_pending', 'run_unaswered_chat_workflow'];

    private $system;
    private $config = [];
    private $chats = [];
    private $onClose = null;
    private static $current = null;

    protected function setUp(): void
    {
        parent::setUp();

        $system = \erLhcoreClassSystem::instance();
        $this->system = [$system, $system->SiteDir];
        $system->SiteDir = dirname(__DIR__, 2) . '/';
        \erLhcoreClassSystem::setSiteAccess(\erConfigClassLhConfig::getInstance()->getSetting('site', 'default_site_access'));

        foreach (self::OPTIONS as $identifier) {
            $this->config[$identifier] = \erLhcoreClassModelChatConfig::fetch($identifier);
            $this->option($identifier, '0');
        }

        if (self::$current === null) {
            \erLhcoreClassChatEventDispatcher::getInstance()->listen('chat.auto_close', function ($params) {
                if (self::$current instanceof self && self::$current->onClose !== null) {
                    (self::$current->onClose)($params['chat']);
                }
            });
        }
        self::$current = $this;
    }

    protected function tearDown(): void
    {
        self::$current = false;
        $this->system[0]->SiteDir = $this->system[1];

        foreach ($this->config as $identifier => $config) {
            $GLOBALS['lhc_erLhcoreClassModelChatConfig' . $identifier] = $config;
        }

        foreach ($this->chats as $id) {
            \ezcDbInstance::get()->prepare('DELETE FROM `lh_msg` WHERE `chat_id` = :id')->execute([':id' => $id]);
            \ezcDbInstance::get()->prepare('DELETE FROM `lh_chat` WHERE `id` = :id')->execute([':id' => $id]);
        }

        parent::tearDown();
    }

    private function option($identifier, $value)
    {
        $GLOBALS['lhc_erLhcoreClassModelChatConfig' . $identifier] = (object)['current_value' => $value];
    }

    private function chat(array $attributes)
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->nick = 'Cron Visitor';
        $chat->hash = 'cron-hash';
        foreach ($attributes as $attribute => $value) {
            $chat->{$attribute} = $value;
        }
        $chat->saveThis();
        $this->chats[] = $chat->id;
        return $chat->id;
    }

    private function column($id, $column)
    {
        return (int)\ezcDbInstance::get()->query('SELECT `' . $column . '` FROM `lh_chat` WHERE `id` = ' . (int)$id)->fetchColumn();
    }

    public static function closeRules(): array
    {
        $old = time() - 7200;
        $pending = \erLhcoreClassModelChat::STATUS_PENDING_CHAT;
        $active = \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT;
        $bot = \erLhcoreClassModelChat::STATUS_BOT_CHAT;

        // option, value, chat, change made while the first chat is being closed
        return [
            'visitor wrote' => ['autoclose_timeout', '60', ['status' => $active, 'time' => $old, 'last_user_msg_time' => $old], ['last_user_msg_time' => time()]],
            'visitor wrote first message' => ['autoclose_timeout', '60', ['status' => $pending, 'time' => $old, 'last_user_msg_time' => 0], ['last_user_msg_time' => time()]],
            'pending accepted' => ['autoclose_timeout_pending', '60', ['status' => $pending, 'time' => $old], ['status' => $active]],
            'active changed to pending' => ['autoclose_timeout_active', '60', ['status' => $active, 'time' => $old], ['status' => $pending]],
            'visitor wrote to bot' => ['autoclose_timeout_bot', '60', ['status' => $bot, 'time' => $old, 'last_user_msg_time' => $old], ['last_user_msg_time' => time()]],
            'operator wrote' => ['autoclose_activity_timeout', '60', ['status' => $active, 'time' => $old, 'last_user_msg_time' => $old, 'last_op_msg_time' => $old], ['last_op_msg_time' => time()]],
            'visitor is back' => ['autoclose_abandon_pending', '60,60', ['status' => $pending, 'time' => $old, 'lsync' => $old], ['lsync' => time()]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('closeRules')]
    public function test_only_chats_which_still_match_are_closed(string $option, string $value, array $attributes, array $change): void
    {
        $ids = [$this->chat($attributes), $this->chat($attributes)];
        $this->option($option, $value);

        $changed = null;
        $this->onClose = function ($chat) use ($ids, $change, &$changed) {
            if ($changed === null && in_array($chat->id, $ids)) {
                $changed = $ids[0] == $chat->id ? $ids[1] : $ids[0];
                foreach ($change as $column => $columnValue) {
                    \ezcDbInstance::get()->query('UPDATE `lh_chat` SET `' . $column . '` = ' . (int)$columnValue . ' WHERE `id` = ' . (int)$changed);
                }
            }
        };

        \erLhcoreClassChatWorkflow::automaticChatClosing();

        $this->assertNotNull($changed, 'Chat which still matches has to be closed');
        $closed = $changed == $ids[0] ? $ids[1] : $ids[0];

        $this->assertSame(\erLhcoreClassModelChat::STATUS_CLOSED_CHAT, $this->column($closed, 'status'));
        $this->assertSame($change['status'] ?? $attributes['status'], $this->column($changed, 'status'));
    }

    public function test_unanswered_workflow_waits_for_the_configured_time(): void
    {
        $status = \erLhcoreClassModelChat::STATUS_PENDING_CHAT;
        $new = $this->chat(['status' => $status, 'time' => time() - 120]);
        $old = $this->chat(['status' => $status, 'time' => time() - 1200]);

        $this->option('run_unaswered_chat_workflow', 10);
        \erLhcoreClassChatWorkflow::mainUnansweredChatWorkflow();

        $this->assertSame(0, $this->column($new, 'na_cb_executed'));
        $this->assertSame(1, $this->column($old, 'na_cb_executed'));
    }
}
