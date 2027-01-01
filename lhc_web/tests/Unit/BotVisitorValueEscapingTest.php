<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Bot repeats visitor data, e.g. "Hi {lhc.nick}". It always has to stay a text, for the operator and for the visitor.
 * Messages are built by the bot step types and rendered by the same templates as in back office and widget.
 */
class BotVisitorValueEscapingTest extends LegacyTestCase
{
    private const IMG = '<img src=x onerror=alert(1)>';

    // Becomes [html] only if {lhc.email} is replaced with an empty value
    private const SPLIT_TAG = '[ht{lhc.email}ml]' . self::IMG . '[/ht{lhc.email}ml]';

    // Closes the button name and adds its own html block
    private const JSON_BREAK = 'x"}}],"html":{"content":"<img src=x onerror=alert(1)>"},"y":[{"content":{"name":"z';

    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $sys = \erLhcoreClassSystem::instance();
        if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
            $sys->SiteDir = self::$legacyBasePath . '/';
        }
        if (empty($sys->SiteAccess)) {
            $sys->SiteAccess = 'eng';
        }
        if (empty($sys->Language)) {
            $sys->Language = 'en_EN';
        }
        if (empty($sys->ThemeSite)) {
            $sys->ThemeSite = ['defaulttheme'];
        }
        \erLhcoreClassModule::$dateHourFormat = \erLhcoreClassModule::$dateHourFormat ?: 'H:i:s';
        \erLhcoreClassModule::$dateDateHourFormat = \erLhcoreClassModule::$dateDateHourFormat ?: 'Y-m-d H:i:s';

        \LiveHelperChat\Helpers\Bot\MatchedConditions::$botConditionReplace = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $object) {
            $object->removeThis();
        }
        $this->cleanup = [];
        \LiveHelperChat\Helpers\Bot\MatchedConditions::$botConditionReplace = [];
        parent::tearDown();
    }

    private function chat(string $nick, array $attributes = []): \erLhcoreClassModelChat
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->id = 0;
        $chat->dep_id = 0;
        $chat->nick = $nick;
        $chat->email = '';
        $chat->chat_locale = 'en';

        foreach ($attributes as $attribute => $value) {
            $chat->{$attribute} = $value;
        }

        return $chat;
    }

    private function run_step(string $type, array $content, \erLhcoreClassModelChat $chat, array $params = []): \erLhcoreClassModelmsg
    {
        $trigger = new \erLhcoreClassModelGenericBotTrigger();
        $trigger->id = 1;
        $trigger->bot_id = 0;

        $class = 'erLhcoreClassGenericBotAction' . ucfirst($type);
        $msg = $class::process($chat, ['type' => $type, 'content' => $content], $trigger, $params + ['do_not_save' => true]);

        $this->assertInstanceOf(\erLhcoreClassModelmsg::class, $msg);
        $msg->id = 1;

        if ($msg->meta_msg != '') {
            $this->assertIsArray(json_decode($msg->meta_msg, true), 'Message data is not a valid JSON: ' . $msg->meta_msg);
        }

        return $msg;
    }

    private function operatorHtml(\erLhcoreClassModelmsg $msg, \erLhcoreClassModelChat $chat): string
    {
        $tpl = new \erLhcoreClassTemplate('lhchat/syncadmin.tpl.php');
        $tpl->set('messages', [(array)$msg->getState()]);
        // Nick above the message is not a subject of these tests
        $tpl->set('chat', $this->chat('Visitor'));
        $tpl->set('see_sensitive_information', true);
        return $tpl->fetch();
    }

    private function visitorHtml(\erLhcoreClassModelmsg $msg, \erLhcoreClassModelChat $chat): string
    {
        $msg = (array)$msg->getState();
        $react = true;
        $async_call = true;

        ob_start();
        try {
            include \erLhcoreClassDesign::designtpl('lhchat/lists/user_msg_row.tpl.php');
        } finally {
            $html = ob_get_clean();
        }

        return $html;
    }

    private function dom(string $html): \DOMXPath
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        return new \DOMXPath($dom);
    }

    /**
     * Templates have their own onclick, so visitor content is recognised by alert
     */
    private function assertNoVisitorHtml(string $html): void
    {
        $xpath = $this->dom($html);

        foreach ($xpath->query('//*') as $element) {
            foreach ($element->attributes as $attribute) {
                $this->assertFalse(
                    str_starts_with(strtolower($attribute->name), 'on') && preg_match('/^\W*alert/', $attribute->value) === 1,
                    'Visitor script would run: ' . $element->ownerDocument->saveHTML($element)
                );
            }
        }

        $this->assertSame(0, $xpath->query('//img[@src="x"] | //svg')->length, 'Visitor HTML was rendered: ' . $html);
    }

    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', $this->dom($html)->query('//body')->item(0)->textContent));
    }

    private static function button(string $type, string $name, string $payload = '1', array $attributes = []): array
    {
        return ['type' => $type, 'content' => ['name' => $name, 'payload' => $payload] + $attributes];
    }

    /**
     * Step types which print a visitor value. Last argument tells is the step printed for the operator.
     */
    public static function steps(): array
    {
        $item = [
            'type' => 'button',
            'content' => ['title' => 'Title {lhc.nick}', 'subtitle' => 'Sub {lhc.nick}', 'img' => 'https://example.com/a.png?n={lhc.nick}', 'payload' => '{lhc.nick}'],
            'buttons' => [
                self::button('button', 'Button {lhc.nick}', '{lhc.nick}'),
                self::button('url', 'Link {lhc.nick}', 'https://example.com/?n={lhc.nick}', ['payload_message' => '{lhc.nick}']),
            ],
        ];
        $buttons = [
            self::button('button', 'Button {lhc.nick}', '{lhc.nick}'),
            self::button('trigger', 'Trigger {lhc.nick}'),
            self::button('url', 'Link {lhc.nick}', 'https://example.com/?n={lhc.nick}', ['payload_message' => '{lhc.nick}']),
        ];

        return [
            'text' => ['text', ['text' => 'Hi {lhc.nick}!'], ['Hi %s!'], true],
            'text with args' => ['text', ['text' => 'Hi {args.chat.nick}!'], ['Hi %s!'], true],
            'html block in text' => ['text_conditional', ['intro_us' => 'A [html]<b title="{lhc.nick}">{lhc.nick}</b>[/html]'], ['A %s'], true],
            'html' => ['text', ['text' => '', 'html' => '<b title="{lhc.nick}">{lhc.nick}</b>'], ['%s'], true],
            'html with args' => ['text', ['text' => '', 'html' => '<b title=\'{args.chat.nick}\'>{args.chat.nick}</b>'], ['%s'], true],
            'html with __escape' => ['text', ['text' => '', 'html' => '<b title="{args.chat.nick__escape}">{args.chat.nick__escape}</b>'], ['%s'], true],
            'conditional text' => ['text_conditional', ['intro_us' => 'Intro {lhc.nick}', 'full_us' => 'Full {lhc.nick}'], ['Intro %s', 'Full %s'], true],
            'quick replies' => ['text', ['text' => 'Choose', 'quick_replies' => $buttons], ['Button %s', 'Trigger %s', 'Link %s'], true],
            'buttons' => ['buttons', ['buttons' => $buttons, 'buttons_options' => ['message' => 'Hi {lhc.nick}!']], ['Hi %s!', 'Button %s', 'Trigger %s', 'Link %s'], true],
            'list' => ['list', ['list' => [$item, $item], 'quick_replies' => $buttons], ['Title %s', 'Sub %s', 'Button %s', 'Link %s'], false],
            'carousel' => ['generic', ['list' => [$item]], ['Title %s', 'Sub %s', 'Button %s', 'Link %s'], false],
        ];
    }

    public static function attacks(): array
    {
        return [
            'split tag' => self::SPLIT_TAG,
            'html' => self::IMG,
            'quoted html' => '"\'>' . self::IMG,
            'json' => self::JSON_BREAK,
            'html tag' => '[html]' . self::IMG . '[/html]',
            'tag split with other placeholder' => '[{args.chat.email}html]' . self::IMG . '[/{args.chat.email}html]',
            'tag split with a tag' => '[[html]html]' . self::IMG . '[/[html]html]',
            'link in attribute' => '[url=http://x/onmouseover=alert(1)//]y[/url]',
            'markdown link in attribute' => '[y](http://x/onmouseover=alert(1)//)',
            'bare link in attribute' => 'x http://x/onmouseover=alert(1)// www.x.com/onmouseover=alert(1)// a@x.com',
            'formatting in attribute' => '*a* _b_ ~c~ `d` [b]e[/b] [quote]f[/quote] [fs12"onmouseover=alert(1)]g[/fs]',
            'already escaped' => '&lt;img src=x onerror=alert(1)&gt;',
            'javascript string' => '\');alert(1);//',
            'tag without the end' => '[html]' . self::IMG,
            'image address' => 'x\');background:url(\'//x" onerror="alert(1)',
        ];
    }

    public static function attackedSteps(): array
    {
        $cases = [];
        foreach (self::steps() as $stepName => $step) {
            foreach (self::attacks() as $attackName => $nick) {
                $cases[$stepName . ', ' . $attackName] = [$step[0], $step[1], $step[3], $nick];
            }
        }
        return $cases;
    }

    #[DataProvider('attackedSteps')]
    public function test_visitor_nick_is_never_html(string $type, array $content, bool $operator, string $nick): void
    {
        $chat = $this->chat($nick);
        $msg = $this->run_step($type, $content, $chat);

        $expectedBlocks = array_keys(json_decode($this->run_step($type, $content, $this->chat('John'))->meta_msg, true)['content'] ?? []);
        $this->assertSame($expectedBlocks, array_keys(json_decode($msg->meta_msg, true)['content'] ?? []), 'Visitor can not add blocks to the message');

        $visitorHtml = $this->visitorHtml($msg, $chat);
        $this->assertNoVisitorHtml($visitorHtml);

        $operatorHtml = $this->operatorHtml($msg, $chat);
        $this->assertNoVisitorHtml($operatorHtml);

        // Value fills the attribute and does not go out of it
        foreach ([$operatorHtml, $visitorHtml] as $html) {
            foreach ($this->dom($html)->query('//b[@title]') as $node) {
                $this->assertSame($nick, $node->getAttribute('title'));
                $this->assertSame(1, $node->attributes->length);
            }
        }

        // The same message without "HTML as code" option, used in chat preview, transcripts, etc.
        $this->assertNoVisitorHtml(\erLhcoreClassBBCode::make_clickable(htmlspecialchars($msg->msg), ['sender' => -2]));
        $this->assertNoVisitorHtml(\erLhcoreClassBBCodePlain::make_clickable(htmlspecialchars($msg->msg), ['sender' => -2]));

        if (str_contains($nick, 'img src')) {
            foreach (($operator ? [$operatorHtml, $visitorHtml] : [$visitorHtml]) as $html) {
                $this->assertStringContainsString('img src=x onerror=alert(1)', $this->text($html), 'Nick has to be visible as a text');
            }
        }
    }

    public static function names(): array
    {
        return ['John', 'O\'Brien', 'Dwayne "The Rock" Johnson', 'Žygimantas Ėrelis', 'Tom & Jerry', 'AC/DC', 'a\\b', '李小龍 😀', 'Smith, John (Sales)', '50% <3'];
    }

    public static function namedSteps(): array
    {
        $cases = [];
        foreach (self::steps() as $stepName => $step) {
            foreach (self::names() as $name) {
                $cases[$stepName . ', ' . $name] = [$step[0], $step[1], $step[2], $step[3], $name];
            }
        }
        return $cases;
    }

    #[DataProvider('namedSteps')]
    public function test_normal_names_are_printed_as_is(string $type, array $content, array $expected, bool $operator, string $name): void
    {
        $chat = $this->chat($name);
        $msg = $this->run_step($type, $content, $chat);

        $htmlList = ['visitor' => $this->visitorHtml($msg, $chat)];
        if ($operator) {
            $htmlList['operator'] = $this->operatorHtml($msg, $chat);
        }

        foreach ($htmlList as $who => $html) {
            foreach ($expected as $text) {
                $this->assertStringContainsString(sprintf($text, $name), $this->text($html), $who);
            }
            foreach ($this->dom($html)->query('//b[@title]') as $node) {
                $this->assertSame($name, $node->getAttribute('title'), $who);
            }
        }

        // Clicked button sends its payload, server compares it with the one in the message
        foreach ($this->dom($htmlList['visitor'])->query('//*[@data-payload]') as $node) {
            $payload = preg_replace('/__[a-f0-9]{16}$/', '', $node->getAttribute('data-payload'));
            if (preg_match('/^[a-f0-9]{16}$/', $payload) !== 1) {
                $this->assertSame($name, $payload);
            }
        }
        foreach ($this->dom($htmlList['visitor'])->query('//img[@src]') as $node) {
            $this->assertSame('https://example.com/a.png?n=' . $name, $node->getAttribute('src'));
        }
        foreach ($this->dom($htmlList['visitor'])->query('//*[starts-with(@onclick, "lhinst.buttonClicked(")]') as $node) {
            $this->assertSame(1, preg_match('/^lhinst\.buttonClicked\(("(?:[^"\\\\]|\\\\.)*"),1,\$\(this\)(,true)?\)$/', $node->getAttribute('onclick'), $matches), $node->getAttribute('onclick'));
            $this->assertContains(json_decode($matches[1]), [$name, ...array_filter([json_decode($matches[1])], fn($hash) => preg_match('/^[a-f0-9]{16}/', (string)$hash) === 1)]);
        }
    }

    public static function readMoreNames(): array
    {
        $cases = [];
        foreach ([...self::names(), ...array_values(self::attacks()), 'x\'onmouseover=alert(1) y=\'', 'x"onmouseover=alert(1) y="', 'x&#39;onmouseover=alert(1) y=&#39;', 'x&quot;+alert(1)+&quot;', '\'></button>' . self::IMG] as $name) {
            $cases[$name] = [$name];
        }
        return $cases;
    }

    /**
     * "Read more" label is printed as JSON inside of the button attributes
     */
    #[DataProvider('readMoreNames')]
    public function test_read_more_label_stays_in_attribute(string $name): void
    {
        $chat = $this->chat($name);
        $msg = $this->run_step('text_conditional', [
            'intro_us' => 'Intro', 'full_us' => 'Full', 'readmore_us' => 'Visitor {lhc.nick}',
            'intro_op' => 'Intro', 'full_op' => 'Full', 'readmore_op' => 'Operator {lhc.nick}'
        ], $chat);

        // Workflow itself changes only [html] tags in the nick
        $stored = json_decode($msg->meta_msg, true)['content']['text_conditional'];
        if (!str_contains($name, 'html]')) {
            $this->assertSame(['Visitor ' . $name, 'Operator ' . $name], [$stored['readmore_us'], $stored['readmore_op']]);
        }

        foreach ([
            [$stored['readmore_us'], $this->visitorHtml($msg, $chat), ['class', 'data-load', 'id', 'onclick']],
            [$stored['readmore_op'], $this->operatorHtml($msg, $chat), ['class', 'id', 'onclick']],
        ] as [$label, $html, $expectedAttributes]) {
            $this->assertNoVisitorHtml($html);

            $buttons = $this->dom($html)->query('//button[starts-with(@id, "hide-show-action-")]');
            $this->assertSame(1, $buttons->length, $html);
            $button = $buttons->item(0);

            $attributes = array_map(fn($attribute) => $attribute->name, iterator_to_array($button->attributes, false));
            sort($attributes);
            $this->assertSame($expectedAttributes, $attributes, $html);
            $this->assertSame(0, $button->getElementsByTagName('*')->length, $html);
            $this->assertSame($label, trim($button->textContent));

            $this->assertSame(1, preg_match('/^lhinst\.hideShowAction\((.*)\)$/s', $button->getAttribute('onclick'), $matches), $html);
            $this->assertSame($label, json_decode($matches[1], true)['show_text'] ?? null);

            if ($button->hasAttribute('data-load')) {
                $this->assertSame($label, json_decode($button->getAttribute('data-load'), true)['show_text'] ?? null);
            }
        }
    }

    public function test_message_data_keeps_visitor_value_in_its_place(): void
    {
        $msg = $this->run_step('buttons', ['buttons' => [self::button('button', '{lhc.nick}', '{lhc.nick}')]], $this->chat('O\'Brien "\\n" <b>'));

        $this->assertSame(
            ['name' => 'O\'Brien "\\n" <b>', 'payload' => 'O\'Brien "\\n" <b>'],
            json_decode($msg->meta_msg, true)['content']['buttons_generic'][0]['content']
        );
    }

    public function test_attribute_and_typing_messages_are_valid_json(): void
    {
        $chat = $this->chat(self::JSON_BREAK);

        $msg = $this->run_step('typing', ['duration' => 5, 'text' => 'Hi {lhc.nick}', 'note' => '{lhc.nick}'], $chat);
        $content = json_decode($msg->meta_msg, true)['content'];
        $this->assertSame(['typing'], array_keys($content));
        $this->assertSame(self::JSON_BREAK, $content['typing']['note']);

        $msg = $this->run_step('attribute', ['intro_message' => 'Hi {lhc.nick}', 'attr_options' => ['identifier' => 'phone', 'name' => '{lhc.nick}']], $chat);
        $this->assertSame('Hi ' . self::JSON_BREAK, $msg->msg);
    }

    public static function scriptNames(): array
    {
        return [['O\'Brien'], ['The "Rock"'], ['a\\b'], ["a\nb"], ['</script>' . self::IMG], ['${alert(1)}`'], ['\');alert(1);//'], ['{lhc.email}'], ['Žygis'], ['["+alert(1)+"]'], ['{"a":"+alert(1)+"}'], ['$'], ['&quot;&#39;']];
    }

    #[DataProvider('scriptNames')]
    public function test_iframe_and_javascript_steps(string $name): void
    {
        $chat = $this->chat($name);
        $js = 'greet("{lhc.nick}", \'{args.chat.nick}\', `{lhc.nick}`);';

        $msg = $this->run_step('iframe', ['body_html' => '<p title="{lhc.nick}">{args.chat.nick}</p>', 'payload_js_source' => $js], $chat);
        $iframe = json_decode($msg->meta_msg, true)['content']['iframe'];

        $xpath = $this->dom($iframe['body_html']);
        $this->assertNoVisitorHtml($iframe['body_html']);
        $this->assertSame($name, $xpath->query('//p')->item(0)->textContent);
        $this->assertSame($name, $xpath->query('//p')->item(0)->getAttribute('title'));
        $this->assertJavascriptStrings($name, $iframe['payload_js_source']);

        // Attributes of the widget element have the same content
        $node = $this->dom($this->visitorHtml($msg, $chat))->query('//inlineiframe')->item(0);
        $this->assertSame($iframe['body_html'], $node->getAttribute('data-body'));
        $this->assertSame($iframe['payload_js_source'], $node->getAttribute('data-js-body'));
        $this->assertSame('', $this->text($this->operatorHtml($msg, $chat)));

        $msg = $this->run_step('execute_js', ['payload' => $js, 'ext_execute' => 'demo', 'ext_args' => '{"name":"{lhc.nick}"}'], $chat);
        $this->assertJavascriptStrings($name, json_decode($msg->meta_msg, true)['content']['execute_js']['payload']);

        $node = $this->dom($this->visitorHtml($msg, $chat))->query('//script')->item(0);
        $this->assertSame(['name' => $name], json_decode($node->getAttribute('data-bot-args'), true));
    }

    private function assertJavascriptStrings(string $name, string $js): void
    {
        $this->assertSame(1, preg_match('/^greet\("([^"]*)", \'([^\']*)\', `([^`]*)`\);$/', $js, $matches), $js);
        $this->assertStringNotContainsString('<', $js);
        $this->assertStringNotContainsString('{', $js);

        foreach ([1, 2, 3] as $index) {
            $this->assertSame($name, json_decode('"' . $matches[$index] . '"'), $js);
        }
    }

    public function test_reaction_title_can_not_add_reactions(): void
    {
        $chat = $this->chat("x\n" . self::IMG . '|1|thumb|y');
        $msg = $this->run_step('text', ['text' => 'Rate', 'reactions' => "thumb_up|1|rate|Thanks {lhc.nick}\nthumb_down|0|rate|Bad"], $chat);

        $meta = json_decode($msg->meta_msg, true);
        $this->assertCount(2, explode("\n", $meta['content']['reactions']['content']));

        // Visitor clicked everything
        $meta['content']['reactions']['current'] = ['thumb' => '1', 'rate' => '1'];
        $msg->meta_msg = json_encode($meta);
        $msg->user_id = 0;
        $this->assertNoVisitorHtml($this->operatorHtml($msg, $chat));

        $msg->user_id = -2;
        $this->assertNoVisitorHtml($this->visitorHtml($msg, $chat));

        $msg = $this->run_step('text', ['text' => 'Rate', 'reactions' => 'thumb_up|1|rate|Thanks {lhc.nick}'], $this->chat('O\'Brien "x"'));
        $this->assertStringContainsString('O\'Brien "x"', json_decode($msg->meta_msg, true)['content']['reactions']['content']);
        $this->assertSame('Thanks O\'Brien "x"', $this->dom($this->visitorHtml($msg, $chat))->query('//a[@data-identifier="rate"]')->item(0)->getAttribute('title'));
    }

    /**
     * Path of the value in bot message and the place where visitor sets it
     */
    public static function visitorPaths(): array
    {
        return [
            ['{lhc.nick}', ['nick' => self::IMG]],
            ['{lhc.email}', ['email' => self::IMG]],
            ['{lhc.add.city}', ['additional_data' => json_encode([['identifier' => 'city', 'key' => 'City', 'value' => self::IMG]])]],
            ['{lhc.add.City}', ['additional_data' => json_encode([['key' => 'City', 'value' => self::IMG]])]],
            ['{args.chat.phone}', ['phone' => self::IMG]],
            ['{args.chat.referrer}', ['referrer' => self::IMG]],
            ['{args.chat.session_referrer}', ['session_referrer' => self::IMG]],
            ['{args.chat.uagent}', ['uagent' => self::IMG]],
            ['{args.chat.user_typing_txt}', ['user_typing_txt' => self::IMG]],
            ['{args.chat.additional_data_array.0.value}', ['additional_data' => json_encode([['key' => 'City', 'value' => self::IMG]])]],
            ['{args.chat.additional_data_array.product}', ['additional_data' => json_encode(['product' => self::IMG])]],
            ['{args.chat.missing__or__chat.nick}', ['nick' => self::IMG]],
            ['{args.chat.email__or__chat.nick}', ['nick' => self::IMG]],
            ['{foreach=args[chat.additional_data_array]}{args.item.value}{/foreach}', ['additional_data' => json_encode([['key' => 'City', 'value' => self::IMG]])]],
            ['{args.chat.online_user.page_title}', ['online_user' => ['page_title' => self::IMG]]],
            ['{args.chat.online_user.current_page}', ['online_user' => ['current_page' => self::IMG]]],
            ['{args.chat.online_user.nick}', ['online_user' => ['online_attr_system' => json_encode(['username' => self::IMG])]]],
            ['{args.msg.msg}', [], ['msg' => 0]],
            ['{args.msg_text}', [], ['msg_text' => self::IMG]],
        ];
    }

    #[DataProvider('visitorPaths')]
    public function test_all_visitor_values_are_escaped(string $placeholder, array $attributes, array $params = []): void
    {
        if (isset($attributes['online_user'])) {
            $onlineUser = new \erLhcoreClassModelChatOnlineUser();
            foreach ($attributes['online_user'] as $attribute => $value) {
                $onlineUser->{$attribute} = $value;
            }
            $attributes['online_user'] = $onlineUser;
        }

        if (isset($params['msg'])) {
            $params['msg'] = new \erLhcoreClassModelmsg();
            $params['msg']->user_id = 0;
            $params['msg']->msg = self::IMG;
        }

        $chat = $this->chat('John', $attributes);

        $msg = $this->run_step('text', ['text' => '', 'html' => '<i>' . $placeholder . '</i>'], $chat, $params);
        $this->assertSame('<i>' . htmlspecialchars(self::IMG) . '</i>', json_decode($msg->meta_msg, true)['content']['html']['content']);
        $this->assertNoVisitorHtml($this->operatorHtml($msg, $chat));
    }

    public function test_matched_condition_value_is_escaped(): void
    {
        $chat = $this->chat('John');
        \LiveHelperChat\Helpers\Bot\MatchedConditions::setLastMatchedCondition('{args.msg.msg}', 'refund ' . self::IMG, 'refund', 'like');

        $msg = $this->run_step('text', ['text' => '', 'html' => '<i>{bot_condition.variable_value}</i>'], $chat);
        $this->assertSame('<i>refund ' . htmlspecialchars(self::IMG) . '</i>', json_decode($msg->meta_msg, true)['content']['html']['content']);
    }

    /**
     * {custom_name} is configured in back office and has its own placeholders
     */
    public function test_replaceable_variable_escapes_visitor_value(): void
    {
        $rule = new \erLhcoreClassModelCannedMsgReplace();
        $rule->identifier = 'xss_test_greeting';
        $rule->default = '<u>Dear</u> {lhc.nick}';
        $rule->conditions = '[]';
        $rule->saveThis();
        $this->cleanup[] = $rule;

        $chat = $this->chat(self::IMG);
        $msg = $this->run_step('text', ['text' => '', 'html' => '<i>{xss_test_greeting}</i>'], $chat);
        $this->assertSame('<i><u>Dear</u> ' . htmlspecialchars(self::IMG) . '</i>', json_decode($msg->meta_msg, true)['content']['html']['content']);

        $msg = $this->run_step('buttons', ['buttons' => [self::button('button', '{xss_test_greeting}')]], $this->chat('O\'Brien "x"'));
        $this->assertSame('<u>Dear</u> O\'Brien "x"', json_decode($msg->meta_msg, true)['content']['buttons_generic'][0]['content']['name']);

        $msg = $this->run_step('iframe', ['body_html' => 'x', 'payload_js_source' => 'a("{xss_test_greeting}")'], $this->chat('");alert(1);//'));
        $this->assertStringNotContainsString('");alert(1)', json_decode($msg->meta_msg, true)['content']['iframe']['payload_js_source']);
    }

    public function test_api_values_can_be_html(): void
    {
        $chat = $this->chat(self::IMG, ['chat_variables' => json_encode(['card' => '<b class="card">"Gold" card</b>'])]);
        $api = ['replace_array' => ['{content_1}' => '<em class="api">API</em>']];

        $msg = $this->run_step('text', ['text' => '', 'html' => '<div>{content_1} {lhc.var.card} {args.chat.chat_variables_array.card} {lhc.nick}</div>'], $chat, $api);

        foreach ([$this->operatorHtml($msg, $chat), $this->visitorHtml($msg, $chat)] as $html) {
            $xpath = $this->dom($html);
            $this->assertSame(1, $xpath->query('//em[@class="api"]')->length);
            $this->assertSame(2, $xpath->query('//b[@class="card"]')->length);
            $this->assertNoVisitorHtml($html);
        }

        // API response which is a [html] block itself
        $msg = $this->run_step('text_conditional', ['intro_us' => '{content_1} {lhc.nick}'], $chat, ['replace_array' => ['{content_1}' => '[html]<em class="api">API</em>[/html]']]);
        $html = $this->operatorHtml($msg, $chat);
        $this->assertSame(1, $this->dom($html)->query('//em[@class="api"]')->length);
        $this->assertNoVisitorHtml($html);

        // Meta message of the API response
        $msg = $this->run_step('text', ['text' => 'x'], $chat, ['meta_msg' => ['content' => ['html' => ['content' => '<em class="api">"API"</em> {lhc.nick}'], 'quick_replies' => [self::button('button', '{lhc.nick}')]]]]);
        $meta = json_decode($msg->meta_msg, true);
        $this->assertSame('<em class="api">"API"</em> ' . htmlspecialchars(self::IMG), $meta['content']['html']['content']);
        $this->assertSame(self::IMG, $meta['content']['quick_replies'][0]['content']['name']);
    }

    public function test_api_value_can_not_break_message_data(): void
    {
        $chat = $this->chat('John', ['chat_variables' => json_encode(['plan' => 'The "Best" plan'])]);
        $msg = $this->run_step('buttons', ['buttons' => [self::button('button', '{lhc.var.plan} {args.chat.chat_variables_array.plan}')]], $chat);

        $this->assertSame('The "Best" plan The "Best" plan', json_decode($msg->meta_msg, true)['content']['buttons_generic'][0]['content']['name']);
    }

    public function test_other_values_are_not_changed(): void
    {
        $chat = $this->chat('[VIP] {x', ['user' => (object)['name' => '<b>Operator</b>'], 'department' => false]);

        $translate = function ($message, $params = []) use ($chat) {
            return \erLhcoreClassGenericBotWorkflow::translateMessage($message, ['chat' => $chat, 'args' => []] + $params);
        };

        $this->assertSame('[VIP] {x', $translate('{lhc.nick}'));
        $this->assertSame('<b>Operator</b>', $translate('{args.chat.user.name}', ['as_html' => true]));
        $this->assertSame('%5BVIP%5D%20%7Bx', $translate('{args.chat.nick__url}', ['as_html' => true]));
        $this->assertSame('say "hi"', $translate('{args.chat.nick__not_empty__say "hi"}', ['as_html' => true]));
        $this->assertSame('{"a":"[VIP] {x"}', $translate('{"a":{args.chat.nick}}', ['as_json' => true]));
    }

    /**
     * Message is translated twice, placeholder from the nick should not be replaced in any of them
     */
    public static function placeholderNames(): array
    {
        return [['{args.chat.user.password}'], ['{lhc.email}'], ['{zz__default}'], ['{xss_test_rule}'], ['{content_1}'], ['{random_5}'], ['{foreach=args[chat.additional_data_array]}x{/foreach}'], ['[b]{x}[/b]']];
    }

    #[DataProvider('placeholderNames')]
    public function test_placeholder_in_visitor_value_is_a_text(string $name): void
    {
        $rule = new \erLhcoreClassModelCannedMsgReplace();
        $rule->identifier = 'xss_test_rule';
        $rule->default = 'rule value';
        $rule->conditions = '[]';
        $rule->saveThis();
        $this->cleanup[] = $rule;

        $chat = $this->chat($name, ['email' => 'secret@example.com', 'user' => (object)['password' => 'secret'], 'additional_data' => json_encode([['key' => 'a', 'value' => 'b']])]);
        $params = ['replace_array' => ['{content_1}' => 'secret']];

        $content = ['text' => 'A {lhc.nick} B', 'html' => '<i>{lhc.nick}</i>', 'quick_replies' => [self::button('button', '{lhc.nick}')]];
        $msg = $this->run_step('text', $content, $chat);
        $this->assertSame('A ' . $name . ' B', $msg->msg);

        $meta = json_decode($msg->meta_msg, true)['content'];
        $this->assertSame('<i>' . $name . '</i>', html_entity_decode($meta['html']['content']));
        $this->assertSame($name, $meta['quick_replies'][0]['content']['name']);

        $msg = $this->run_step('text_conditional', ['intro_us' => 'A {lhc.nick} B [html]{lhc.nick}[/html]'], $chat, $params);
        $intro = json_decode($msg->meta_msg, true)['content']['text_conditional']['intro_us'];
        $this->assertSame('A ' . $name . ' B [html]' . $name . '[/html]', html_entity_decode($intro));

        $msg = $this->run_step('typing', ['duration' => 5, 'text' => 'A {lhc.nick} B', 'delay_expose_text_1' => '{lhc.nick}'], $chat);
        $typing = json_decode($msg->meta_msg, true)['content']['typing'];
        $this->assertSame(['A ' . $name . ' B', $name], [$typing['text'], $typing['delay_expose_text_1']]);

        foreach (['buttons' => ['buttons_options' => ['message' => 'A {lhc.nick} B']], 'attribute' => ['intro_message' => 'A {lhc.nick} B', 'attr_options' => ['identifier' => 'phone']]] as $type => $content) {
            $this->assertSame('A ' . $name . ' B', $this->run_step($type, $content, $chat)->msg, $type);
        }
    }

    public function test_html_blocks_and_cycles(): void
    {
        $chat = $this->chat(self::IMG, [
            'additional_data' => json_encode([['key' => 'a', 'value' => self::IMG], ['key' => 'b', 'value' => 'B']]),
            'chat_variables' => json_encode(['cards' => [['html' => '<b>1</b>'], ['html' => '<b>2</b>']]]),
        ]);
        $translate = function ($message) use ($chat) {
            return \erLhcoreClassGenericBotWorkflow::translateMessage($message, ['chat' => $chat, 'args' => []]);
        };
        $img = htmlspecialchars(self::IMG);

        // Cycle inside a block and block inside a cycle
        $this->assertSame('[html]<i>' . $img . '</i><i>B</i>[/html]', $translate('[html]{foreach=args[chat.additional_data_array]}<i>{args.item.value}</i>{/foreach}[/html]'));
        $this->assertSame('[html]<i>' . $img . '</i>[/html][html]<i>B</i>[/html]', $translate('{foreach=args[chat.additional_data_array]}[html]<i>{args.item.value}</i>[/html]{/foreach}'));
        $this->assertSame('[html]<b>1</b><b>2</b> ' . $img . '[/html]', $translate('[html]{foreach=args[chat.chat_variables_array.cards]}{args.item.html}{/foreach} {lhc.nick}[/html]'));

        // Text outside of a block is not HTML
        $this->assertSame(self::IMG . ' [HTML]' . $img . '[/HTML] ' . self::IMG, $translate('{lhc.nick} [HTML]{lhc.nick}[/HTML] {args.chat.nick}'));
        $this->assertSame('[html]' . $img . '[html]' . $img . '[/html][/html]', $translate('[html]{lhc.nick}[html]{lhc.nick}[/html][/html]'));
    }

    /**
     * Error message from back office has visitor value and is inserted in HTML
     */
    public function test_error_message_in_html_block(): void
    {
        $group = new \erLhcoreClassModelGenericBotException();
        $group->name = 'xss test';
        $group->saveThis();
        $error = new \erLhcoreClassModelGenericBotExceptionMessage();
        $error->code = 555;
        $error->active = 1;
        $error->exception_group_id = $group->id;
        $error->message = '<u>Sorry</u> {lhc.nick}';
        $error->saveThis();
        $bot = new \erLhcoreClassModelGenericBotBot();
        $bot->name = 'xss test';
        $bot->configuration = json_encode(['exc_group_id' => $group->id]);
        $bot->saveThis();
        array_push($this->cleanup, $error, $group, $bot);

        $trigger = new \erLhcoreClassModelGenericBotTrigger();
        $trigger->id = 1;
        $trigger->bot_id = $bot->id;
        $params = ['do_not_save' => true, 'error_code' => 555, 'replace_array' => []];
        $chat = $this->chat(self::IMG);
        $expected = '[html]<p><u>Sorry</u> ' . htmlspecialchars(self::IMG) . '</p>[/html]';

        foreach ([[], ['no_reparse' => true]] as $options) {
            $msg = \erLhcoreClassGenericBotActionText::process($chat, ['content' => ['text' => '[html]<p>{error}</p>[/html]', 'attr_options' => $options]], $trigger, $params);
            $this->assertSame($expected, $msg->msg);
        }

        $msg = \erLhcoreClassGenericBotActionText_conditional::process($chat, ['content' => ['intro_us' => '[html]<p>{error}</p>[/html]', 'full_us' => '{error}']], $trigger, $params);
        $content = json_decode($msg->meta_msg, true)['content']['text_conditional'];
        $this->assertSame($expected, $content['intro_us']);
        $this->assertSame('<u>Sorry</u> ' . self::IMG, $content['full_us']);
    }

    public function test_additional_data_can_be_used_as_javascript_object(): void
    {
        $data = [['key' => 'City', 'value' => '</script>\'"`${alert(1)}']];
        $msg = $this->run_step('execute_js', ['payload' => 'var data = {args.chat.additional_data};'], $this->chat('John', ['additional_data' => json_encode($data)]));
        $payload = json_decode($msg->meta_msg, true)['content']['execute_js']['payload'];

        $this->assertSame($data, json_decode(substr($payload, 11, -1), true));
        $this->assertDoesNotMatchRegularExpression('/[<\'`$]/', $payload);
    }

    /**
     * Nick can not end the JSON string or the HTML attribute where live attribute is stored
     */
    public function test_live_attribute_command(): void
    {
        foreach (['O\'Brien', 'x","admin":"1', '&quot;,&quot;admin&quot;:&quot;1', self::IMG] as $name) {
            $chat = $this->chat($name, ['time' => time(), 'status' => \erLhcoreClassModelChat::STATUS_BOT_CHAT, 'hash' => bin2hex(random_bytes(20))]);
            $chat->id = null;
            $chat->saveThis();
            $this->cleanup[] = $chat;

            $trigger = new \erLhcoreClassModelGenericBotTrigger();
            $trigger->id = 1;
            \erLhcoreClassGenericBotActionCommand::process($chat, ['content' => ['command' => 'setliveattr', 'payload' => '["profile"]', 'payload_arg' => '{"name":"{lhc.nick}"}']], $trigger, []);

            $msg = \erLhcoreClassModelmsg::findOne(['sort' => 'id DESC', 'filter' => ['chat_id' => $chat->id]]);
            $node = $this->dom($this->visitorHtml($msg, $chat))->query('//script')->item(0);
            $this->assertSame(['attr' => ['profile'], 'data' => ['name' => $name]], json_decode($node->getAttribute('data-bot-args'), true));
        }
    }

    /**
     * Collectable step passes department id instead of parameters
     */
    public function test_params_can_be_a_number(): void
    {
        $this->assertSame('A [html]<b>x</b>[/html]', \erLhcoreClassGenericBotWorkflow::translateMessage('A [html]<b>x</b>[/html]', 0));
        $this->assertSame('A [html]<b>x</b>[/html]', \erLhcoreClassGenericBotWorkflow::translateMessage('A [html]<b>x</b>[/html]', 5));
    }
}
