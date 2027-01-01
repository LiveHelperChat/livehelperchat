<?php

namespace Tests\Unit;

/**
 * Names of stored files must not be predictable, and the clean up of svg/images must not depend on
 * the case of the extension.
 */
class FileHandlingHardeningTest extends LegacyTestCase
{
    private const CHAT_ID = 999999999;

    private $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/lhc_file_hardening_' . bin2hex(random_bytes(8)) . '/';
        mkdir($this->dir);

        // Only the cached object is changed, the database keeps its value
        $config = \erLhcoreClassModelChatConfig::fetch('file_configuration');
        $config->data = ['active_user_upload' => true, 'fs_max' => 2048, 'img_download_policy' => 0];
        $GLOBALS['lhc_erLhcoreClassModelChatConfigfile_configuration'] = $config;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['lhc_erLhcoreClassModelChatConfigfile_configuration']);
        \erLhcoreClassModelChatFile::deleteByChatId(self::CHAT_ID);

        array_map('unlink', glob($this->dir . '*'));
        rmdir($this->dir);

        parent::tearDown();
    }

    private function storeBase64(string $body): \erLhcoreClassModelChatFile
    {
        // The same seed for every file, a name made from time() and rand() is the same within a second
        mt_srand(1);
        $tag = \erLhcoreClassChatWebhookIncoming::parseFilesBase64(
            ['file_name' => 'note.txt', 'body' => base64_encode($body)],
            (object)['id' => self::CHAT_ID]
        );
        mt_srand();

        $this->assertSame(1, preg_match('/^\[file=(\d+)_[a-f0-9]{32}\]$/', $tag, $match), $tag);

        return \erLhcoreClassModelChatFile::fetch($match[1], false);
    }

    public function test_base64_files_of_the_same_second_do_not_overwrite_each_other(): void
    {
        // Repeated only if the clock moved to the next second between the two files
        for ($i = 0; $i < 5; $i++) {
            $first = $this->storeBase64('first file');
            $second = $this->storeBase64('second file');
            if ((int)$first->date === (int)$second->date) {
                break;
            }
        }

        $this->assertSame((int)$first->date, (int)$second->date);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $first->name);
        $this->assertNotSame($first->name, $second->name);
        $this->assertNotSame($first->security_hash, $second->security_hash);
        $this->assertSame('first file', file_get_contents($first->file_path_server));
        $this->assertSame('second file', file_get_contents($second->file_path_server));
    }

    private function moveLocal(string $name, string $content): string
    {
        file_put_contents($this->dir . $name, $content);
        $stored = \erLhcoreClassSearchHandler::moveLocalFile($this->dir . $name, $this->dir, '.');
        $this->assertStringEndsWith('.' . strtolower(pathinfo($name, PATHINFO_EXTENSION)), $stored);

        return file_get_contents($this->dir . $stored);
    }

    public function test_same_local_file_gets_a_new_name_every_time(): void
    {
        $names = [];
        // More files than seconds passed, a name made from path, time() and rand() would repeat
        for ($i = 0; $i < 20; $i++) {
            file_put_contents($this->dir . 'x.txt', 'file ' . $i);
            mt_srand(1);
            $names[] = $name = \erLhcoreClassSearchHandler::moveLocalFile($this->dir . 'x.txt', $this->dir, '.');
            $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.txt$/', $name);
        }
        mt_srand();

        $this->assertCount(20, array_unique($names));
    }

    public function test_script_is_removed_from_svg_with_any_extension_case(): void
    {
        foreach (['x.svg', 'x.SVG', 'x.Svg'] as $name) {
            $svg = $this->moveLocal($name, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="5" height="5"/></svg>');
            $this->assertStringContainsString('<rect', $svg, $name);
            $this->assertStringNotContainsString('alert', $svg, $name);
            $this->assertStringNotContainsString('<script', $svg, $name);
        }
    }

    public function test_exif_is_removed_from_image_with_any_extension_case(): void
    {
        foreach (['x.jpg', 'x.JPG', 'x.Jpeg'] as $name) {
            $this->assertSame("\xFF\xD8\xFF\xD9", $this->moveLocal($name, "\xFF\xD8\xFF\xE1\x00\x10Exif\x00\x00SECRETS!\xFF\xD9"), $name);
        }
    }
}
