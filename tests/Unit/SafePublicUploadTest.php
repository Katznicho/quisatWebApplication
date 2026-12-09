<?php

namespace Tests\Unit;

use App\Support\SafePublicUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SafePublicUploadTest extends TestCase
{
    public function test_html_named_as_an_image_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        SafePublicUpload::fromBase64(base64_encode('<html><script>alert(1)</script></html>'), 'logo.jpg');
    }

    public function test_php_double_extension_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        SafePublicUpload::extension('shell.php.pdf', SafePublicUpload::PDF);
    }

    public function test_registration_documents_must_be_pdf(): void
    {
        $this->expectException(ValidationException::class);
        SafePublicUpload::extension('id.png', SafePublicUpload::PDF);
    }

    public function test_a_real_jpeg_is_reencoded(): void
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($image, null, 80);
        imagedestroy($image);
        $jpeg = (string) ob_get_clean();

        [$binary, $extension] = SafePublicUpload::fromBase64(base64_encode($jpeg), 'photo.jpg', SafePublicUpload::IMAGES);

        $this->assertSame('jpg', $extension);
        $this->assertNotSame('', $binary);
        $this->assertNotFalse(@getimagesizefromstring($binary));
        $this->assertStringNotContainsString('<?php', $binary);
    }

    public function test_pdf_magic_bytes_are_required(): void
    {
        $this->expectException(ValidationException::class);
        SafePublicUpload::fromBase64(base64_encode('not a pdf'), 'licence.pdf', SafePublicUpload::PDF);
    }

    public function test_a_plain_pdf_is_accepted(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        [$binary, $extension] = SafePublicUpload::fromBase64(base64_encode($pdf), 'licence.pdf', SafePublicUpload::PDF);

        $this->assertSame('pdf', $extension);
        $this->assertStringStartsWith('%PDF-', $binary);
    }

    public function test_store_public_keeps_a_safe_extension(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($image);
        imagedestroy($image);
        $path = tempnam(sys_get_temp_dir(), 'jpg');
        file_put_contents($path, ob_get_clean());

        $file = new UploadedFile($path, 'avatar.jpg', 'image/jpeg', null, true);
        $stored = SafePublicUpload::storePublic($file, 'logos', SafePublicUpload::IMAGES);

        $this->assertMatchesRegularExpression('/^logos\/[0-9a-f-]+\.jpg$/', $stored);
        Storage::disk('public')->assertExists($stored);
        @unlink($path);
    }
}
