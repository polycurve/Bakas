<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Hash Driver
    |--------------------------------------------------------------------------
    |
    | P1-03 decision (recorded): Argon2id is the application password hash,
    | available on this PHP 8.4 build (verified 2026-12-25). Existing bcrypt
    | hashes keep verifying; rehash_on_login upgrades them transparently.
    |
    | Supported: "bcrypt", "argon", "argon2id"
    */

    'driver' => env('HASH_DRIVER', 'argon2id'),

    /*
    |--------------------------------------------------------------------------
    | Bcrypt Options
    |--------------------------------------------------------------------------
    */

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => env('HASH_VERIFY', true),
        'limit' => env('BCRYPT_LIMIT', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | Argon Options
    |--------------------------------------------------------------------------
    */

    'argon' => [
        'memory' => env('ARGON_MEMORY', 65536),
        'threads' => env('ARGON_THREADS', 1),
        'time' => env('ARGON_TIME', 4),
        // P1-03: existing accounts still carry bcrypt hashes and are not
        // force-reset. password_verify() checks the algorithm embedded in the
        // stored hash, so legacy hashes verify; login rehashes them to Argon2id.
        'verify' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rehash On Login
    |--------------------------------------------------------------------------
    */

    'rehash_on_login' => true,

];
