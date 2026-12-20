<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A POST to file/uploadfile without a file part leaves tmp_name empty. On PHP 8
 * getimagesize('') throws ValueError "Path cannot be empty", which @ does not suppress.
 */
class UploadHandlerEmptyPathTest extends TestCase
{
    private function handler(int $imageLibrary): \UploadHandler
    {
        $ref = new \ReflectionClass(\UploadHandler::class);
        $handler = $ref->newInstanceWithoutConstructor();
        $prop = $ref->getProperty('options');
        $prop->setValue($handler, [
            'image_library' => $imageLibrary,
            'image_file_types' => '/\.(gif|jpe?g|png)$/i',
        ]);
        return $handler;
    }

    private function call(\UploadHandler $handler, string $method, $arg)
    {
        $m = new \ReflectionMethod(\UploadHandler::class, $method);
        return $m->invoke($handler, $arg);
    }

    public function test_get_image_size_returns_false_for_empty_or_missing_path(): void
    {
        foreach ([0, 1] as $library) {
            $handler = $this->handler($library);
            $this->assertFalse($this->call($handler, 'get_image_size', null), 'null path');
            $this->assertFalse($this->call($handler, 'get_image_size', ''), 'empty path');
            $this->assertFalse($this->call($handler, 'get_image_size', '/nonexistent/' . uniqid() . '.png'), 'missing file');
        }
    }

    public function test_is_valid_image_file_returns_false_for_empty_path(): void
    {
        $handler = $this->handler(0);
        $this->assertFalse($this->call($handler, 'is_valid_image_file', ''));
        $this->assertFalse($this->call($handler, 'is_valid_image_file', null));
    }

    public function test_get_image_size_still_reads_real_image(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'lhcimg') . '.png';
        // 1x1 transparent PNG
        file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        try {
            $size = $this->call($this->handler(0), 'get_image_size', $file);
            $this->assertIsArray($size);
            $this->assertSame(1, $size[0]);
            $this->assertSame(1, $size[1]);
        } finally {
            @unlink($file);
        }
    }
}
