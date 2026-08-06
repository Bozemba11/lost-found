<?php
// ============================================================
// tests/Unit/UploadTest.php — upload_image() validation
//
// The security-relevant part of image upload — extension and
// real-MIME allowlisting, size caps and error-code handling.
// (The happy-path move_uploaded_file() needs a real multipart
// POST, so it is covered by the HTTP/security suite instead.)
// ============================================================

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class UploadTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/lfu_upload_test_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            foreach (glob($this->dir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($this->dir);
        }
    }

    private function imageFile(string $name, string $contents): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lfu') ?: '';
        file_put_contents($tmp, $contents);
        return ['name' => $name, 'tmp_name' => $tmp, 'size' => strlen($contents),
                'type' => 'image/png', 'error' => UPLOAD_ERR_OK];
    }

    public function testEmptyFileArrayIsRejected(): void
    {
        $this->assertNull(\upload_image([], $this->dir));
    }

    public function testUploadErrorCodeIsRejected(): void
    {
        $file = $this->imageFile('photo.png', 'x');
        $file['error'] = UPLOAD_ERR_INI_SIZE;
        $this->assertNull(\upload_image($file, $this->dir));
    }

    public function testOversizedFileIsRejected(): void
    {
        $file = $this->imageFile('photo.png', str_repeat('a', MAX_UPLOAD_BYTES + 1));
        $this->assertNull(\upload_image($file, $this->dir));
    }

    public function testDisallowedExtensionIsRejected(): void
    {
        $file = $this->imageFile('shell.php', '<?php echo 1; ?>');
        $this->assertNull(\upload_image($file, $this->dir));
    }

    public function testSpoofedExtensionWithWrongMimeIsRejected(): void
    {
        // Named .png but actually plain text — finfo must reject it.
        $file = $this->imageFile('photo.png', 'not really a png, just text');
        $this->assertNull(\upload_image($file, $this->dir));
    }

    public function testNoTempFileIsRejected(): void
    {
        $file = $this->imageFile('photo.png', 'x');
        $file['tmp_name'] = $this->dir . '/nonexistent.png';
        $file['error'] = UPLOAD_ERR_NO_FILE;
        $this->assertNull(\upload_image($file, $this->dir));
    }
}