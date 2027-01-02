<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Replies quote the mail we have sent together with its tracking pixel. It has to be removed during import, otherwise
 * operator sees a missing file and opening the conversation marks our mail as opened.
 */
class MailTrackingPixelTest extends LegacyTestCase
{
    private const HASH = '838ae94dd4daac4cd016cd731511b60010b13924';
    private const URL = 'https://chat.example.com/mailconv/tpx/' . self::HASH;

    public static function pixelProvider(): array
    {
        return [
            'as we send it' => ['<img src="' . self::URL . '" />'],
            'Outlook, without closing slash' => ['<img src="' . self::URL . '">'],
            'without space before slash' => ['<img src="' . self::URL . '"/>'],
            'single quotes' => ["<img src='" . self::URL . "'>"],
            'upper case' => ['<IMG SRC="' . self::URL . '">'],
            'other attributes' => ['<img data-imagetype="External" alt="" src="' . self::URL . '" width="1" class="x">'],
            'attributes in new lines' => ["<img\r\n src=\"" . self::URL . "\"\r\n alt=\"\">"],
            'Gmail image proxy' => ['<img src="https://ci3.googleusercontent.com/meips/ABC=s0-d-e1-ft#' . self::URL . '" class="CToWUd">'],
            'installation in a directory' => ['<img src="https://example.com/lhc_web/index.php/mailconv/tpx/' . self::HASH . '">'],
        ];
    }

    #[DataProvider('pixelProvider')]
    public function testPixelIsRemovedFromHtml(string $pixel): void
    {
        $this->assertSame(
            '<p>Regards</p><p>John</p></div>',
            \erLhcoreClassMailconvParser::cleanupMailBody('<p>Regards</p><p>John</p>' . $pixel . '</div>')
        );
    }

    public function testPixelWeGenerateIsRemoved(): void
    {
        $body = \erLhcoreClassMailconvValidator::generatePixel('<p>Hello</p>', self::HASH);

        $this->assertStringContainsString(self::HASH, $body);
        $this->assertStringNotContainsString('<img', \erLhcoreClassMailconvParser::cleanupMailBody($body));
    }

    public function testPixelIsRemovedFromText(): void
    {
        $this->assertSame("Regards\n\n", \erLhcoreClassMailconvParser::cleanupMailBody("Regards\n\n[" . self::URL . ']'));
    }

    public function testOtherImagesAreNotChanged(): void
    {
        $before = '<img src="cid:logo@example.com"><img src="https://example.com/a.png" alt="a" />';
        $after = '<img src=""><img src="https://example.com/mailconv/tpx/short">';

        $this->assertSame(
            $before . $after,
            \erLhcoreClassMailconvParser::cleanupMailBody($before . '<img src="' . self::URL . '">' . $after)
        );
    }

    public function testLargeInlineImageIsNotChanged(): void
    {
        $jit = ini_set('pcre.jit', '0');

        try {
            $image = '<img src="data:image/png;base64,' . str_repeat('iVBORw0K', 400000) . '">';
            $this->assertSame($image, \erLhcoreClassMailconvParser::cleanupMailBody($image . '<img src="' . self::URL . '">'));
        } finally {
            ini_set('pcre.jit', (string)$jit);
        }
    }

    private function bodyFront(string $class, string $body): string
    {
        $message = new $class();
        $message->body = $body;
        $message->files = [];

        return $message->body_front;
    }

    public static function messageClassProvider(): array
    {
        return [
            'active' => [\erLhcoreClassModelMailconvMessage::class],
            'archived' => [\LiveHelperChat\Models\mailConv\Archive\Message::class],
        ];
    }

    /**
     * Mails imported before the whole <img> was removed have <img src=""> saved in the database
     */
    #[DataProvider('messageClassProvider')]
    public function testEmptyImageOfOldMailIsNotShown(string $class): void
    {
        foreach (['<img src="">', '<img src=""/>', "<img src=''>"] as $image) {
            $body = $this->bodyFront($class, '<p>Regards</p><p>John</p>' . $image);

            $this->assertStringContainsString('<p>John</p>', $body);
            $this->assertStringNotContainsString('<img', $body, $image);
        }
    }

    #[DataProvider('messageClassProvider')]
    public function testMissingAttachmentIsStillShown(string $class): void
    {
        foreach (['<img src="cid:missing@example.com">', '<img src="" alt="Invoice">'] as $image) {
            $this->assertStringContainsString('<img', $this->bodyFront($class, '<p>a</p>' . $image), $image);
        }
    }

    public function testMailWithOnlyEmptyImage(): void
    {
        $this->assertStringNotContainsString('<img', $this->bodyFront(\erLhcoreClassModelMailconvMessage::class, '<img src="">'));
    }
}
