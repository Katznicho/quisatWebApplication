<?php

namespace App\Services;

use App\Models\BlockedSignup;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SignupBlocklist
{
    public const MESSAGE = 'We could not verify this email address. Please use a different email address.';

    public function isBlocked(?string $email): bool
    {
        $email = $this->normalizeEmail($email);

        if ($email === null || ! Schema::hasTable('blocked_signups')) {
            return false;
        }

        $domain = substr(strrchr($email, '@') ?: '', 1);

        foreach (BlockedSignup::query()->get(['type', 'value']) as $rule) {
            if ($rule->type === BlockedSignup::TYPE_EMAIL && $rule->value === $email) {
                return true;
            }

            if ($rule->type === BlockedSignup::TYPE_DOMAIN && $this->domainMatches($domain, (string) $rule->value)) {
                return true;
            }

            if ($rule->type === BlockedSignup::TYPE_CONTAINS && $rule->value !== '' && str_contains($email, (string) $rule->value)) {
                return true;
            }
        }

        return false;
    }

    public function assertAllowed(?string $email, string $field = 'email'): void
    {
        if ($this->isBlocked($email)) {
            throw ValidationException::withMessages([
                $field => self::MESSAGE,
            ]);
        }
    }

    public function add(string $type, string $value, ?string $reason = null): BlockedSignup
    {
        $type = strtolower(trim($type));
        $value = $this->normalizeValue($type, $value);
        $reason = filled($reason) ? trim((string) $reason) : null;

        $existing = BlockedSignup::query()
            ->where('type', $type)
            ->where('value', $value)
            ->first();

        if ($existing) {
            if ($reason && $existing->reason !== $reason) {
                $existing->update(['reason' => $reason]);
            }

            return $existing->fresh();
        }

        return BlockedSignup::query()->create([
            'type' => $type,
            'value' => $value,
            'reason' => $reason,
            'created_by' => Auth::id(),
        ]);
    }

    public function ensureDefaults(): void
    {
        if (! Schema::hasTable('blocked_signups')) {
            return;
        }

        foreach (self::defaults() as [$type, $value, $reason]) {
            $this->add($type, $value, $reason);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function defaults(): array
    {
        return [
            [BlockedSignup::TYPE_DOMAIN, 'example.com', 'Reserved domain used to open probe accounts'],
            [BlockedSignup::TYPE_DOMAIN, 'example.org', 'Reserved domain used to open probe accounts'],
            [BlockedSignup::TYPE_DOMAIN, 'example.net', 'Reserved domain used to open probe accounts'],
            [BlockedSignup::TYPE_DOMAIN, 'euploading.com', 'Disposable inbox used for probe signups'],
            [BlockedSignup::TYPE_DOMAIN, 'mailinator.com', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, 'mail.tm', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, 'yopmail.com', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, 'tempmail.com', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, '10minutemail.com', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, 'trashmail.com', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, 'guerrillamail.com', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, 'guerrillamailblock.com', 'Disposable inbox'],
            [BlockedSignup::TYPE_DOMAIN, 'fivermail.com', 'Disposable inbox used for probe signups'],
            [BlockedSignup::TYPE_DOMAIN, 'vomoto.com', 'Disposable inbox used for probe signups'],
            [BlockedSignup::TYPE_DOMAIN, 'inboxes.com', 'Disposable inbox used for probe signups'],
            [BlockedSignup::TYPE_DOMAIN, 'wearemarz.com', 'Company inbox — public signup is not allowed'],
            [BlockedSignup::TYPE_DOMAIN, 'marzai.com', 'Company inbox — public signup is not allowed'],
            [BlockedSignup::TYPE_CONTAINS, 'qa-admin-', 'Quisat QA probe staff local-part'],
            [BlockedSignup::TYPE_CONTAINS, 'qa.admin', 'Quisat QA probe staff local-part with dots'],
            [BlockedSignup::TYPE_CONTAINS, 'i41060', 'Quisat QA probe batch id'],
            [BlockedSignup::TYPE_CONTAINS, 'i41332', 'Quisat QA probe batch id'],
            [BlockedSignup::TYPE_CONTAINS, 'qa-up5-', 'Quisat QA bulk-upload probe local-part'],
            [BlockedSignup::TYPE_CONTAINS, 'qa-parent-', 'Quisat QA probe parent local-part'],
            [BlockedSignup::TYPE_CONTAINS, 'qa-probe', 'Quisat QA probe local-part'],
            [BlockedSignup::TYPE_CONTAINS, 'pentest', 'Blocks any signup email that includes pentest'],
            [BlockedSignup::TYPE_CONTAINS, 'probe', 'Blocks any signup email that includes probe'],
        ];
    }

    protected function normalizeValue(string $type, string $value): string
    {
        $value = strtolower(trim($value));

        return match ($type) {
            BlockedSignup::TYPE_EMAIL => $this->normalizeEmail($value)
                ?? throw new InvalidArgumentException('Enter a valid email address to block.'),
            BlockedSignup::TYPE_DOMAIN => $this->normalizeDomain($value),
            BlockedSignup::TYPE_CONTAINS => $this->normalizeContains($value),
            default => throw new InvalidArgumentException('Choose an email, a domain, or a word to block.'),
        };
    }

    protected function normalizeEmail(?string $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $email = strtolower(trim($email));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $email;
    }

    protected function normalizeDomain(string $value): string
    {
        $value = strtolower(trim($value));
        $value = ltrim($value, '@');

        if (str_contains($value, '@') || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $value)) {
            throw new InvalidArgumentException('Enter a domain such as mail.tm.');
        }

        return $value;
    }

    protected function normalizeContains(string $value): string
    {
        $value = strtolower(trim($value));

        if (strlen($value) < 3 || strlen($value) > 80) {
            throw new InvalidArgumentException('Enter at least 3 characters to match inside an email.');
        }

        return $value;
    }

    protected function domainMatches(string $emailDomain, string $blockedDomain): bool
    {
        return $emailDomain === $blockedDomain
            || str_ends_with($emailDomain, '.'.$blockedDomain);
    }
}
