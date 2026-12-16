<?php

namespace Tests\Unit;

/**
 * Tests for stripping [html] and [html_snippet] BBCode in visitor inputs,
 * offline request saving, incoming webhooks, and BBCode callbacks.
 *
 * Migrated from the standalone lhc_web/tests/OfflineRequestHtmlBBCodeTest.php
 * suite to PHPUnit. The legacy classes under test are loaded by LegacyTestCase.
 */
class OfflineRequestHtmlBBCodeTest extends LegacyTestCase
{
    /** @var array<\erLhcoreClassModelChat> */
    private array $createdChats = [];

    /** @var array<\erLhcoreClassModelChatFile> */
    private array $createdFiles = [];

    /** @var bool */
    private bool $hadOfflineConfigCache = false;

    /** @var mixed */
    private $previousOfflineConfigCache = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$legacyBasePath) {
            chdir(self::$legacyBasePath);

            $sys = \erLhcoreClassSystem::instance();
            if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
                $sys->SiteDir = self::$legacyBasePath . '/';
            }
            if (empty($sys->Language)) {
                $sys->Language = 'en_EN';
            }
        }

        $this->createdChats = [];
        $this->createdFiles = [];

        $cacheKey = 'lhc_erLhcoreClassModelChatConfigoffline_settings';
        $this->hadOfflineConfigCache = array_key_exists($cacheKey, $GLOBALS);
        $this->previousOfflineConfigCache = $this->hadOfflineConfigCache ? $GLOBALS[$cacheKey] : null;

        $offlineConfig = new \erLhcoreClassModelChatConfig();
        $offlineConfig->identifier = 'offline_settings';
        $offlineConfig->value = serialize([]);
        $GLOBALS[$cacheKey] = $offlineConfig;
    }

    protected function tearDown(): void
    {
        foreach ($this->createdChats as $chat) {
            if (!empty($chat->id)) {
                $messages = \erLhcoreClassModelmsg::getList([
                    'filter' => ['chat_id' => $chat->id],
                    'limit' => false,
                ]);
                foreach ($messages as $message) {
                    $message->removeThis();
                }
                $chat->removeThis();
            }
        }
        $this->createdChats = [];

        foreach ($this->createdFiles as $file) {
            if (!empty($file->id)) {
                $file->removeThis();
            }
        }
        $this->createdFiles = [];

        $cacheKey = 'lhc_erLhcoreClassModelChatConfigoffline_settings';
        if ($this->hadOfflineConfigCache) {
            $GLOBALS[$cacheKey] = $this->previousOfflineConfigCache;
        } else {
            unset($GLOBALS[$cacheKey]);
        }

        parent::tearDown();
    }

    /**
     * Fetch messages saved for a chat in insertion order.
     *
     * @return array<\erLhcoreClassModelmsg>
     */
    private function getChatMessages(int $chatId): array
    {
        return array_values(\erLhcoreClassModelmsg::getList([
            'filter' => ['chat_id' => $chatId],
            'sort' => 'id ASC',
            'limit' => false,
        ]));
    }

    // -----------------------------------------------------------------------
    // 1. Unit tests for erLhcoreClassChatValidator::stripHtmlBBCode()
    // -----------------------------------------------------------------------
    public function test_strip_html_bbcode()
    {
        $cases = [
            ['Plain text message', 'Plain text message', 'leaves plain text untouched'],
            ['[b]Bold[/b] and [i]italic[/i]', '[b]Bold[/b] and [i]italic[/i]', 'preserves safe BBCode tags'],
            ['', '', 'empty string stays empty'],
            ['Hello [html]<script>alert(1)</script>[/html] world', 'Hello  world', 'strips [html]...[/html] block'],
            ['[html]<img src=x onerror=alert(1)>[/html]', '', 'strips entire [html] payload'],
            ["Before\n[HTML]<svg\nonload=alert(1)>[/HTML]\nAfter", "Before\n\nAfter", 'strips case-insensitive multiline [HTML] block'],
            ['Test [html_snippet]12[/html_snippet] end', 'Test  end', 'strips [html_snippet]...[/html_snippet] block'],
            ['Test [HTML_SNIPPET]12[/HTML_SNIPPET] end', 'Test  end', 'strips uppercase [HTML_SNIPPET] block'],
            ['[ht[html][/html]ml]<img src=x onerror=alert(1)>[/ht[html][/html]ml]', '', 'strips nested obfuscated [html] block'],
            ['[ht[html]ml]<img src=x onerror=alert(1)>[/ht[/html]ml]', '', 'strips nested single-tag obfuscation'],
            ["[html][html]<img src=x onerror=document.head.appendChild(Object.assign(document.createElement('script'),{src:'//example.com/sript.js'}))>[/html][/html]", '', 'strips double-wrapped [html][html]...[/html][/html] payload'],
            ['[html]<img src=x onerror=alert(1)>', '<img src=x onerror=alert(1)>', 'strips unclosed opening [html] tag'],
            ['hello [/html] world', 'hello  world', 'strips stray closing [/html] tag'],
            ['hello [html_snippet] world [/html_snippet]', 'hello ', 'strips [html_snippet] pair even with text inside'],
            ['hello [html_snippet] world', 'hello  world', 'strips unclosed [html_snippet] tag'],
            [null, null, 'returns null unchanged'],
            [123, 123, 'returns int unchanged'],
        ];

        foreach ($cases as [$input, $expected, $label]) {
            $this->assertSame($expected, \erLhcoreClassChatValidator::stripHtmlBBCode($input), $label);
        }
    }

    // -----------------------------------------------------------------------
    // 2. Integration-style tests for erLhcoreClassChatValidator::saveOfflineRequest()
    // -----------------------------------------------------------------------
    public function test_save_offline_request_strips_html_bbcode_from_fields_and_question()
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->nick = 'Alice [html]<script>alert("nick")</script>[/html]';
        $chat->phone = '12345 [html]<img src=x onerror=alert("phone")>[/html]';
        $chat->email = 'alice@example.com';
        $chat->additional_data = 'Note: [html_snippet]99[/html_snippet] [html]<b>raw</b>[/html]';
        $inputData = (object)['email' => 'alice@example.com', 'has_file' => false];

        $saved = \erLhcoreClassChatValidator::saveOfflineRequest([
            'chat' => $chat,
            'input_data' => $inputData,
            'question' => 'Need help [html]<img src=x onerror=alert(1)>[/html] please [html_snippet]1[/html_snippet]',
        ]);
        $this->createdChats[] = $chat;

        $this->assertTrue($saved, 'saveOfflineRequest returns true');

        $savedMessages = $this->getChatMessages((int)$chat->id);
        $this->assertSame(2, count($savedMessages), 'saves offline body message and status notice');

        $bodyMsg = $savedMessages[0]->msg;
        $this->assertFalse(stripos($bodyMsg, '[html]') !== false, 'saved offline message contains no [html] tag');
        $this->assertFalse(stripos($bodyMsg, '[/html]') !== false, 'saved offline message contains no [/html] tag');
        $this->assertFalse(stripos($bodyMsg, '[html_snippet]') !== false, 'saved offline message contains no [html_snippet] tag');
        $this->assertFalse(strpos($bodyMsg, 'onerror=alert') !== false, 'saved offline message strips injected HTML payload');
        $this->assertTrue(strpos($bodyMsg, '[b]Visitor query[/b]:') !== false, 'preserves default [b] BBCode formatting');
        $this->assertTrue(strpos($bodyMsg, 'Need help  please') !== false, 'preserves legitimate visitor question text');
    }

    public function test_save_offline_request_strips_split_tags_across_fields()
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->nick = '[/html] Bob';
        $chat->phone = '555';
        $chat->email = 'bob@example.com';
        $inputData = (object)['email' => 'bob@example.com', 'has_file' => false];

        \erLhcoreClassChatValidator::saveOfflineRequest([
            'chat' => $chat,
            'input_data' => $inputData,
            'question' => 'Hello [html]<img src=x onerror=alert(1)>',
        ]);
        $this->createdChats[] = $chat;

        $savedMessages = $this->getChatMessages((int)$chat->id);
        $this->assertSame(2, count($savedMessages), 'split-tag offline request saves message');

        $bodyMsg = $savedMessages[0]->msg;
        $this->assertFalse(stripos($bodyMsg, '[html]') !== false, 'split-tag attack leaves no [html] tag');
        $this->assertFalse(stripos($bodyMsg, '[/html]') !== false, 'split-tag attack leaves no [/html] tag');
    }

    public function test_save_offline_request_strips_nested_obfuscated_tag()
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->nick = 'Charlie';
        $inputData = (object)['email' => 'charlie@example.com', 'has_file' => false];

        \erLhcoreClassChatValidator::saveOfflineRequest([
            'chat' => $chat,
            'input_data' => $inputData,
            'question' => 'Hi [ht[html][/html]ml]<img src=x onerror=alert(1)>[/ht[html][/html]ml] there',
        ]);
        $this->createdChats[] = $chat;

        $savedMessages = $this->getChatMessages((int)$chat->id);
        $this->assertSame(2, count($savedMessages), 'nested obfuscated tag offline request saves message');

        $bodyMsg = $savedMessages[0]->msg;
        $this->assertFalse(stripos($bodyMsg, '[html]') !== false, 'nested obfuscated tag leaves no [html]');
        $this->assertFalse(strpos($bodyMsg, 'onerror=alert(1)') !== false, 'nested obfuscated payload is removed');
        $this->assertTrue(strpos($bodyMsg, 'Hi  there') !== false, 'surrounding text is preserved');
    }

    public function test_save_offline_request_with_only_html_question_saves_no_messages()
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->nick = 'Dave';
        $inputData = (object)['email' => 'dave@example.com', 'has_file' => false];

        \erLhcoreClassChatValidator::saveOfflineRequest([
            'chat' => $chat,
            'input_data' => $inputData,
            'question' => '   [html]<script>alert(1)</script>[/html]   ',
        ]);
        $this->createdChats[] = $chat;

        $savedMessages = $this->getChatMessages((int)$chat->id);
        $this->assertSame(0, count($savedMessages), 'question containing only [html] block saves no message');
    }

    // -----------------------------------------------------------------------
    // 3. hasHtmlBBCode() and webhook stripHtmlBBCode()
    // -----------------------------------------------------------------------
    public function test_has_html_bbcode_and_webhook_strip_html_bbcode()
    {
        $this->assertTrue(\erLhcoreClassChatValidator::hasHtmlBBCode('[html]<b>x</b>[/html]'), 'detects [html]');
        $this->assertTrue(\erLhcoreClassChatValidator::hasHtmlBBCode('[HTML]x[/HTML]'), 'detects uppercase [HTML]');
        $this->assertTrue(\erLhcoreClassChatValidator::hasHtmlBBCode('hello [html_snippet]5[/html_snippet]'), 'detects [html_snippet]');
        $this->assertTrue(\erLhcoreClassChatValidator::hasHtmlBBCode('stray [/HTML_SNIPPET]'), 'detects stray closing [/HTML_SNIPPET]');
        $this->assertFalse(\erLhcoreClassChatValidator::hasHtmlBBCode('[b]bold[/b] html plain text'), 'does not flag plain text containing word html');
        $this->assertFalse(\erLhcoreClassChatValidator::hasHtmlBBCode(''), 'does not flag empty string');

        $webhookSanitized = \erLhcoreClassChatWebhookIncoming::stripHtmlBBCode([
            'text' => 'Hi [ht[html]ml]<img src=x onerror=alert(1)>[/ht[/html]ml]!',
            'count' => 7,
        ]);
        $this->assertSame('Hi <img src=x onerror=alert(1)>!', $webhookSanitized['text'], 'webhook stripHtmlBBCode removes nested obfuscated [html] wrapper tags');
        $this->assertSame(7, $webhookSanitized['count'], 'webhook stripHtmlBBCode leaves non-string values intact');
    }

    // -----------------------------------------------------------------------
    // 4. erLhcoreClassBBCode callbacks (_make_button_action, _make_url_embed_image)
    // -----------------------------------------------------------------------
    public function test_bbcode_callbacks()
    {
        $btnHtml = \erLhcoreClassBBCode::_make_button_action([
            '[button_action=x\');alert(1);//]Click[/button_action]',
            "x');alert(1);//",
            'Click',
        ]);
        $this->assertTrue(
            strpos($btnHtml, "lhinst.buttonAction(\$(this),'xalert1')") !== false,
            '_make_button_action strips characters outside identifier set from payload'
        );

        $btnBackslash = \erLhcoreClassBBCode::_make_button_action([
            '[button_action=x\\\');alert(1);//]Click[/button_action]',
            "x\\');alert(1);//",
            'Click',
        ]);
        $this->assertTrue(
            strpos($btnBackslash, "lhinst.buttonAction(\$(this),'xalert1')") !== false,
            '_make_button_action strips backslash and single quote from payload'
        );

        $btnTraversal = \erLhcoreClassBBCode::_make_button_action([
            '[button_action=../../user/delete/1]Click[/button_action]',
            '../../user/delete/1',
            'Click',
        ]);
        $this->assertTrue(
            strpos($btnTraversal, "lhinst.buttonAction(\$(this),'....userdelete1')") !== false,
            '_make_button_action does not allow path separators in payload'
        );

        $btnValid = \erLhcoreClassBBCode::_make_button_action([
            '[button_action=send_manual_message]Send[/button_action]',
            'send_manual_message',
            'Send',
        ]);
        $this->assertTrue(
            strpos($btnValid, "lhinst.buttonAction(\$(this),'send_manual_message')") !== false,
            '_make_button_action keeps valid identifier payloads'
        );

        $imgJs = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('[img=javascript:alert(1)]https://example.com/a.png[/img]'), ['sender' => 0]);
        $this->assertFalse(stripos($imgJs, 'javascript:') !== false, '_make_url_embed_image rejects javascript: href');

        $imgRel = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('[img=example.com/page]https://example.com/a.png[/img]'), ['sender' => 0]);
        $this->assertTrue(strpos($imgRel, 'href="https://example.com/page"') !== false, '_make_url_embed_image emits esc_url() sanitized href');

        $nestedVisitor = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('Hi [ht[html][/html]ml]<img src=x onerror=alert(1)>[/ht[html][/html]ml]'), ['sender' => 0]);
        $this->assertFalse(strpos($nestedVisitor, '<img') !== false, 'make_clickable strips nested [html] for visitor messages');
        $this->assertSame('Hi', trim($nestedVisitor), 'make_clickable preserves surrounding text for visitor messages');

        $doubleWrappedPayload = "[html][html]<img src=x onerror=document.head.appendChild(Object.assign(document.createElement('script'),{src:'//example.com/sript.js'}))>[/html][/html]";
        $doubleWrappedVisitor = \erLhcoreClassBBCode::make_clickable(htmlspecialchars($doubleWrappedPayload), ['sender' => 0]);
        $this->assertFalse(strpos($doubleWrappedVisitor, '<img') !== false, 'make_clickable strips double-wrapped [html][html] payload for visitor messages');
        $this->assertFalse(stripos($doubleWrappedVisitor, '[html]') !== false, 'make_clickable leaves no [html] tag for double-wrapped payload');
        $this->assertSame('', trim($doubleWrappedVisitor), 'make_clickable returns empty string for double-wrapped [html][html] payload');
    }

    // -----------------------------------------------------------------------
    // 5. BBCode security audit regression tests
    // -----------------------------------------------------------------------

    /**
     * Audit #1: $plainHash placeholder injection into HTML attributes / onclick handlers.
     */
    public function test_plain_hash_placeholder_injection_is_blocked()
    {
        $payloads = [
            "[button_action=[plain]');alert(1);//[/plain]]Click[/button_action]",
            "[button_action=`');alert(1);//`]Click[/button_action]",
            '[button_action=[code]x[/code] attr]Click[/button_action]',
        ];

        foreach ($payloads as $payload) {
            $rendered = \erLhcoreClassBBCode::make_clickable(htmlspecialchars($payload), ['sender' => 0]);
            $this->assertStringNotContainsString("');alert(1)", $rendered, 'placeholder injection must not break out of onclick: ' . $payload);
            $this->assertStringNotContainsString('<code>', $rendered, 'code tag must not be injected into onclick: ' . $payload);
            $this->assertStringNotContainsString("\x02LHCPH", $rendered, 'raw placeholder token must not leak: ' . $payload);
        }

        $urlWithCode = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('https://example.com/[code]x[/code]'), ['sender' => 0]);
        $this->assertStringNotContainsString('href="https://example.com/<code>', $urlWithCode, 'code placeholder must not be restored inside href attribute');
        $this->assertStringNotContainsString("\x02LHCPH", $urlWithCode, 'raw placeholder token must not leak in URL');

        // Legitimate regressions: [plain] and [code] inside [url] link text still render
        $urlWithPlain = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('[url=https://example.com][plain]Click[/plain][/url]'), ['sender' => 0]);
        $this->assertStringContainsString('href="https://example.com"', $urlWithPlain, 'valid [url][plain] preserves href');
        $this->assertStringContainsString('>Click</a>', $urlWithPlain, 'valid [url][plain] restores inner text');

        $urlWithCodeText = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('[url=https://example.com][code]x[/code][/url]'), ['sender' => 0]);
        $this->assertStringContainsString('href="https://example.com"', $urlWithCodeText, 'valid [url][code] preserves href');
        $this->assertStringContainsString('<code>x</code>', $urlWithCodeText, 'valid [url][code] restores inner code block');
    }

    /**
     * Audit #2: Cross-tag attribute splicing via [file=...] and [survey=...].
     */
    public function test_cross_tag_attribute_splicing_via_file_and_survey_is_blocked()
    {
        $payloads = [
            "[button_action=x[file=0]a[/button_action]]');alert(1);//[button_action=y]b[/button_action]",
            "[button_action=x[survey=0]a[/button_action]]');alert(1);//[button_action=y]b[/button_action]",
        ];

        foreach ($payloads as $payload) {
            $rendered = \erLhcoreClassBBCode::make_clickable(htmlspecialchars($payload), ['sender' => 0]);
            $this->assertSame(2, substr_count($rendered, '</button>'), 'both buttons remain closed for: ' . $payload);
            $this->assertDoesNotMatchRegularExpression('/onclick="[^"]*alert\(1\)/i', $rendered, 'alert(1) must not be spliced into onclick: ' . $payload);

            $plainRendered = \erLhcoreClassBBCodePlain::make_clickable(htmlspecialchars($payload), ['sender' => 0]);
            $this->assertDoesNotMatchRegularExpression('/onclick="[^"]*alert\(1\)/i', $plainRendered, 'plain BBCode must not splice into onclick: ' . $payload);
        }
    }

    /**
     * Audit #3: lhchat/htmlbbcodeenabled bypass via [html] tag reassembly.
     */
    public function test_html_bbcode_reassembly_bypass_is_blocked()
    {
        $reassemblyPayloads = [
            '[ht[loc]x[/loc]ml]<b>injected</b>[/ht[loc]x[/loc]ml]',
            '[ht[img][/img]ml]<b>injected</b>[/ht[img][/img]ml]',
        ];

        foreach ($reassemblyPayloads as $payload) {
            $rendered = \erLhcoreClassBBCode::make_clickable(htmlspecialchars($payload), ['sender' => 1]);
            $this->assertStringNotContainsString('<b>injected</b>', $rendered, 'erLhcoreClassBBCode must not reassemble [html] for: ' . $payload);

            $plainRendered = \erLhcoreClassBBCodePlain::make_clickable(htmlspecialchars($payload), ['sender' => 1]);
            $this->assertStringNotContainsString('<b>injected</b>', $plainRendered, 'erLhcoreClassBBCodePlain must not reassemble [html] for: ' . $payload);
        }

        $submessages = \erLhcoreClassBBCode::makeSubmessages(
            '[ht[translation][img]https://example.com/a.png[/img][/translation]ml]<b>injected</b>[/ht[translation][img]https://example.com/a.png[/img][/translation]ml]',
            ['sender' => 1]
        );
        $joined = '';
        foreach ($submessages as $sub) {
            $joined .= isset($sub['body']) ? $sub['body'] : '';
        }
        $this->assertStringNotContainsString('<b>injected</b>', $joined, 'makeSubmessages must not reassemble [html] via [translation]');
    }

    /**
     * Audit #4 & #9: Removed [paypal] and [youtube] tags do not render forms/iframes or throw TypeError.
     */
    public function test_paypal_and_youtube_removed_tags_do_not_render_or_throw()
    {
        $paypalPayloads = [
            '[paypal]"a/attr=val><tag>"@example.com[/paypal]',
            '[paypal]test@example.com[/paypal]',
        ];

        foreach ($paypalPayloads as $payload) {
            $rendered = \erLhcoreClassBBCode::make_clickable(htmlspecialchars($payload), ['sender' => 1]);
            $this->assertStringNotContainsString('<form', $rendered, 'erLhcoreClassBBCode must not render paypal form');
            $this->assertStringNotContainsString('name="business"', $rendered, 'erLhcoreClassBBCode must not render paypal business input');

            $plainRendered = \erLhcoreClassBBCodePlain::make_clickable($payload, ['sender' => 1]);
            $this->assertStringNotContainsString('<form', $plainRendered, 'erLhcoreClassBBCodePlain must not render paypal form');
            $this->assertStringNotContainsString('name="business"', $plainRendered, 'erLhcoreClassBBCodePlain must not render paypal business input');
        }

        $youtubePayloads = [
            '[youtube]https://youtube.com/watch?v[]=1[/youtube]',
            '[youtube]https://evil-youtube.com/watch?v=dQw4w9WgXcQ[/youtube]',
        ];

        foreach ($youtubePayloads as $payload) {
            $rendered = \erLhcoreClassBBCode::make_clickable(htmlspecialchars($payload), ['sender' => 1]);
            $this->assertStringNotContainsString('<iframe', $rendered, 'erLhcoreClassBBCode must not render youtube iframe');

            $plainRendered = \erLhcoreClassBBCodePlain::make_clickable(htmlspecialchars($payload), ['sender' => 1]);
            $this->assertStringNotContainsString('<iframe', $plainRendered, 'erLhcoreClassBBCodePlain must not render youtube iframe');
        }
    }

    /**
     * Audit #5: <script> stripping when render_js is false or unset (both classes).
     */
    public function test_script_stripping_when_render_js_is_false()
    {
        $payloads = [
            '[html]<script>alert(1)</script >[/html]',
            '[html]<scr<script></script>ipt>alert(1)</script>[/html]',
            '[html]<script src="//evil.example/x.js">[/html]',
        ];

        foreach ($payloads as $payload) {
            $rendered = \erLhcoreClassBBCode::make_clickable(htmlspecialchars($payload), ['sender' => 1, 'render_js' => false]);
            $this->assertStringNotContainsStringIgnoringCase('<script', $rendered, 'erLhcoreClassBBCode strips <script> for: ' . $payload);
            $this->assertStringNotContainsString('alert(1)', $rendered, 'erLhcoreClassBBCode strips script body for: ' . $payload);

            $plainRendered = \erLhcoreClassBBCodePlain::make_clickable(htmlspecialchars($payload), ['sender' => 1, 'render_js' => false]);
            $this->assertStringNotContainsStringIgnoringCase('<script', $plainRendered, 'erLhcoreClassBBCodePlain strips <script> for: ' . $payload);
            $this->assertStringNotContainsString('alert(1)', $plainRendered, 'erLhcoreClassBBCodePlain strips script body for: ' . $payload);
        }
    }

    /**
     * Audit #6: URL whitelist bypass in obfuscateLinks().
     */
    public function test_obfuscate_links_whitelist_bypass_is_blocked()
    {
        $whitelist = ['allowed.com'];
        $placeholder = '[URL]';

        // Bypass attempts must be obfuscated
        $this->assertSame($placeholder, \erLhcoreClassBBCode::obfuscateLinks('https://allowed.com@other.example/path', $whitelist, $placeholder), 'userinfo @ bypass is obfuscated');
        $this->assertSame($placeholder, \erLhcoreClassBBCode::obfuscateLinks('https://allowed.com\\@other.example/path', $whitelist, $placeholder), 'backslash authority bypass is obfuscated');
        $this->assertSame($placeholder, \erLhcoreClassBBCode::obfuscateLinks('https://2130706433/allowed.com', $whitelist, $placeholder), 'numeric host with allowed domain in path is obfuscated');

        // Legitimate whitelisted URLs remain untouched
        $this->assertSame('https://allowed.com/page', \erLhcoreClassBBCode::obfuscateLinks('https://allowed.com/page', $whitelist, $placeholder), 'exact whitelisted host is allowed');
        $this->assertSame('https://www.allowed.com/page', \erLhcoreClassBBCode::obfuscateLinks('https://www.allowed.com/page', $whitelist, $placeholder), 'www subdomain of whitelisted host is allowed');
        $this->assertSame('https://sub.allowed.com/page', \erLhcoreClassBBCode::obfuscateLinks('https://sub.allowed.com/page', $whitelist, $placeholder), 'subdomain of whitelisted host is allowed');
    }

    /**
     * Audit #7: Markdown link conversion must not leak unescaped quotes after htmlspecialchars().
     */
    public function test_markdown_link_conversion_does_not_leak_unescaped_quotes()
    {
        $malformed = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('[](https://example.com/]x[/url])'), ['sender' => 0]);
        $this->assertStringNotContainsString('[url="', $malformed, 'malformed markdown link must not rewrite into raw [url="...');

        $valid = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('[Example](https://example.com/page)'), ['sender' => 0]);
        $this->assertStringContainsString('href="https://example.com/page"', $valid, 'valid markdown link renders href');
        $this->assertStringContainsString('>Example</a>', $valid, 'valid markdown link renders link text');
    }

    /**
     * Audit #8: Strict security_hash comparison (hash_equals) & escaped file metadata.
     */
    public function test_file_security_hash_strict_comparison_and_escaped_metadata()
    {
        $file = new \erLhcoreClassModelChatFile();
        $file->name = 'audit_test_file';
        $file->upload_name = 'report.pdf';
        $file->size = 123;
        $file->type = 'application/pdf';
        $file->file_path = 'var/storage/';
        $file->extension = 'pdf"<b>';
        $file->chat_id = 0;
        $file->user_id = 0;
        $file->date = time();
        $file->saveThis();
        $this->createdFiles[] = $file;

        $id = (int)$file->id;
        $validHash = $file->security_hash;

        // Wrong hash must be rejected in both classes
        $wrongHash = \erLhcoreClassBBCode::make_clickable(htmlspecialchars("[file={$id}_0e999999999999999999999999999999]"), ['sender' => 0]);
        $this->assertStringNotContainsString('downloadfile', $wrongHash, 'erLhcoreClassBBCode rejects mismatched security_hash');

        $wrongHashPlain = \erLhcoreClassBBCodePlain::make_clickable(htmlspecialchars("[file={$id}_0e999999999999999999999999999999]"), ['sender' => 0]);
        $this->assertStringNotContainsString('downloadfile', $wrongHashPlain, 'erLhcoreClassBBCodePlain rejects mismatched security_hash');

        // Missing hash must be rejected
        $missingHash = \erLhcoreClassBBCode::make_clickable(htmlspecialchars("[file={$id}]"), ['sender' => 0]);
        $this->assertStringNotContainsString('downloadfile', $missingHash, 'missing security_hash is rejected');

        // Exact matching hash renders download link with escaped extension
        $validFile = \erLhcoreClassBBCode::make_clickable(htmlspecialchars("[file={$id}_{$validHash}]"), ['sender' => 0]);
        $this->assertStringContainsString('downloadfile/' . $id . '/' . $validHash, $validFile, 'exact security_hash renders download link');
        $this->assertStringNotContainsString('"<b>', $validFile, 'file extension is HTML-escaped');

        // Audio file type attribute is HTML-escaped
        $audioFile = new \erLhcoreClassModelChatFile();
        $audioFile->name = 'audit_test_audio';
        $audioFile->upload_name = 'clip.mp3';
        $audioFile->size = 123;
        $audioFile->type = 'audio/mpeg" onmouseover="alert(1)';
        $audioFile->file_path = 'var/storage/';
        $audioFile->extension = 'mp3';
        $audioFile->chat_id = 0;
        $audioFile->user_id = 0;
        $audioFile->date = time();
        $audioFile->saveThis();
        $this->createdFiles[] = $audioFile;

        $audioRendered = \erLhcoreClassBBCode::make_clickable(htmlspecialchars("[file={$audioFile->id}_{$audioFile->security_hash}]"), ['sender' => 0]);
        $this->assertStringContainsString('<audio', $audioRendered, 'audio file renders audio element');
        $this->assertStringNotContainsString('" onmouseover="', $audioRendered, 'file type attribute is HTML-escaped');
    }

    /**
     * Audit #10: Defense-in-depth hardening (esc_url, _make_link_trigger, {msg_id}, _make_url_clickable_cb).
     */
    public function test_defense_in_depth_hardening()
    {
        $this->assertSame('', \erLhcoreClassBBCode::esc_url('%0d'), 'erLhcoreClassBBCode::esc_url handles %0d without warning');
        $this->assertSame('', \erLhcoreClassBBCodePlain::esc_url('%0d'), 'erLhcoreClassBBCodePlain::esc_url handles %0d without warning');

        $triggerHtml = \erLhcoreClassBBCode::_make_link_trigger(['[link_trigger=12abc]Go[/link_trigger]', '12abc', 'Go']);
        $this->assertStringContainsString('data-payload="12"', $triggerHtml, '_make_link_trigger casts payload to int');
        $this->assertStringContainsString('updateTriggerClicked("12",', $triggerHtml, '_make_link_trigger uses int payload in onclick');

        $badMsgIdRendered = \erLhcoreClassBBCode::make_clickable(
            htmlspecialchars('[link_trigger=5]Go[/link_trigger]'),
            ['sender' => 1, 'msg_id' => '99"><script>']
        );
        $this->assertStringNotContainsString('<script>', $badMsgIdRendered, 'non-numeric {msg_id} does not allow HTML injection');

        $goodMsgIdRendered = \erLhcoreClassBBCode::make_clickable(
            htmlspecialchars('[link_trigger=5]Go[/link_trigger]'),
            ['sender' => 1, 'msg_id' => '99']
        );
        $this->assertStringContainsString('data-id="99"', $goodMsgIdRendered, 'numeric {msg_id} is substituted as int');

        $multiLt = \erLhcoreClassBBCode::make_clickable(htmlspecialchars('https://example.com<a><b>'), ['sender' => 0]);
        $this->assertStringContainsString('&lt;a&gt;&lt;b&gt;', $multiLt, '_make_url_clickable_cb preserves multiple &lt; separators');
    }
}
