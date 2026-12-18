<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

class MarzPaySetting extends Model
{
    protected $table = 'marzpay_settings';

    protected $fillable = [
        'mobile_money_charge_type',
        'mobile_money_charge_value',
        'card_charge_type',
        'card_charge_value',
        'marzpay_api_key',
        'marzpay_api_secret',
    ];

    protected $casts = [
        'mobile_money_charge_value' => 'decimal:2',
        'card_charge_value' => 'decimal:2',
        'marzpay_api_key' => 'encrypted',
        'marzpay_api_secret' => 'encrypted',
    ];

    protected $hidden = [
        'marzpay_api_key',
        'marzpay_api_secret',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'mobile_money_charge_type' => 'fixed',
            'mobile_money_charge_value' => 0,
            'card_charge_type' => 'fixed',
            'card_charge_value' => 0,
        ]);
    }

    public function hasPayCredentials(): bool
    {
        return $this->plain('marzpay_api_key') !== null && $this->plain('marzpay_api_secret') !== null;
    }

    public function hasUsablePayCredentials(): bool
    {
        if ($this->hasPayCredentials()) {
            return true;
        }

        return trim((string) config('marzpay.api_key')) !== ''
            && trim((string) config('marzpay.api_secret')) !== '';
    }

    public function credentialsUnreadable(): bool
    {
        foreach (['marzpay_api_key', 'marzpay_api_secret'] as $attribute) {
            if (filled($this->getRawOriginal($attribute)) && $this->plain($attribute) === null) {
                return true;
            }
        }

        return false;
    }

    public function payKey(): ?string
    {
        return $this->plain('marzpay_api_key') ?: $this->nullableConfig('marzpay.api_key');
    }

    public function paySecret(): ?string
    {
        return $this->plain('marzpay_api_secret') ?: $this->nullableConfig('marzpay.api_secret');
    }

    /**
     * @return array{base_amount:int, platform_charge:int, total_amount:int}
     */
    public function calculateCharge(int $baseAmount, string $method): array
    {
        $baseAmount = max(0, $baseAmount);

        if ($method === 'card') {
            $type = $this->card_charge_type;
            $value = (float) $this->card_charge_value;
        } else {
            $type = $this->mobile_money_charge_type;
            $value = (float) $this->mobile_money_charge_value;
        }

        $platformCharge = $type === 'percent'
            ? (int) round($baseAmount * ($value / 100))
            : (int) round($value);

        $platformCharge = max(0, $platformCharge);

        return [
            'base_amount' => $baseAmount,
            'platform_charge' => $platformCharge,
            'total_amount' => $baseAmount + $platformCharge,
        ];
    }

    private function plain(string $attribute): ?string
    {
        try {
            $value = $this->getAttribute($attribute);
        } catch (DecryptException) {
            return null;
        }

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nullableConfig(string $key): ?string
    {
        $value = trim((string) config($key));

        return $value === '' ? null : $value;
    }
}
