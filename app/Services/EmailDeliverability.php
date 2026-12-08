<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class EmailDeliverability
{
    public const UNDELIVERABLE = 'We could not verify this email address. Please use a different email address.';

    /**
     * @var list<string>
     */
    private const COMPANY_DOMAINS = [
        'wearemarz.com',
        'marzai.com',
    ];

    /** @var list<string> */
    private const RESERVED_DOMAINS = [
        'mailinator.com',
        'mail.tm',
        'fldubai.com',
        'euploading.com',
        'example.com',
        'example.org',
        'example.net',
        'example.edu',
    ];

    /**
     * Disposable / forwarding inboxes. Anyone who can open the inbox can click verify.
     *
     * @var list<string>
     */
    private const FORWARDING_DOMAINS = [
        'euploading.com',
        'mailinator.com',
        'mail.tm',
        'maildrop.cc',
        'guerrillamail.com',
        'guerrillamailblock.com',
        'guerrillamail.org',
        'guerrillamail.net',
        'guerrillamail.info',
        'guerrillamail.biz',
        'guerrillamail.de',
        'sharklasers.com',
        'grr.la',
        'pokemail.net',
        'spam4.me',
        'yopmail.com',
        'tempmail.com',
        '10minutemail.com',
        'trashmail.com',
        'inboxkitten.com',
        'getnada.com',
        'emailondeck.com',
        'mailnesia.com',
        '33mail.com',
        'simplelogin.com',
        'simplelogin.io',
        'mozmail.com',
        'duck.com',
        'fivermail.com',
        'vomoto.com',
        'inboxes.com',
    ];

    /** @var list<string> */
    private const RESERVED_TLDS = [
        'test',
        'invalid',
        'localhost',
        'example',
    ];

    /**
     * Probe local-parts that showed up on Quisat even when the domain was real.
     *
     * @var list<string>
     */
    private const BLOCKED_NEEDLES = [
        'qa-admin-',
        'qa.admin',
        'qa-up5-',
        'qa-parent-',
        'qa-probe',
        'qa-i4',
        'i41060',
        'i41332',
        'pentest',
    ];

    public function rejectionReason(?string $email): ?string
    {
        $email = $this->normalize($email);

        if ($email === null) {
            return 'Enter a valid email address.';
        }

        $domain = substr(strrchr($email, '@') ?: '', 1);

        if ($this->matches($domain, self::COMPANY_DOMAINS) || $this->matches($domain, self::FORWARDING_DOMAINS)) {
            return self::UNDELIVERABLE;
        }

        if ($this->isReserved($domain)) {
            return self::UNDELIVERABLE;
        }

        foreach (self::BLOCKED_NEEDLES as $needle) {
            if (str_contains($email, $needle)) {
                return self::UNDELIVERABLE;
            }
        }

        if (app(SignupBlocklist::class)->isBlocked($email)) {
            return SignupBlocklist::MESSAGE;
        }

        if (! $this->domainCanReceiveMail($domain)) {
            return self::UNDELIVERABLE;
        }

        return null;
    }

    public function assertDeliverable(?string $email, string $field = 'email'): void
    {
        $reason = $this->rejectionReason($email);

        if ($reason !== null) {
            throw ValidationException::withMessages([
                $field => $reason,
            ]);
        }
    }

    protected function isReserved(string $domain): bool
    {
        if (! config('signup.reject_reserved_domains', true)) {
            return false;
        }

        if ($this->matches($domain, self::RESERVED_DOMAINS)) {
            return true;
        }

        $tld = substr(strrchr($domain, '.') ?: '', 1);

        return in_array($tld, self::RESERVED_TLDS, true);
    }

    /**
     * @param  list<string>  $domains
     */
    protected function matches(string $domain, array $domains): bool
    {
        foreach ($domains as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }

    protected function domainCanReceiveMail(string $domain): bool
    {
        if (! config('signup.verify_mx', true) || ! function_exists('checkdnsrr')) {
            return true;
        }

        return checkdnsrr($domain, 'MX')
            || checkdnsrr($domain, 'A')
            || checkdnsrr($domain, 'AAAA');
    }

    protected function normalize(?string $email): ?string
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
}
