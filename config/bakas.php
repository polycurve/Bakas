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
        'password_min_length' => 15,
        'max_login_attempts' => 5,
        'account_max_login_attempts' => 10,
        'global_max_login_attempts' => 100,
        'login_decay_minutes' => 15,
        'enrollment_confirm_attempts' => 5,
        'enrollment_confirm_decay_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tamper-evident grade ledger (blueprint §4.7)
    |--------------------------------------------------------------------------
    |
    | Versioned HMAC-SHA-256 keys live outside SQL Server (deployment secrets
    | or local gitignored env files) and are never stored in the database.
    | Rotation adds a new key version and changes active_key_version; old
    | events keep the key_version they were written with and are never rewritten.
    |
    */

    'ledger' => [
        'active_key_version' => env('LEDGER_HMAC_KEY_VERSION', 'v1'),
        'keys' => array_filter([
            'v1' => env('LEDGER_HMAC_KEY_V1'),
            'v2' => env('LEDGER_HMAC_KEY_V2'),
        ], static fn ($key): bool => is_string($key) && $key !== ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Grade slip snapshot signing (separate key purpose from the ledger HMAC)
    |--------------------------------------------------------------------------
    */

    'slips' => [
        'active_key_version' => env('SLIP_SIGNING_KEY_VERSION', 'v1'),
        'keys' => array_filter([
            'v1' => env('SLIP_SIGNING_KEY_V1'),
            'v2' => env('SLIP_SIGNING_KEY_V2'),
        ], static fn ($key): bool => is_string($key) && $key !== ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted reverse proxies (comma-separated IPs/CIDRs, or "*"))
    |--------------------------------------------------------------------------
    |
    | Leave empty unless the application sits behind a trusted proxy/load
    | balancer. Trusting X-Forwarded-* from untrusted clients would let the
    | client spoof scheme, host, or IP-based controls.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    /*
    |--------------------------------------------------------------------------
    | Evidence upload malware scanning (optional, fail-closed when configured)
    |--------------------------------------------------------------------------
    |
    | scan_command is a command template; {file} is replaced with the escaped
    | uploaded-file path. Wrapper exit codes: 0 clean, 2 infected, anything
    | else unavailable (upload rejected). Unset = disabled (allowlist, size
    | limit and sha256 protections only). See MALWARE_SCANNING.md.
    |
    */

    'evidence' => [
        'scan_command' => env('BAKAS_EVIDENCE_SCAN_COMMAND'),
        'scan_timeout_seconds' => (int) env('BAKAS_EVIDENCE_SCAN_TIMEOUT_SECONDS', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification email mirrors (Batch E-2)
    |--------------------------------------------------------------------------
    |
    | Queued NotificationEmail mailables mirror unread in-app notifications.
    | Default OFF: no mail is queued unless an operator enables it. The
    | in-app notification center (derived from audit/ledger events) is the
    | source of truth either way.
    |
    */

    'notifications' => [
        'email_enabled' => env('BAKAS_NOTIFICATIONS_EMAIL_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Excel Gradebook student item breakdown visibility (Batch C-2, Decision D9)
    |--------------------------------------------------------------------------
    |
    | Default OFF: students see headline submitted/final grades only. When
    | enabled, students may view itemized scores for their own SUBMITTED/FINAL
    | entries only (never drafts, classmates, or internal excuse notes).
    |
    */

    'gradebook' => [
        'student_item_breakdown_visible' => (bool) env('BAKAS_STUDENT_ITEM_BREAKDOWN_VISIBLE', false),
        'student_attendance_visible' => (bool) env('BAKAS_STUDENT_ATTENDANCE_VISIBLE', false),
    ],

];
