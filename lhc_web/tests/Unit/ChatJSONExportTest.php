<?php

namespace Tests\Unit;

use LiveHelperChat\Helpers\Export\ChatJSON;

/**
 * Full JSON chat export: one record holds every row linked to the chat.
 */
class ChatJSONExportTest extends LegacyTestCase
{
    private $chat;
    private $onlineUser;
    private $files = [];
    private $otherChat;

    protected function setUp(): void
    {
        parent::setUp();

        $start = time() - 3600;

        $this->onlineUser = new \erLhcoreClassModelChatOnlineUser();
        $this->onlineUser->vid = bin2hex(random_bytes(16));
        $this->onlineUser->ip = '203.0.113.7';
        $this->onlineUser->current_page = 'https://example.com/checkout';
        $this->onlineUser->online_attr_system = json_encode(['lhc_ir' => 1]);
        $this->onlineUser->last_visit = $start;
        $this->onlineUser->first_visit = $start - 600;
        $this->onlineUser->saveThis();

        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Export Visitor';
        $this->chat->status = \erLhcoreClassModelChat::STATUS_CLOSED_CHAT;
        $this->chat->time = $start;
        $this->chat->pnd_time = $start;
        $this->chat->cls_time = $start + 600;
        $this->chat->hash = 'secret-chat-hash';
        $this->chat->ip = '203.0.113.7';
        $this->chat->online_user_id = $this->onlineUser->id;
        $this->chat->chat_variables = json_encode(['order_id' => '42']);
        $this->chat->saveThis();

        $this->otherChat = new \erLhcoreClassModelChat();
        $this->otherChat->nick = 'Other';
        $this->otherChat->time = $start;
        $this->otherChat->hash = 'other';
        $this->otherChat->saveThis();

        // Visitor uploaded file
        $uploaded = $this->createFile($this->chat->id, 'visitor-upload', 'txt', 'text/plain');
        // Operator persistent file only referenced from a message
        $persistent = $this->createFile(0, 'operator-file', 'txt', 'text/plain');
        // File of another chat referenced with a wrong hash must not leak
        $foreign = $this->createFile($this->otherChat->id, 'foreign', 'txt', 'text/plain');

        $this->addMessage(0, 'Hello, here is my file [file=' . $uploaded->id . '_' . $uploaded->security_hash . ']', $start + 10);
        $this->addMessage(5, 'Thanks [file=' . $persistent->id . '_' . $persistent->security_hash . '] [file=' . $foreign->id . '_' . md5('wrong') . ']', $start + 20);
        $this->addMessage(-2, 'Bot reply', $start + 30, json_encode(['content' => ['quick_replies' => []]]));

        $db = \ezcDbInstance::get();
        $footprints = [
            [$start - 3600, 'https://example.com/too-early'],
            [$start - 200, 'https://example.com/before'],
            [$start + 100, 'https://example.com/during'],
            [$start + 600 + 250, 'https://example.com/after'],
            [$start + 600 + 1000, 'https://example.com/too-late'],
        ];
        foreach ($footprints as $footprint) {
            $stmt = $db->prepare('INSERT INTO lh_chat_online_user_footprint (chat_id, online_user_id, page, vtime) VALUES (0, :ou, :page, :vtime)');
            $stmt->execute([':ou' => $this->onlineUser->id, ':page' => $footprint[1], ':vtime' => $footprint[0]]);
        }

        $stmt = $db->prepare('INSERT INTO lh_chat_action (chat_id, action, body, created_at) VALUES (:chat_id, \'transfer\', :body, :ctime)');
        $stmt->execute([':chat_id' => $this->chat->id, ':body' => json_encode(['to' => 5]), ':ctime' => $start + 5]);

        $stmt = $db->prepare('INSERT INTO lh_chat_voice_video (chat_id, user_id, op_status, vi_status, voice, video, screen_share, status, ctime, token) VALUES (:chat_id, 0, 0, 0, 1, 0, 0, 0, :ctime, \'call-secret\')');
        $stmt->execute([':chat_id' => $this->chat->id, ':ctime' => $start]);

        $stmt = $db->prepare('INSERT INTO lh_chat_accept (chat_id, hash, ctime, wused) VALUES (:chat_id, \'accept-secret\', :ctime, 0)');
        $stmt->execute([':chat_id' => $this->chat->id, ':ctime' => $start]);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            $file->removeThis();
        }

        $db = \ezcDbInstance::get();
        $stmt = $db->prepare('DELETE FROM lh_chat_online_user_footprint WHERE online_user_id = :ou');
        $stmt->execute([':ou' => $this->onlineUser->id]);

