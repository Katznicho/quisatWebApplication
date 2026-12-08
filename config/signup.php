<?php

return [
    'reject_reserved_domains' => env('SIGNUP_REJECT_RESERVED', true),
    'verify_mx' => env('SIGNUP_VERIFY_MX', true),
    // Existing school staff stay signed in. Accounts created after this must click the email link.
    'verify_required_after' => env('SIGNUP_VERIFY_REQUIRED_AFTER', '2026-12-08 08:00:00'),
];
