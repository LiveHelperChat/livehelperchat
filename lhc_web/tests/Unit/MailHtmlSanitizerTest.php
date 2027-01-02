<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Received mail HTML is shown in back office, so it has to stay harmless after it is washed by the parsers
 * taken from Roundcube (lib/core/lhmailconv/html_parsers).
 */
class MailHtmlSanitizerTest extends LegacyTestCase
{
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function preview(string $html): string
    {
        return \erLhcoreClassMailconvHTMLParser::getHTMLPreview($html);
    }

    /**
     * @return \DOMElement[]
     */
    private function elements(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);

        return iterator_to_array($document->getElementsByTagName('*'), false);
    }

    private function element(string $html, string $tag): \DOMElement
    {
        foreach ($this->elements($html) as $element) {
            if (strtolower($element->nodeName) === $tag) {
                return $element;
            }
        }

        $this->fail('<' . $tag . '> not found in ' . $html);
    }

    public static function scriptProvider(): array
    {
        $svg = static fn($animation) => '<svg width="200" height="80"><a>' . $animation . '<text x="20" y="40">click</text></a></svg>';

        return [
            'script tag' => ['<p>a<script>alert(1)</script></p>'],
            'event handler' => ['<img src="x" onerror="alert(1)">'],
            'link' => ['<a href="javascript:alert(1)">a</a>'],
            'link with a tab' => ["<a href=\"java\tscript:alert(1)\">a</a>"],
            'animate values (CVE-2024-37383)' => [$svg('<animate attributeName="href" values="javascript:alert(1)" dur="1s" fill="freeze"/>')],
            'animate values list' => [$svg('<animate attributeName="href" values="https://example.com;javascript:alert(1)" dur="1s"/>')],
            'animate name with a space' => [$svg('<animate attributeName="href " values="javascript:alert(1)"/>')],
            'animate xlink:href (CVE-2025-68461)' => [$svg('<animate attributeName="xlink:href" values="javascript:alert(1)"/>')],
            'animate by' => [$svg('<animate attributeName="href" by="javascript:alert(1)"/>')],
            'set to' => [$svg('<set attributeName="href" to="javascript:alert(1)"/>')],
            'animate link to other site' => [$svg('<animate attributeName="href" values="https://example.com/login" fill="freeze"/>')],
            'animate style (CVE-2026-48848)' => ['<svg><animate attributeName="style" values="position:fixed;top:0"/></svg>'],
            'math' => ['<math href="javascript:alert(1)">a</math>'],
            'math child' => ['<math><mi href="javascript:alert(1)">a</mi></math>'],
            'svg use (CVE-2023-5631)' => ['<svg><use href="data:image/svg+xml;base64,' . base64_encode('<svg id="x" xmlns="http://www.w3.org/2000/svg"><image href="1" onerror="alert(1)"/></svg>') . '#x"></use></svg>'],
        ];
    }

    #[DataProvider('scriptProvider')]
    public function testScriptsAreRemoved(string $html): void
    {
        $washed = $this->preview($html);

        foreach ($this->elements($washed) as $element) {
            $this->assertNotContains(
                strtolower($element->nodeName),
                ['script', 'animate', 'animatecolor', 'animatetransform', 'set'],
                $washed
            );

            foreach ($element->attributes as $attribute) {
                $this->assertDoesNotMatchRegularExpression('/^on/i', $attribute->nodeName, $washed);
                $this->assertDoesNotMatchRegularExpression('/(javascript|vbscript)\s*:/i', $attribute->nodeValue, $washed);
            }
        }
    }

    public static function fixedPositionProvider(): array
    {
        return [
            'plain' => ['position:fixed;top:0'],
            'important' => ['position:fixed !important;top:0'],
            'important without a space (CVE-2026-35544)' => ['position:fixed!important;top:0'],
            'css variable' => ['--x:fixed;position:var(--x);top:0'],
            'css escape' => ['position:\\66ixed;top:0'],
        ];
    }

    #[DataProvider('fixedPositionProvider')]
    public function testMailCanNotUseFixedPosition(string $style): void
    {
        $washed = $this->element($this->preview('<div style="' . $style . '">a</div>'), 'div')->getAttribute('style');

        $this->assertMatchesRegularExpression('/(^|;)\s*position:\s*absolute\s*(!important)?\s*(;|$)/', $washed);
    }

    /**
     * Browser decodes numeric entities without a semicolon, `&#58 ` would become `:` and add a new declaration
     */
    public function testAmpersandInStyleIsEncoded(): void
    {
        $washed = $this->preview('<div style="color:red&amp;amp;amp;#59 position&amp;amp;amp;#58 fixed">a</div>');

        $this->assertStringContainsString('<div style="', $washed);
        $this->assertDoesNotMatchRegularExpression('/&#\d/', $washed);
    }

    /**
     * <img name="querySelector"> replaces document.querySelector
     */
    public function testNamesCanNotOverrideDocumentProperties(): void
    {
        foreach (['<img name="querySelector" src="https://example.com/a.png">' => 'img', '<input name="cookie">' => 'input'] as $html => $tag) {
            $this->assertStringStartsWith('lhc-mail-', $this->element($this->preview($html), $tag)->getAttribute('name'));
        }
    }

    public function testSvgInDataUriIsWashed(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="50" height="30" onload="alert(1)"><script>alert(1)</script><rect width="50" height="30" fill="red"/></svg>';

        foreach (['data:image/svg+xml;base64,' . base64_encode($svg), 'data:image/svg+xml,' . rawurlencode($svg)] as $src) {
            $washed = $this->element($this->preview('<img src="' . $src . '">'), 'img')->getAttribute('src');

            $this->assertStringStartsWith('data:image/svg+xml;base64,', $washed);
            $content = base64_decode(substr($washed, strlen('data:image/svg+xml;base64,')));

            $this->assertStringContainsString('<rect width="50" height="30" fill="red"', $content);
            $this->assertStringNotContainsString('alert', $content);
        }
    }

    /**
     * Print views show sender above the mail, mail must not be able to cover or restyle it
     */
    public function testPrintedMailIsIsolated(): void
    {
        $washed = $this->preview('<body style="display:none" class="a"><select><div><input></div></select></article><article>b</article></body>');

        // Mail can not close the wrapper
        $this->assertDoesNotMatchRegularExpression('/<\/?article/i', $washed);
        $this->assertMatchesRegularExpression('/<body\b/i', $washed);

        $isolated = \erLhcoreClassMailconvHTMLParser::getIsolatedHTML($washed);

        $this->assertMatchesRegularExpression('/^<article style="[^"]*position:relative;contain:paint;[^"]*">.*<\/article>$/s', $isolated);

        // Nested <body> would change <body> of the page
        $this->assertDoesNotMatchRegularExpression('/<\/?body\b/i', $isolated);
        $this->assertStringContainsString('<div style="display: none" class="lhc-mail-a">', $isolated);
    }

    public function testPrintViewsIsolateMail(): void
    {
        foreach (['mailprint', 'mailprintconversation'] as $template) {
            $content = file_get_contents(self::$legacyBasePath . '/design/defaulttheme/tpl/lhmailconv/' . $template . '.tpl.php');

            $this->assertSame(1, substr_count($content, 'body_front'), $template);
            $this->assertMatchesRegularExpression('/getIsolatedHTML\(\$\w+->body_front\)/', $content, $template);
        }
    }

    /**
     * SVG attachments are not washed, <use> would copy their elements to the page. `cid:` is already replaced with
     * a back office URL when mail is washed
     */
    public function testSvgUseCanReferenceOnlyTheSameMail(): void
    {
        foreach ([
            'https://example.com/site_admin/mailconv/inlinedownload/1/2#x',
            '/site_admin/mailconv/inlinedownload/1/2#x',
            '//example.com/a.svg#x',
            ' https://example.com/a.svg#x',
            'cid:image#x',
            self::PNG . '#x',
        ] as $href) {
            foreach (['href', 'xlink:href'] as $attribute) {
                $washed = $this->preview('<svg><use ' . $attribute . '="' . $href . '"></use></svg>');

                $this->assertFalse($this->element($washed, 'use')->hasAttribute($attribute), $washed);
            }
        }

        $washed = $this->preview('<svg><defs><g id="icon"><rect width="9" height="9"/></g></defs><use href="#icon"/></svg>');
        $this->assertSame('#' . $this->element($washed, 'g')->getAttribute('id'), $this->element($washed, 'use')->getAttribute('href'));

        // Images are still shown, scripts are not executed in them
        $image = 'https://example.com/site_admin/mailconv/inlinedownload/1/2';
        $this->assertSame($image, $this->element($this->preview('<svg><image href="' . $image . '"/></svg>'), 'image')->getAttribute('href'));
        $this->assertSame($image, $this->element($this->preview('<img src="' . $image . '">'), 'img')->getAttribute('src'));
    }

    public function testRegularMailIsNotChanged(): void
    {
        $washed = $this->preview('<table width="600"><tr><td style="padding:10px 20px;background:#f5f5f5 url(\'https://example.com/bg.png?a=1&amp;b=2\') no-repeat">'
            . 'Labas, ąčę &amp; co <a href="https://example.com/?a=1&amp;b=2" title="A &amp; B">Buy</a> <img src="' . self::PNG . '" alt="logo"></td></tr></table>');

        $this->assertStringContainsString('Labas, ąčę &amp; co', $washed);
        $this->assertSame('600', $this->element($washed, 'table')->getAttribute('width'));
        $this->assertSame('padding: 10px 20px; background: #f5f5f5 url(https://example.com/bg.png?a=1&b=2) no-repeat', $this->element($washed, 'td')->getAttribute('style'));

        $link = $this->element($washed, 'a');
        $this->assertSame('https://example.com/?a=1&b=2', $link->getAttribute('href'));
        $this->assertSame('A & B', $link->getAttribute('title'));
        $this->assertSame('_blank', $link->getAttribute('target'));

        $image = $this->element($washed, 'img');
        $this->assertSame(self::PNG, $image->getAttribute('src'));
        $this->assertSame('logo', $image->getAttribute('alt'));
    }

    public function testReferencesPointToPrefixedIds(): void
    {
        $washed = $this->preview('<a href="#part">go</a><h2 id="part">Part</h2><svg><defs><linearGradient id="g"></linearGradient></defs><rect fill="url(#g)" width="20" height="20"/></svg>');

        $this->assertSame('#' . $this->element($washed, 'h2')->getAttribute('id'), $this->element($washed, 'a')->getAttribute('href'));
        $this->assertSame('url(#' . $this->element($washed, 'lineargradient')->getAttribute('id') . ')', $this->element($washed, 'rect')->getAttribute('fill'));
    }
}