        $this->chat->removeThis();
        $this->otherChat->removeThis();
        $this->onlineUser->removeThis();

        parent::tearDown();
    }

    private function createFile($chatId, $content, $extension, $type)
    {
        $dir = 'var/storage/chatjsontest/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $file = new \erLhcoreClassModelChatFile();
        $file->chat_id = $chatId;
        $file->name = bin2hex(random_bytes(8)) . '.' . $extension;
        $file->upload_name = $content . '.' . $extension;
        $file->file_path = $dir;
        $file->extension = $extension;
        $file->type = $type;
        $file->size = strlen($content);
        $file->date = time();
        $file->user_id = 0;
        $file->persistent = $chatId == 0 ? 1 : 0;
        file_put_contents($file->file_path_server, $content);
        $file->saveThis();

        $this->files[] = $file;

        return $file;
    }

    private function addMessage($userId, $text, $time, $meta = '')
    {
        $msg = new \erLhcoreClassModelmsg();
        $msg->chat_id = $this->chat->id;
        $msg->user_id = $userId;
        $msg->msg = $text;
        $msg->time = $time;
        $msg->meta_msg = $meta;
        $msg->name_support = $userId > 0 ? 'Operator' : '';
        $msg->saveThis();
        return $msg;
    }

    public function test_record_contains_all_chat_data()
    {
        $record = ChatJSON::fromChatId($this->chat->id);

        $this->assertSame((int)$this->chat->id, $record['chat_id']);
        $this->assertSame('Export Visitor', $record['chat']['nick']);
        $this->assertSame(['order_id' => '42'], $record['chat']['chat_variables'], 'JSON columns are decoded');
        $this->assertSame('closed', $record['context']['status']);

        $this->assertSame((int)$this->onlineUser->id, (int)$record['online_user']['id']);
        $this->assertSame(['lhc_ir' => 1], $record['online_user']['online_attr_system']);

        $this->assertCount(3, $record['messages']);
        $this->assertSame(['visitor', 'operator', 'bot'], array_column($record['messages'], 'sender_type'));
        $this->assertSame(['content' => ['quick_replies' => []]], $record['messages'][2]['meta_msg']);

        $this->assertCount(1, $record['related']['lh_chat_action']);
        $this->assertSame(['to' => 5], $record['related']['lh_chat_action'][0]['body']);
        $this->assertCount(1, $record['related']['lh_chat_voice_video']);

        // Must be valid JSON on a single line
        $line = ChatJSON::encode($record);
        $this->assertStringNotContainsString("\n", $line);
        $this->assertSame($record['chat_id'], json_decode($line, true)['chat_id']);
    }

    public function test_files_are_embedded_as_base64()
    {
        $record = ChatJSON::fromChatId($this->chat->id);

        $files = [];
        foreach ($record['files'] as $file) {
            $files[$file['upload_name']] = $file;
        }

        $this->assertArrayHasKey('visitor-upload.txt', $files);
        $this->assertSame('visitor-upload', base64_decode($files['visitor-upload.txt']['content_base64']));
        $this->assertSame(hash('sha256', 'visitor-upload'), $files['visitor-upload.txt']['content_sha256']);
        $this->assertFalse($files['visitor-upload.txt']['referenced_only']);

        $this->assertArrayHasKey('operator-file.txt', $files, 'Files referenced from messages are included');
        $this->assertTrue($files['operator-file.txt']['referenced_only']);
        $this->assertSame('operator-file', base64_decode($files['operator-file.txt']['content_base64']));

        $this->assertArrayNotHasKey('foreign.txt', $files, 'Reference with invalid hash is ignored');
    }

    public function test_file_size_limit()
    {
        $record = ChatJSON::fromChatId($this->chat->id, ['max_file_size' => 5]);

        foreach ($record['files'] as $file) {
            $this->assertNull($file['content_base64']);
            $this->assertSame('size_limit_exceeded', $file['content_error']);
        }
    }

    public function test_footprint_window()
    {
        $record = ChatJSON::fromChatId($this->chat->id);

        $this->assertSame([
            'https://example.com/before',
            'https://example.com/during',
            'https://example.com/after',
        ], array_column($record['footprint']['pages'], 'url'));

        $this->assertSame(['before_chat', 'during_chat', 'after_chat'], array_column($record['footprint']['pages'], 'phase'));

        $record = ChatJSON::fromChatId($this->chat->id, ['footprint_before' => 7200, 'footprint_after' => 0]);
        $this->assertSame([
            'https://example.com/too-early',
            'https://example.com/before',
            'https://example.com/during',
        ], array_column($record['footprint']['pages'], 'url'));
    }

    public function test_secrets_are_not_exported()
    {
        $line = ChatJSON::encode(ChatJSON::fromChatId($this->chat->id));

        $this->assertStringNotContainsString('secret-chat-hash', $line);
        $this->assertStringNotContainsString('call-secret', $line);
        $this->assertStringNotContainsString('accept-secret', $line);
    }

    public function test_start_chat_settings_secrets_are_redacted()
    {
        $settings = ChatJSON::prepareStartChatSettings([
            'name_visible_in_popup' => true,
            'custom_fields_encryption' => 'secret-encryption-key',
            'custom_fields_require_auth_enc' => true,
            'extension_api_key' => 'secret-extension-key',
            'custom_fields' => json_encode([
                ['fieldname' => 'Order', 'fieldidentifier' => 'order_id', 'defaultvalue' => '42'],
                ['fieldname' => 'Hidden', 'fieldidentifier' => 'access_token', 'defaultvalue' => 'secret-default'],
            ]),
            'pre_conditions' => json_encode(['online' => [
                ['field' => '{args.token}', 'comparator' => 'eq', 'value' => 'secret-condition', 'logic' => 'and'],
                ['field' => 'vip', 'comparator' => 'eq', 'value' => '1', 'logic' => 'and'],
            ]]),
            'custom_fields_url' => '{secret-broken-json',
        ]);

        $this->assertStringNotContainsString('secret-', ChatJSON::encode($settings));
        $this->assertSame(ChatJSON::REDACTED, $settings['custom_fields_encryption']);
        $this->assertTrue($settings['name_visible_in_popup']);
        $this->assertTrue($settings['custom_fields_require_auth_enc']);
        $this->assertSame('42', $settings['custom_fields'][0]['defaultvalue']);
        $this->assertSame('1', $settings['pre_conditions']['online'][1]['value']);

        $this->assertSame('', ChatJSON::prepareStartChatSettings(['custom_fields_encryption' => ''])['custom_fields_encryption']);
    }

    public function test_configuration_record()
    {
        $variables = [];
        foreach ([0, 900001, 900002] as $depId) {
            $variable = new \erLhAbstractModelChatVariable();
            $variable->dep_id = $depId;
            $variable->var_name = 'Export variable';
            $variable->var_identifier = 'export_var_' . $depId;
            $variable->js_variable = 'lhc_var.export';
            $variable->saveThis();
            $variables[] = $variable;
        }

        $startSettings = new \erLhcoreClassModelChatStartSettings();
        $startSettings->name = 'Export settings';
        $startSettings->department_id = 900001;
        $startSettings->dep_ids = json_encode(['900003']);
        $startSettings->data = serialize(['name_hidden' => true, 'custom_fields_encryption' => 'department-encryption-secret']);
        $startSettings->saveThis();

        try {
            $all = ChatJSON::buildConfiguration();
            $limited = ChatJSON::buildConfiguration(['900001']);
            $viaDepIds = ChatJSON::buildConfiguration([900003]);
            $foreign = ChatJSON::buildConfiguration([900002]);
        } finally {
            $startSettings->removeThis();
            foreach ($variables as $variable) {
                $variable->removeThis();
            }
        }

        $this->assertSame('configuration', $all['record_type']);
        $this->assertIsArray($all['start_chat_settings']['default']);
        $this->assertStringNotContainsString('department-encryption-secret', ChatJSON::encode($all));

        $identifiers = array_column($all['chat_variables'], 'var_identifier');
        $this->assertContains('export_var_0', $identifiers);
        $this->assertContains('export_var_900002', $identifiers);

        $exported = array_column($all['start_chat_settings']['departments'], null, 'id')[(int)$startSettings->id];
        $this->assertTrue($exported['settings']['name_hidden']);

        $identifiers = array_column($limited['chat_variables'], 'var_identifier');
        $this->assertContains('export_var_0', $identifiers);
        $this->assertContains('export_var_900001', $identifiers);
        $this->assertNotContains('export_var_900002', $identifiers);

        $this->assertContains('Export settings', array_column($limited['start_chat_settings']['departments'], 'name'));
        $this->assertContains('Export settings', array_column($viaDepIds['start_chat_settings']['departments'], 'name'));
        $this->assertNotContains('Export settings', array_column($foreign['start_chat_settings']['departments'], 'name'));
    }

    public function test_missing_chat_returns_null()
    {
        $this->assertNull(ChatJSON::fromChatId(0));
    }
}
