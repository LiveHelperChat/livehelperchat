<?php

namespace Tests\Unit;

/**
 * Survey endpoints are called by the visitor. They must lock the chat row and must not write a
 * stale chat copy back over a concurrent close/accept/transfer.
 */
class SurveyChatLockTest extends LegacyTestCase
{
    private $chat;
    private $survey;

    protected function setUp(): void
    {
        parent::setUp();

        // Modules render templates
        $sys = \erLhcoreClassSystem::instance();
        if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
            $sys->SiteDir = dirname(__DIR__, 2) . '/';
        }
        if (empty($sys->ThemeSite)) {
            \erLhcoreClassSystem::setSiteAccess(\erConfigClassLhConfig::getInstance()->getSetting('site', 'default_site_access'));
        }
        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = $_SERVER['HTTP_USER_AGENT'] ?? 'PHPUnit';

        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Survey Visitor';
        $this->chat->time = time();
        $this->chat->hash = 'survey-lock-hash';
        $this->chat->status = \erLhcoreClassModelChat::STATUS_CLOSED_CHAT;
        $this->chat->status_sub = \erLhcoreClassModelChat::STATUS_SUB_SURVEY_SHOW;
        $this->chat->user_id = 7;
        $this->chat->saveThis();

        $this->survey = new \erLhAbstractModelSurvey();
        $this->survey->name = 'Lock test survey';
        foreach ($this->survey->getState() as $attr => $value) {
            if ($value === null && $attr !== 'id') {
                $this->survey->{$attr} = preg_match('/(_pos|_enabled|_req|^max_stars_\d|_at|_id)$/', $attr) ? 0 : '';
            }
        }
        // One optional question, survey form can't be empty
        $this->survey->question_plain_1 = 'Comment';
        $this->survey->question_plain_1_enabled = 1;
        $this->survey->question_plain_1_req = 0;
        $this->survey->saveThis();
    }

    protected function tearDown(): void
    {
        $db = \ezcDbInstance::get();
        foreach (['lh_abstract_survey_item', 'lh_msg'] as $table) {
            $stmt = $db->prepare('DELETE FROM `' . $table . '` WHERE `chat_id` = :id');
            $stmt->execute([':id' => $this->chat->id]);
        }
        $stmt = $db->prepare('DELETE FROM `lh_chat` WHERE `id` = :id');
        $stmt->execute([':id' => $this->chat->id]);
        $this->survey->removeThis();
        unset($GLOBALS['erLhcoreClassModelChat' . $this->chat->id]);
        $_POST = [];

        parent::tearDown();
    }

    /**
     * Copy of the chat as a request loaded it before a concurrent change. `fetch` returns it from cache.
     */
    private function cacheStaleChat()
    {
        $stale = \erLhcoreClassModelChat::fetch($this->chat->id, false);
        $stale->status = \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT;
        $stale->user_id = 0;
        $GLOBALS['erLhcoreClassModelChat' . $this->chat->id] = $stale;
    }

    private function runModule($file, array $params)
    {
        $Params = $params;
        $Result = [];
        ob_start();
        try {
            include dirname(__DIR__, 2) . '/' . $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return ob_get_clean();
    }

    /**
     * For modules which end with `exit`
     */
    private function runModuleInProcess($file, array $params, array $staleAttributes)
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/fixtures/run_module.php') . ' ' . escapeshellarg(json_encode([
            'module' => $file,
            'params' => $params,
            'stale_chat' => ['id' => (int)$this->chat->id, 'attributes' => $staleAttributes],
        ]));

        exec($command . ' 2>&1', $output, $code);

        $this->assertSame(0, $code, implode("\n", $output));

        return implode("\n", $output);
    }

    private function freshChat()
    {
        return \erLhcoreClassModelChat::fetch($this->chat->id, false);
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

    public function test_fill_survey_locks_chat_and_keeps_concurrent_changes()
    {
        $this->cacheStaleChat();

        $other = $this->secondConnection();
        $chatId = (int)$this->chat->id;
        $lockedWhileStoring = null;
        $active = true;

        \erLhcoreClassChatEventDispatcher::getInstance()->listen('survey.filled', function () use ($other, $chatId, &$lockedWhileStoring, &$active) {
            if ($active === false) {
                return;
            }
            $active = false;
            $other->beginTransaction();
            try {
                $stmt = $other->prepare('SELECT `id` FROM `lh_chat` WHERE `id` = :id FOR UPDATE');
                $stmt->execute([':id' => $chatId]);
                $lockedWhileStoring = false;
            } catch (\PDOException $e) {
                $lockedWhileStoring = true;
            }
            $other->rollBack();
        });

        $_POST = ['Vote' => 1];

        try {
            $this->runModule('modules/lhsurvey/fillwidget.php', ['user_parameters_unordered' => [
                'mode' => '', 'chatid' => $chatId, 'hash' => 'survey-lock-hash', 'survey' => $this->survey->id,
            ]]);
        } finally {
            $active = false;
        }

        $this->assertTrue($lockedWhileStoring, 'Chat row must be locked while survey is stored');

        $chat = $this->freshChat();
        $this->assertSame(\erLhcoreClassModelChat::STATUS_CLOSED_CHAT, (int)$chat->status, 'Stale status must not be written back');
        $this->assertSame(7, (int)$chat->user_id, 'Stale owner must not be written back');
        $this->assertSame(\erLhcoreClassModelChat::STATUS_SUB_SURVEY_COLLECTED, (int)$chat->status_sub);

        $this->assertSame(1, \erLhAbstractModelSurveyItem::getCount(['filter' => ['chat_id' => $chatId]]));
    }

    public function test_back_to_chat_keeps_concurrent_changes()
    {
        $output = $this->runModuleInProcess('modules/lhsurvey/backtochat.php', ['user_parameters' => [
            'chat_id' => $this->chat->id, 'hash' => 'survey-lock-hash', 'survey' => $this->survey->id,
        ]], ['status' => \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT, 'user_id' => 0]);

        $this->assertStringContainsString('"result":true', $output);

        $chat = $this->freshChat();
        $this->assertSame(\erLhcoreClassModelChat::STATUS_CLOSED_CHAT, (int)$chat->status, 'Stale status must not be written back');
        $this->assertSame(7, (int)$chat->user_id, 'Stale owner must not be written back');
        $this->assertSame(1, (int)$chat->has_unread_messages);
        $this->assertGreaterThan(0, (int)$chat->last_msg_id);
    }
}
