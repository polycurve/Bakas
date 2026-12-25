<?php

/**
 * BAKAS dev-only helper: prepare synthetic accounts for human verification.
 *
 * Creates (or resets) four local synthetic accounts in the database pointed to
 * by .env.migration (dev database `bakas`), each with a one-time temporary
 * password and must_change_password = 1, MFA cleared and passkeys removed so
 * the real first-login / TOTP / WebAuthn flows can be exercised by a person.
 *
 * Usage (from the project root):
 *   php scripts/make-dev-accounts.php
 *   php scripts/make-dev-accounts.php --password=YourOwnTempPass1!
 *
 * The temporary password is printed to the console only and is never written
 * anywhere in the repository. Dev/synthetic data only — never run this against
 * a real database.
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Use the migration (db_owner) credentials from the gitignored .env.migration.
$env = [];
$envPath = __DIR__.'/../.env.migration';
foreach (file($envPath) ?: [] as $line) {
    $line = trim($line);
    if ($line !== '' && $line[0] !== '#' && str_contains($line, '=')) {
        [$k, $v] = explode('=', $line, 2);
        $env[trim($k)] = trim($v, "\"'");
    }
}

if (($env['DB_DATABASE'] ?? '') !== 'bakas') {
    fwrite(STDERR, "Refusing to run: .env.migration DB_DATABASE is not the dev database 'bakas'.\n");
    exit(1);
}

config([
    'database.connections.sqlsrv.database' => $env['DB_DATABASE'],
    'database.connections.sqlsrv.username' => $env['DB_USERNAME'] ?? null,
    'database.connections.sqlsrv.password' => $env['DB_PASSWORD'] ?? null,
]);
DB::purge('sqlsrv');

$tempPassword = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--password=')) {
        $tempPassword = substr($arg, strlen('--password='));
    }
}
if ($tempPassword === null || $tempPassword === '') {
    $tempPassword = Str::password(18, symbols: true);
}

$accounts = [
    ['email' => 'admin@bakas.test', 'display_name' => 'BAKAS Dev Administrator', 'role_code' => 'ADMINISTRATOR', 'student_number' => null],
    ['email' => 'registrar@bakas.test', 'display_name' => 'BAKAS Dev Registrar', 'role_code' => 'REGISTRAR', 'student_number' => null],
    ['email' => 'instructor@bakas.test', 'display_name' => 'BAKAS Dev Instructor', 'role_code' => 'INSTRUCTOR', 'student_number' => null],
    ['email' => 'student@bakas.test', 'display_name' => 'BAKAS Dev Student', 'role_code' => 'STUDENT', 'student_number' => 'SYN-2026-001'],
];

$now = now('UTC')->format('Y-m-d H:i:s');
$passwordHash = Hash::make($tempPassword);

DB::beginTransaction();
try {
    foreach ($accounts as $account) {
        $existing = DB::table('users')->where('email', $account['email'])->first();

        if ($existing !== null) {
            $userId = (int) $existing->user_id;

            DB::table('passkeys')->where('user_id', $userId)->delete();

            DB::table('users')->where('user_id', $userId)->update([
                'display_name' => $account['display_name'],
                'role_code' => $account['role_code'],
                'student_number' => $account['student_number'],
                'password' => $passwordHash,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'last_totp_step' => null,
                'last_login_at_utc' => null,
                'is_active' => 1,
                'must_change_password' => 1,
                'updated_at_utc' => $now,
            ]);

            echo "reset    {$account['email']} ({$account['role_code']})\n";
        } else {
            DB::table('users')->insert([
                'person_key' => (string) Str::uuid(),
                'student_number' => $account['student_number'],
                'email' => $account['email'],
                'display_name' => $account['display_name'],
                'role_code' => $account['role_code'],
                'password' => $passwordHash,
                'is_active' => 1,
                'must_change_password' => 1,
                'created_at_utc' => $now,
                'updated_at_utc' => $now,
            ]);

            echo "created  {$account['email']} ({$account['role_code']})\n";
        }
    }

    DB::commit();
} catch (Throwable $e) {
    DB::rollBack();
    fwrite(STDERR, 'FAILED: '.$e->getMessage()."\n");
    exit(1);
}

echo "\nTemporary password (dev only, changes at first sign-in): {$tempPassword}\n";
echo "Sign in at http://127.0.0.1:8000 (WebAuthn needs localhost) or http://bakas.test.\n";
