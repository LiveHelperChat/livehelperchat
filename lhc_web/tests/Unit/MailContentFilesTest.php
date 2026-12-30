<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Files inserted in the mail editor. Images have to be embedded and links have to be absolute, because
 * recipient can not open back office relative URLs.
 */
class MailContentFilesTest extends LegacyTestCase
{
    // Files are never saved, only put in the `fetch` cache
    private const FILE_ID = 2000002681;
    private const HASH = '1b1e538666405224c131b468cb1638b4';
    private const CHAT_FILE_SUFFIX = '/(vhash)/af810ec8a29b4d925239befe0e4ed752730d1086/(vts)/1798644426';

    private $systemState = [];

    protected function setUp(): void
    {
        parent::setUp();

        $system = \erLhcoreClassSystem::instance();
        foreach (['WWWDir' => '', 'IndexFile' => '', 'WWWDirLang' => '/site_admin'] as $attribute => $value) {
            $this->systemState[$attribute] = $system->{$attribute};
            $system->{$attribute} = $value;
        }

        $file = new \erLhcoreClassModelChatFile();
        $file->id = self::FILE_ID;
        $file->chat_id = 1;
        $file->name = 'screenshot.png';
        $file->upload_name = '915418-screenshot.png';
        $file->file_path = 'var/storage/';
        $file->security_hash = self::HASH;
        $GLOBALS['erLhcoreClassModelChatFile' . self::FILE_ID] = $file;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['erLhcoreClassModelChatFile' . self::FILE_ID]);
        foreach ($this->systemState as $attribute => $value) {
            \erLhcoreClassSystem::instance()->{$attribute} = $value;
        }
        parent::tearDown();
    }

    private function mail()
    {
        return new class {
            public $embedded = [];
            public function AddEmbeddedImage($path, $cid, $name) { $this->embedded[$cid] = $name; }
            public function AddAttachment($path, $name) {}
        };
    }

    public static function urlSuffixes(): array
    {
        return [
            'file without a chat' => [''],
            'file from a chat' => [self::CHAT_FILE_SUFFIX],
        ];
    }

    #[DataProvider('urlSuffixes')]
    public function test_inserted_image_is_embedded($suffix)
    {
        $mail = $this->mail();
        $content = \erLhcoreClassMailconvValidator::prepareMailContent('<p>asdasd<img id="img-file-' . self::FILE_ID . '" class="action-image img-fluid msg-body-embed" title="915418-screenshot.png" src="/site_admin/file/downloadfile/' . self::FILE_ID . '/' . self::HASH . $suffix . '" alt="915418-screenshot.png" /></p>', $mail);

        $this->assertSame(['915418-screenshot.png'], array_values($mail->embedded));
        $this->assertStringContainsString('src="cid:' . array_key_first($mail->embedded) . '" alt="915418-screenshot.png"', $content);
        $this->assertStringNotContainsString('downloadfile', $content);
    }

    #[DataProvider('urlSuffixes')]
    public function test_inserted_link_is_absolute($suffix)
    {
        foreach (['/site_admin', ''] as $siteAccess) {
            $content = \erLhcoreClassMailconvValidator::prepareMailContent('<a href="' . $siteAccess . '/file/downloadfile/' . self::FILE_ID . '/' . self::HASH . $suffix . '" target="_blank">File</a>', $this->mail());

            $this->assertSame('<a href="' . \erLhcoreClassSystem::getHost() . '/file/downloadfile/' . self::FILE_ID . '/' . self::HASH . '" target="_blank">File</a>', $content);
        }
    }

    public function test_image_with_invalid_hash_is_not_embedded()
    {
        $mail = $this->mail();
        $html = '<img src="/site_admin/file/downloadfile/' . self::FILE_ID . '/invalid' . self::CHAT_FILE_SUFFIX . '" />';

        $this->assertSame($html, \erLhcoreClassMailconvValidator::prepareMailContent($html, $mail));
        $this->assertSame([], $mail->embedded);
    }
}
