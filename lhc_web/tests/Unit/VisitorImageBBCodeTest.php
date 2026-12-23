<?php

namespace Tests\Unit;

/**
 * Visitor can not send external images if file upload is disabled. Only the exact `[img]` text was
 * checked, so `[img=]http://...[/img]` was still shown to the operator as an image.
 */
class VisitorImageBBCodeTest extends LegacyTestCase
{
    private $chat;
    private $configValue;
    private $started = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->configValue = \ezcDbInstance::get()->query("SELECT `value` FROM `lh_chat_config` WHERE `identifier` = 'file_configuration'")->fetchColumn();
        $this->setUpload(false);

        $this->chat = new \erLhcoreClassModelChat();
        $this->chat->nick = 'Image Visitor';
        $this->chat->time = time();
        $this->chat->hash = 'image-chat-hash';
        $this->chat->status = \erLhcoreClassModelChat::STATUS_PENDING_CHAT;
        $this->chat->saveThis();
    }

    protected function tearDown(): void
    {
        $this->storeConfig($this->configValue);

        $db = \ezcDbInstance::get();
        foreach (array_merge([$this->chat->id], $this->started) as $id) {
            $db->prepare('DELETE FROM `lh_msg` WHERE `chat_id` = :id')->execute([':id' => $id]);
            $db->prepare('DELETE FROM `lh_chat` WHERE `id` = :id')->execute([':id' => $id]);
        }

        parent::tearDown();
    }

    private function setUpload(bool $enabled)
    {
        $this->storeConfig(serialize(['active_user_upload' => $enabled] + (array)unserialize($this->configValue)));
    }

    private function storeConfig($value)
    {
        \ezcDbInstance::get()->prepare("UPDATE `lh_chat_config` SET `value` = :value WHERE `identifier` = 'file_configuration'")->execute([':value' => $value]);
        unset($GLOBALS['lhc_erLhcoreClassModelChatConfigfile_configuration']);
    }

    private function send(string $endpoint, string $msg)
    {
        $args = $endpoint === 'widget' ?
            ['module' => 'modules/lhwidgetrestapi/addmsguser.php', 'body' => json_encode(['id' => $this->chat->id, 'hash' => $this->chat->hash, 'msg' => $msg])] :
            ['module' => 'modules/lhrestapipublic/addmsguser.php', 'form_post' => ['chat_id' => (string)$this->chat->id, 'hash' => $this->chat->hash, 'msg' => $msg]];

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/fixtures/run_module.php') . ' ' . escapeshellarg(json_encode($args)) . ' 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
        return implode("\n", $output);
    }

    private function messages()
    {
        $stmt = \ezcDbInstance::get()->prepare('SELECT `msg` FROM `lh_msg` WHERE `chat_id` = :id ORDER BY `id` ASC');
        $stmt->execute([':id' => $this->chat->id]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    public static function endpoints(): array
    {
        return ['widget' => ['widget'], 'public' => ['public']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('endpoints')]
    public function test_images_are_rejected_if_upload_is_disabled(string $endpoint): void
    {
        foreach (['[img]', '[img=]', '[img=http://a.example]', '[IMG]', '[i[html][/html]mg=]'] as $tag) {
            $output = $this->send($endpoint, $tag . 'http://evil.example/x.png[/img]');
            $this->assertStringContainsString('Upload disabled!', $output, $tag);
            $this->assertSame([], $this->messages(), $tag);
        }

        $this->send($endpoint, 'plain text');
        $this->assertSame(['plain text'], $this->messages());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('endpoints')]
    public function test_images_are_allowed_if_upload_is_enabled(string $endpoint): void
    {
        $this->setUpload(true);
        $this->send($endpoint, '[img]http://a.example/x.png[/img]');
        $this->assertSame(['[img]http://a.example/x.png[/img]'], $this->messages());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('endpoints')]
    public function test_images_are_allowed_if_upload_is_enabled_for_the_chat(string $endpoint): void
    {
        \ezcDbInstance::get()->prepare('UPDATE `lh_chat` SET `chat_variables` = :vars WHERE `id` = :id')->execute([':vars' => '{"lhc_fu":1}', ':id' => $this->chat->id]);

        $this->send($endpoint, '[img=]http://a.example/x.png[/img]');
        $this->assertSame(['[img=]http://a.example/x.png[/img]'], $this->messages());
    }

    private function startChat(string $question)
    {
        // Security token, the same as captcha/captchastring returns. Agent is set by run_module.php
        $time = time();
        $token = 'captcha_' . hash('sha256', sha1('PHPUnit') . $time . \erConfigClassLhConfig::getInstance()->getSetting('site', 'secrethash'));

        $args = ['module' => 'modules/lhwidgetrestapi/submitonline.php', 'body' => json_encode(['fields' => [$token => $time, 'tscaptcha' => $time, 'Question' => $question, 'Username' => 'Image Visitor', 'Email' => 'visitor@example.com', 'Phone' => '37065555555', 'AcceptTOS' => true]])];

        exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 ' . escapeshellarg(dirname(__DIR__) . '/fixtures/run_module.php') . ' ' . escapeshellarg(json_encode($args)) . ' 2>/dev/null', $output, $code);
        $output = implode("\n", $output);
        $this->assertSame(0, $code, $output);

        $response = json_decode($output, true);
        $this->assertIsArray($response, $output);

        if (isset($response['chatData']['id'])) {
            $this->started[] = (int)$response['chatData']['id'];
        }

        return $response;
    }

    public function test_start_chat_form_rejects_images_if_upload_is_disabled(): void
    {
        foreach (['[img]', '[img=]', '[img=http://a.example]', '[IMG]', '[i[html][/html]mg=]'] as $tag) {
            $response = $this->startChat($tag . 'http://evil.example/x.png[/img]');
            $this->assertFalse($response['success'], $tag);
            $this->assertSame('Upload disabled!', $response['errors']['question'] ?? null, $tag . json_encode($response));
        }
    }

    public function test_start_chat_form_allows_text_and_images_if_upload_is_enabled(): void
    {
        $response = $this->startChat('plain text');
        $this->assertTrue($response['success'], json_encode($response));

        $this->setUpload(true);
        $response = $this->startChat('[img]http://a.example/x.png[/img]');
        $this->assertTrue($response['success'], json_encode($response));
    }

    /**
     * Module compile (erLhcoreClassModule::getModuleFile) replaces only `->data['key']` calls with a value
     */
    public function test_upload_option_is_inlined_during_module_compile(): void
    {
        foreach (['modules/lhwidgetrestapi/addmsguser.php', 'modules/lhrestapipublic/addmsguser.php', 'modules/lhwidgetrestapi/submitonline.php'] as $file) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
            $this->assertSame(1, substr_count($source, "'file_configuration'"), $file);
            $this->assertStringContainsString("erLhcoreClassModelChatConfig::fetch('file_configuration')->data['active_user_upload']", $source, $file);
        }
    }
}
