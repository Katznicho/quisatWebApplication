<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SafePublicUpload
{
    public const IMAGES = ['jpg', 'jpeg', 'png', 'webp'];

    public const PDF = ['pdf'];

    public const ALLOWED = [
        'pdf', 'jpg', 'jpeg', 'png', 'webp',
        'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
        'ppt', 'pptx', 'mp4', 'mov', 'mp3',
        'gif',
    ];

    public static function extension(string $originalName, ?array $allowed = null): string
    {
        $allowed = $allowed ?? self::ALLOWED;

        if (preg_match('/\.(php[0-9]?|phtml|phar|cgi|htaccess|js|html?|svg)(\.|$)/i', $originalName)) {
            throw ValidationException::withMessages([
                'file' => 'That file type is not allowed.',
            ]);
        }

        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension === '' || ! in_array($extension, $allowed, true) || ! in_array($extension, self::ALLOWED, true)) {
            throw ValidationException::withMessages([
                'file' => 'That file type is not allowed.',
            ]);
        }

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    public static function decode(string $base64): string
    {
        if (str_contains($base64, ',')) {
            $base64 = explode(',', $base64, 2)[1];
        }

        $binary = base64_decode($base64, true);
        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                'file' => 'Invalid file payload.',
            ]);
        }

        self::rejectEmbeddedCode($binary);

        return $binary;
    }

    /**
     * @return array{0: string, 1: string} binary, extension
     */
    public static function fromBase64(string $base64, string $originalName, ?array $allowed = null): array
    {
        $extension = self::extension($originalName, $allowed);
        $binary = self::sanitize(self::decode($base64), $extension);

        return [$binary, $extension];
    }

    public static function storePublic(UploadedFile $file, string $folder, array $allowed): string
    {
        $name = $file->getClientOriginalName() ?: ('upload.'.$file->guessExtension());
        $extension = self::extension($name, $allowed);
        $path = $file->getRealPath();
        if (! is_string($path) || $path === '' || ! is_readable($path)) {
            throw ValidationException::withMessages([
                'file' => 'Invalid file payload.',
            ]);
        }

        $binary = self::sanitize((string) file_get_contents($path), $extension);
        $stored = trim($folder, '/').'/'.Str::uuid().'.'.$extension;
        Storage::disk('public')->put($stored, $binary);

        return $stored;
    }

    public static function sanitize(string $binary, string $extension): string
    {
        self::rejectEmbeddedCode($binary);

        if (in_array($extension, self::IMAGES, true) || $extension === 'gif') {
            return self::reencodeImage($binary, $extension);
        }

        if ($extension === 'pdf') {
            return self::assertPdf($binary);
        }

        return $binary;
    }

    private static function rejectEmbeddedCode(string $binary): void
    {
        if (preg_match('/<\?(php|=)|<script[\s>]|<html[\s>]|<!doctype html/i', $binary)) {
            throw ValidationException::withMessages([
                'file' => 'That file type is not allowed.',
            ]);
        }
    }

    private static function assertPdf(string $binary): string
    {
        if (! str_starts_with($binary, '%PDF-')) {
            throw ValidationException::withMessages([
                'file' => 'Please upload a PDF document.',
            ]);
        }

        if (preg_match('/\/JavaScript|\/JS[\s\/\[]|\/OpenAction/i', $binary)) {
            throw ValidationException::withMessages([
                'file' => 'That PDF is not allowed.',
            ]);
        }

        return $binary;
    }

    private static function reencodeImage(string $binary, string $extension): string
    {
        $info = @getimagesizefromstring($binary);
        if ($info === false || empty($info['mime']) || ! str_starts_with((string) $info['mime'], 'image/')) {
            throw ValidationException::withMessages([
                'file' => 'Please upload a JPEG, PNG, or WebP image.',
            ]);
        }

        $image = @imagecreatefromstring($binary);
        if ($image === false) {
            throw ValidationException::withMessages([
                'file' => 'Please upload a JPEG, PNG, or WebP image.',
            ]);
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        ob_start();
        $ok = match ($extension) {
            'png' => imagepng($image, null, 6),
            'webp' => function_exists('imagewebp') ? imagewebp($image, null, 80) : imagejpeg($image, null, 85),
            'gif' => imagegif($image),
            default => imagejpeg($image, null, 85),
        };
        imagedestroy($image);
        $encoded = (string) ob_get_clean();

        if (! $ok || $encoded === '') {
            throw ValidationException::withMessages([
                'file' => 'Please upload a JPEG, PNG, or WebP image.',
            ]);
        }

        return $encoded;
    }
}
