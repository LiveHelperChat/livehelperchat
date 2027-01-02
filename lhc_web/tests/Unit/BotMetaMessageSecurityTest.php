<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Metadata of a bot message (meta_msg) decides what is shown and which functions are called.
 *
 * - Function of a dropdown is called only if the message has our signature.
 * - Values inserted in the metadata (nick, e-mail, additional data, variables) are controlled by a visitor and always
 *   have to stay a text.
 */
class BotMetaMessageSecurityTest extends LegacyTestCase
{
    private const HANDLER = 'test_dropdown_provider';

    private const INJECTION = 'x","payload":"p"}}],"dropdown":{"provider_dropdown":"phpinfo"},"html":{"content":"<script>alert(1)</script>"},"z":[{"a":{"b":"';

    public static $providerCalls = 0;

    private $chat = null;

    private $listeners = null;

    private $system = [];

    private $secretHash = '';

    protected function setUp(): void
    {
        parent::setUp();

        // Translations and templates, a web request would set it
        $sys = \erLhcoreClassSystem::instance();
        foreach (['SiteDir' => self::$legacyBasePath . '/', 'SiteAccess' => 'eng', 'Language' => 'en_EN', 'ThemeSite' => ['defaulttheme']] as $property => $value) {
            $this->system[$property] = $sys->{$property};
            $sys->{$property} = $value;
        }

        // Default settings have no secret, a signature would be the same as a hash without it
        $cfg = \erConfigClassLhConfig::getInstance();
        $this->secretHash = $cfg->getSetting('site', 'secrethash');
        $cfg->setSetting('site', 'secrethash', 'phpunit-secret-hash');

        self::$providerCalls = 0;

        $property = new \ReflectionProperty(\erLhcoreClassChatEventDispatcher::class, 'listeners');
        $this->listeners = $property->getValue(\erLhcoreClassChatEventDispatcher::getInstance());

        \erLhcoreClassChatEventDispatcher::getInstance()->listen('chat.genericbot_handler', function ($params) {
            if ($params['render'] === self::HANDLER) {
                return [
                    'status' => \erLhcoreClassChatEventDispatcher::STOP_WORKFLOW,
                    'render' => self::class . '::provider',
                    'render_args' => ['filter' => $params['render_args']],
                ];
            }
        });
    }

    protected function tearDown(): void
    {
        $property = new \ReflectionProperty(\erLhcoreClassChatEventDispatcher::class, 'listeners');
        $property->setValue(\erLhcoreClassChatEventDispatcher::getInstance(), $this->listeners);

        if ($this->chat instanceof \erLhcoreClassModelChat && $this->chat->id > 0) {
            $this->chat->removeThis();
        }

        foreach ($this->system as $property => $value) {
            \erLhcoreClassSystem::instance()->{$property} = $value;
        }

        \erConfigClassLhConfig::getInstance()->setSetting('site', 'secrethash', $this->secretHash);

        parent::tearDown();
    }

    /**
     * Options of the dropdown
     */
    public static function provider($params = [])
    {
        self::$providerCalls++;

        return [(object)['id' => 7, 'name' => 'Seven'], (object)['id' => 8, 'name' => 'Eight']];
    }

    private function chat(array $attributes = [])
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->dep_id = 0;
        foreach ($attributes + ['nick' => 'Visitor', 'email' => 'visitor@example.org'] as $attribute => $value) {
            $chat->{$attribute} = $value;
        }

