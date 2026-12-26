<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * P1-03: local common-password denylist for password set/reset. No paid or
 * external service is contacted; the list is a deliberately small set of the
 * most frequently breached passwords (checked case-insensitively, plus
 * trivial case/space variants).
 */
class CommonPassword implements ValidationRule
{
    private const DENYLIST = [
        '123456', '123456789', 'qwerty', 'password', '111111', '12345678',
        'password12345', 'letmein12345', 'qwerty12345', '1234567890',
        'abc123', '1234567', 'password1', '123123', '987654321', 'qwerty123',
        'letmein', 'welcome', 'admin', 'iloveyou', 'monkey', 'dragon',
        'sunshine', 'princess', 'football', 'qwerty1', '1q2w3e4r', 'qwertyuiop',
        '654321', '666666', '123qwe', '1234qwer', 'password123', 'passw0rd',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $candidate = strtolower(preg_replace('/\s+/', '', $value) ?? $value);
        $core = preg_replace('/[^a-z]/', '', $candidate) ?? '';

        if (in_array($candidate, self::DENYLIST, true) || ($core !== '' && in_array($core, self::DENYLIST, true))) {
            $fail('This password is too common and is not allowed.');
        }
    }
}
