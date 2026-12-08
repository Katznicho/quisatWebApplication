<?php

return [
    'reject_reserved_domains' => env('SIGNUP_REJECT_RESERVED', true),
    'verify_mx' => env('SIGNUP_VERIFY_MX', true),
];
