<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication policy (blueprint 01_Sections_1-3 security controls)
    |--------------------------------------------------------------------------
    |
    | idle_timeout_minutes: 30-minute idle timeout [PLAN].
    | absolute_lifetime_minutes: [NEW] 8 hours staff, 12 hours student.
    | pending_ttl_minutes: short-lived pre-authentication state (password
    |   verified but MFA not yet completed).
    | max_login_attempts: 5 failures in 15 minutes triggers rate limiting.
    |
    */

    'auth' => [
        'idle_timeout_minutes' => 30,
        'absolute_lifetime_minutes' => [
            'staff' => 480,
            'student' => 720,
        ],
        'pending_ttl_minutes' => 10,
        'totp_window' => 1,
        'recovery_code_count' => 8,
        'password_min_length' => 12,
        'max_login_attempts' => 5,
        'login_decay_minutes' => 15,
    ],

];