        return $chat;
    }

    private function storedChat()
    {
        $this->chat = $this->chat(['status' => \erLhcoreClassModelChat::STATUS_BOT_CHAT, 'hash' => bin2hex(random_bytes(20)), 'time' => time()]);
        $this->chat->saveThis();

        return $this->chat;
    }

    private function process($type, $content, $chat)
    {
        $trigger = new \erLhcoreClassModelGenericBotTrigger();
        $trigger->id = 1;

        return call_user_func('erLhcoreClassGenericBotAction' . $type . '::process', $chat, ['content' => $content], $trigger, ['do_not_save' => true]);
    }

    private static function button($name, $payload = 'p', $content = [], $type = 'button')
    {
        return ['type' => $type, 'content' => ['name' => $name, 'payload' => $payload] + $content];
    }

    private function buttonContent($chat, $name, $payload = 'p')
    {
        $msg = $this->process('Buttons', ['buttons' => [self::button($name, $payload)]], $chat);
        $meta = json_decode($msg->meta_msg, true);

        $this->assertIsArray($meta, 'Invalid JSON: ' . $msg->meta_msg);
        $this->assertSame(['buttons_generic'], array_keys($meta['content']), 'Value has added a block: ' . $msg->meta_msg);
        $this->assertCount(1, $meta['content']['buttons_generic']);

        return $meta['content']['buttons_generic'][0]['content'];
    }

    private function render($template, $metaMessageData)
    {
        $messageId = 15;
        $metaMessage = $metaMessageData['content'][$template];

        ob_start();
        try {
            include self::$legacyBasePath . '/design/defaulttheme/tpl/lhgenericbot/message/content/' . $template . '.tpl.php';
        } finally {
            $html = ob_get_clean();
        }

        return $html;
    }

    // -----------------------------------------------------------------------
    // Dropdown signature
    // -----------------------------------------------------------------------

    /**
     * Dropdown message as it is stored by the bot
     */
    private function dropdownMessage()
    {
        $msg = \erLhcoreClassGenericBotActionCollectable::processStep($this->storedChat(), [
            'type' => 'dropdown',
            'content' => [
                'message' => 'Choose a number',
                'provider_dropdown' => self::HANDLER,
                'provider_argument' => 'ąž/"1"',
                'provider_id' => 'id',
                'provider_name' => 'name',
                'provider_default' => 0,
            ],
        ]);

        // From the database, as it is used by the widget and back office
        return \erLhcoreClassModelmsg::fetch($msg->id, false);
    }

    /**
     * Metadata which was not created by the bot, or was changed after that
     */
    public static function invalidDropdowns(): array
    {
        return [
            'no signature' => [function ($dropdown) { unset($dropdown['verify_hash']); return $dropdown; }],
            'no signature and arguments' => [function ($dropdown) { unset($dropdown['verify_hash'], $dropdown['provider_arguments']); return $dropdown; }],
            'empty signature' => [function ($dropdown) { return ['verify_hash' => ''] + $dropdown; }],
            'not a string signature' => [function ($dropdown) { return ['verify_hash' => true] + $dropdown; }],
            'hash without a secret' => [function ($dropdown) { return ['verify_hash' => md5(json_encode([$dropdown['provider_arguments'], $dropdown['provider_dropdown']]))] + $dropdown; }],
            'other function' => [function ($dropdown) { return ['provider_dropdown' => '\\' . $dropdown['provider_dropdown']] + $dropdown; }],
            'other arguments' => [function ($dropdown) { return ['provider_arguments' => ['filter' => 'other']] + $dropdown; }],
        ];
    }

    public function test_signed_dropdown_is_shown()
    {
        $html = $this->render('dropdown', $this->dropdownMessage()->meta_msg_array);

        $this->assertSame(1, self::$providerCalls);
        $this->assertStringContainsString('<option value="8" >Eight</option>', $html);
        $this->assertStringContainsString('lhinst.dropdownClicked(15,$(this))', $html);
    }

    #[DataProvider('invalidDropdowns')]
    public function test_not_signed_dropdown_is_not_shown(\Closure $change)
    {
        $html = $this->render('dropdown', ['content' => ['dropdown' => $change($this->dropdownMessage()->meta_msg_array['content']['dropdown'])]]);

        $this->assertSame(0, self::$providerCalls, 'Function was called');
        $this->assertStringNotContainsString('<select', $html);
        $this->assertStringNotContainsString('dropdownClicked', $html);
    }

    private function visitorMessages()
    {
        return array_column(array_map(function ($msg) {
            return ['msg' => $msg->msg];
        }, \erLhcoreClassModelmsg::getList(['filter' => ['chat_id' => $this->chat->id, 'user_id' => 0]])), 'msg');
    }

    public function test_signed_dropdown_click_is_processed()
    {
        $msg = $this->dropdownMessage();

        \erLhcoreClassGenericBotWorkflow::processValueClick($this->chat, $msg, '8');

        $this->assertSame(1, self::$providerCalls);
        $this->assertSame(['Eight'], $this->visitorMessages());
        $this->assertTrue(\erLhcoreClassModelmsg::fetch($msg->id, false)->meta_msg_array['processed']);
    }

    #[DataProvider('invalidDropdowns')]
    public function test_not_signed_dropdown_click_is_refused(\Closure $change)
    {
        $msg = $this->dropdownMessage();
        $meta = $msg->meta_msg_array;
        $meta['content']['dropdown'] = $change($meta['content']['dropdown']);
        $msg->meta_msg = json_encode($meta);
        $msg->saveThis();

        $msg = \erLhcoreClassModelmsg::fetch($msg->id, false);

        \erLhcoreClassGenericBotWorkflow::processValueClick($this->chat, $msg, '8');

        $this->assertSame(0, self::$providerCalls, 'Function was called');
        $this->assertSame([], $this->visitorMessages());
        $this->assertArrayNotHasKey('processed', \erLhcoreClassModelmsg::fetch($msg->id, false)->meta_msg_array);
    }

    public function test_click_on_a_message_without_dropdown_is_ignored()
    {
        $msg = $this->dropdownMessage();
        $msg->meta_msg = '';
        $msg->saveThis();

        \erLhcoreClassGenericBotWorkflow::processValueClick($this->chat, \erLhcoreClassModelmsg::fetch($msg->id, false), '8');

        $this->assertSame([], $this->visitorMessages());
    }

    // -----------------------------------------------------------------------
    // Values inserted in the metadata
    // -----------------------------------------------------------------------

    public static function visitorValues(): array
    {
        return [
            'own blocks' => [self::INJECTION],
            'quotes and braces' => ['John "Joe" {O\'Neil} [1]'],
            'backslashes' => ['a\\" \\u0022 \\'],
            'new line and unicode' => ["ąž\n\t/ 😀"],
            // Nothing to escape here, but it would match everything until the next brace
            'not closed placeholder' => ['{args.zz'],
            'not closed placeholder of other kind' => ['{a__b'],
            'placeholder' => ['{lhc.email} {args.chat.email} {args.chat.hash} {random_5}'],
            'date format unescapes quotes' => ['{args.chat.time__datef__\\"Y}'],
            'default value' => ['{args.zz__is_empty__","a":"b}'],
            'translation' => ['{zz__","a":"b}'],
            'condition' => ['{condition.zz}'],
        ];
    }

    #[DataProvider('visitorValues')]
    public function test_visitor_value_stays_a_text_in_a_button(string $value)
    {
        $chat = $this->chat([
            'nick' => $value,
            'email' => $value,
            'additional_data' => json_encode([['identifier' => 'field', 'key' => 'Field', 'value' => $value], ['key' => 'old', 'value' => $value]]),
            'chat_variables' => json_encode(['variable' => $value]),
        ]);

        foreach ([
            '{lhc.nick}',
            '{lhc.email}',
            '{lhc.add.field}',
            '{lhc.add.old}',
            '{lhc.var.variable}',
            '{args.chat.nick}',
            '{args.chat.chat_variables_array.variable}',
            '{args.chat.referrer__or__chat.nick}',
        ] as $placeholder) {
            $content = $this->buttonContent($chat, 'Hi ' . $placeholder . '!', 'p_' . $placeholder);

            $this->assertSame('Hi ' . $value . '!', $content['name'], $placeholder);
            $this->assertSame('p_' . $value, $content['payload'], $placeholder);
        }
    }

    public static function actions(): array
    {
        $button = self::button('{lhc.nick}', 'p');
        $card = ['type' => 'button', 'content' => ['title' => '{lhc.nick}', 'subtitle' => '', 'img' => '', 'payload' => ''], 'buttons' => [$button]];

        return [
            'text' => ['Text', ['text' => 'Hi', 'quick_replies' => [$button]], ['quick_replies', 0, 'content', 'name'], ['quick_replies']],
            'buttons' => ['Buttons', ['buttons' => [$button], 'buttons_options' => ['btn_title' => '{lhc.nick}']], ['attr_options', 'btn_title'], ['buttons_generic', 'attr_options']],
            'generic' => ['Generic', ['list' => [$card]], ['generic', 'items', 0, 'content', 'title'], ['generic']],
            'list' => ['List', ['list' => [$card], 'quick_replies' => [$button]], ['list', 'list_quick_replies', 0, 'content', 'name'], ['list']],
            'typing' => ['Typing', ['duration' => 5, 'text' => 'Hi', 'other' => '{lhc.nick}'], ['typing', 'other'], ['typing']],
        ];
    }

    #[DataProvider('actions')]
    public function test_every_action_keeps_visitor_value_as_a_text(string $type, array $action, array $path, array $blocks)
    {
        $msg = $this->process($type, $action, $this->chat(['nick' => self::INJECTION]));
        $meta = json_decode($msg->meta_msg, true);

        $this->assertSame($blocks, array_keys($meta['content']), 'Value has added a block: ' . $msg->meta_msg);

        $value = $meta['content'];
        foreach ($path as $key) {
            $value = $value[$key];
        }
        $this->assertSame(self::INJECTION, $value);
    }

    public function test_metadata_is_never_translated_as_a_plain_text()
    {
        foreach (glob(self::$legacyBasePath . '/lib/core/lhgenericbot/actionTypes/*.php') as $file) {
            $this->assertDoesNotMatchRegularExpression('/translateMessage\(\s*\$msg->meta_msg/', file_get_contents($file), basename($file) . ' has to use translateMetaMessage()');
        }
    }

    // -----------------------------------------------------------------------
    // Rendered buttons
    // -----------------------------------------------------------------------

    public static function buttonTemplates(): array
    {
        $url = self::button('{lhc.nick}', 'https://example.org', ['payload_message' => '{lhc.nick}'], 'url');
        $card = ['type' => 'button', 'content' => ['title' => '{lhc.nick}', 'subtitle' => '{lhc.nick}', 'img' => '', 'payload' => '{lhc.nick}'], 'buttons' => [$url]];

        return [
            'quick replies' => ['Text', ['text' => 'Hi', 'quick_replies' => [$url]], 'quick_replies'],
            'buttons' => ['Buttons', ['buttons' => [$url]], 'buttons_generic'],
            'generic' => ['Generic', ['list' => [$card]], 'generic'],
            'generic trigger' => ['Generic', ['list' => [['type' => 'trigger'] + $card]], 'generic'],
            'generic update chat' => ['Generic', ['list' => [['type' => 'updatechat'] + $card]], 'generic'],
            'list' => ['List', ['list' => [$card], 'quick_replies' => [$url]], 'list'],
        ];
    }

    #[DataProvider('buttonTemplates')]
    public function test_visitor_value_stays_a_text_in_rendered_button(string $type, array $action, string $template)
    {
        $nick = '"\'><img src=x onerror=alert(1)> \' onmouseover=\'alert(2)\' " autofocus {1}</script>';

        $msg = $this->process($type, $action, $this->chat(['nick' => $nick]));
        $html = $this->render($template, json_decode($msg->meta_msg, true));

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        $xpath = new \DOMXPath($dom);

        $this->assertSame(0, $xpath->query('//img | //script')->length, $html);
        $this->assertSame(0, $xpath->query('//@onerror | //@onmouseover | //@autofocus')->length, $html);

        $clicks = $xpath->query('//a[@onclick]');
        $this->assertGreaterThan(0, $clicks->length);

        foreach ($clicks as $link) {
            $this->assertStringContainsString($nick, $link->textContent);

            // Argument of the click handler is a single JSON string
            $this->assertSame(1, preg_match('/^lhinst\.\w+\(("(?:[^"\\\\]|\\\\.)*"),15,\$\(this\)(?:,true)?\)$/', $link->getAttribute('onclick'), $matches), $link->getAttribute('onclick'));

            if (!preg_match('/^"[0-9a-f]{16}__[0-9a-f]{16}"$/', $matches[1])) {
                $this->assertSame($nick, json_decode($matches[1]));
            }

            if ($link->hasAttribute('data-payload')) {
                $this->assertStringStartsWith($nick, $link->getAttribute('data-payload'));
            }
        }
    }

    // -----------------------------------------------------------------------
    // Existing behaviour
    // -----------------------------------------------------------------------

    public function test_placeholders_still_work_in_buttons()
    {
        $chat = $this->chat(['nick' => 'Jonas', 'chat_variables' => json_encode(['url' => 'a b{1}'])]);

        foreach ([
            'Hi {lhc.nick} ({args.chat.email})' => 'Hi Jonas (visitor@example.org)',
            '{greeting__Labas "ąž" {lhc.nick}}' => 'Labas "ąž" Jonas',
            '{args.chat.phone__is_empty__no phone}' => 'no phone',
            '{args.chat.nick__not_empty__has "nick"}' => 'has "nick"',
            '{args.chat.chat_variables_array.url__url}' => 'a%20b%7B1%7D',
            '{args.chat.missing}' => '',
            '{not a placeholder} "{"' => '{not a placeholder} "{"',
        ] as $name => $expected) {
            $this->assertSame($expected, $this->buttonContent($chat, $name)['name'], $name);
        }
    }

    public function test_random_value_is_the_same_in_name_and_payload()
    {
        $content = $this->buttonContent($this->chat(), '{random_20} {rnumber_1000000}', '{random_20} {rnumber_1000000}');

        $this->assertMatchesRegularExpression('/^\w{20} \d+$/', $content['name']);
        $this->assertSame($content['name'], $content['payload']);
    }

    public function test_types_of_the_metadata_are_kept()
    {
        $meta = ['content' => ['a' => [1, 1.5, true, false, null, '', '5', []], 'b' => ['c' => 'ąž/"']]];

        $this->assertSame($meta, json_decode(\erLhcoreClassGenericBotWorkflow::translateMetaMessage(json_encode($meta), ['chat' => $this->chat()]), true));
    }

    public function test_plain_text_message_is_not_escaped()
    {
        $chat = $this->chat(['nick' => self::INJECTION, 'additional_data' => json_encode([['identifier' => 'field', 'key' => 'Field', 'value' => "\"\\\n{1}"]])]);

        $this->assertSame('Hi ' . self::INJECTION, \erLhcoreClassGenericBotWorkflow::translateMessage('Hi {lhc.nick}', ['chat' => $chat, 'args' => []]));
        $this->assertSame('Hi ' . self::INJECTION, \erLhcoreClassGenericBotWorkflow::translateMessage('Hi {args.chat.nick}', ['chat' => $chat, 'args' => []]));
        $this->assertSame("\"\\\n{1}", \erLhcoreClassGenericBotWorkflow::translateMessage('{lhc.add.field}', ['chat' => $chat, 'args' => []]));
        $this->assertSame('Hi ' . self::INJECTION, $this->process('Text', ['text' => 'Hi {lhc.nick}'], $chat)->msg);
    }
}
