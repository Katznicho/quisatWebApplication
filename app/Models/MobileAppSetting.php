<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileAppSetting extends Model
{
    protected $table = 'mobile_app_settings';

    protected $fillable = [
        'ios_store_url',
        'android_store_url',
        'latest_version_ios',
        'latest_version_android',
        'minimum_version_ios',
        'minimum_version_android',
        'update_message',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'android_store_url' => 'https://play.google.com/store/apps/details?id=com.katende.quisat',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toAppPayload(): array
    {
        $clean = static fn (?string $value): ?string => filled($value) ? trim($value) : null;

        return [
            'ios' => [
                'latest_version' => $clean($this->latest_version_ios),
                'minimum_version' => $clean($this->minimum_version_ios),
                'store_url' => $clean($this->ios_store_url),
            ],
            'android' => [
                'latest_version' => $clean($this->latest_version_android),
                'minimum_version' => $clean($this->minimum_version_android),
                'store_url' => $clean($this->android_store_url),
            ],
            'message' => $clean($this->update_message),
        ];
    }
}
