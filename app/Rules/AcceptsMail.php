<?php

namespace App\Rules;

use App\Services\EmailDeliverability;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class AcceptsMail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $reason = app(EmailDeliverability::class)->rejectionReason(is_string($value) ? $value : null);

        if ($reason !== null) {
            $fail($reason);
        }
    }
}
