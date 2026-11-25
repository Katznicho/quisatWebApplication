<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class SafePublicUpload
{
    public const ALLOWED = [
        'pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp',
        'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
        'ppt', 'pptx', 'mp4', 'mov', 'mp3',
    ];

    public static function extension(string $originalName): string
    {
        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension === '' || ! in_array($extension, self::ALLOWED, true)) {
            throw ValidationException::withMessages([
                'file' => 'That file type is not allowed.',
            ]);
        }

        return $extension;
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

        if (preg_match('/<\?(php|=)|<script[\s>]/i', $binary)) {
            throw ValidationException::withMessages([
                'file' => 'That file type is not allowed.',
            ]);
        }

        return $binary;
    }
}
