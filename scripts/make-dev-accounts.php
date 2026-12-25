<?php

/**
 * BAKAS dev-only helper: prepare synthetic accounts for human verification.
 *
 * Creates (or resets) four local synthetic accounts in the dev database
 * `bakas`, each with its own one-time temporary password,
 * must_change_password = 1, MFA cleared and passkeys removed, so the real
 * first-login / TOTP / WebAuthn flows can be exercised by a person.
 *
 * Hard guards (checked BEFORE any database connection is opened):
 *   - APP_ENV must be exactly 'local'
 *   - DB_HOST must be localhost / 127.0.0.1 / ::1
 *   - DB_DATABASE must be on the explicit dev allowlist ['bakas']
 *   - no command-line arguments are accepted (passwords are generated per
 *     account and printed once; never pass secrets via argv)
 *
 * An audit row (DEV_ACCOUNT_CREATED / DEV_ACCOUNT_RESET) is written for every
 * account touched. Dev/synthetic data only — never run this against a real
 * or shared database.
 *
 * Usage (from the project root):
 *   php scripts/make-dev-accounts.php
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';

/**
 * @return array<string, string>
 */
function bakas_parse_env_file(string $path): array
{
    if (! is_file($path)) {
        return [];
    }

    $values = [];
    foreach (file($path) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $values[trim($key)] = trim($value, "\"'");
    }

    return $values;
}

/**
 * @param  array<string, string>  $fallback
 */
function bakas_env_value(string $key, array $fallback, string $default = ''): string
{
    $fromOs = getenv($key);
    if (is_string($fromOs) && $fromOs !== '') {
        return $fromOs;
    }

    return $fallback[$key] ?? $default;
}

function bakas_refuse(string $reason): never
{
    fwrite(STDERR, "Refusing to run: {$reason}\n");
    exit(1);
}

$root = dirname(__DIR__);
$envLocal = bakas_parse_env_file($root.'/.env');
$envMig = bakas_parse_env_file($root.'/.env.migration');

// ---------------------------------------------------------------------------
// Guards — evaluated before the app boots or any DB connection is attempted.
// ---------------------------------------------------------------------------
$appEnv = bakas_env_value('APP_ENV', $envLocal);

if ($appEnv !== 'local') {
    bakas_refuse("APP_ENV must be 'local' for this dev-only script (got '{$appEnv}').");
}

$dbHost = bakas_env_value('DB_HOST', $envMig);
$allowedHosts = ['127.0.0.1', 'localhost', '::1'];

if (! in_array($dbHost, $allowedHosts, true)) {
    bakas_refuse(
        "DB_HOST must be a local host (localhost / 127.0.0.1 / ::1); got '{$dbHost}'."
    );
}

$dbName = bakas_env_value('DB_DATABASE', $envMig);
$allowedDatabases = ['bakas'];

if (! in_array($dbName, $allowedDatabases, true)) {
    bakas_refuse(
        "DB_DATABASE '{$dbName}' is not in the dev database allowlist ['bakas']."
    );
}

$args = array_slice($argv, 1);
foreach ($args as $arg) {
    if (str_starts_with($arg, '--password')) {
        bakas_refuse(
            '--password argument is not supported; temporary passwords are generated per account. '
            .'Do not pass passwords via argv.'
        );
    }
}
if ($args !== []) {
    bakas_refuse('unexpected arguments: '.implode(' ', $args));
}

// ---------------------------------------------------------------------------
// Guarded bootstrap (dev/local database only).
// ---------------------------------------------------------------------------
// Capture DB credentials BEFORE Laravel boots: loading .env populates
// process env vars (runtime login), which must not override .env.migration.
$dbUsername = bakas_env_value('DB_USERNAME', $envMig);
$dbPassword = bakas_env_value('DB_PASSWORD', $envMig);
$dbPort = (int) bakas_env_value('DB_PORT', $envMig, '1433');

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.connections.sqlsrv.host' => $dbHost,
    'database.connections.sqlsrv.port' => $dbPort,
    'database.connections.sqlsrv.database' => $dbName,
    'database.connections.sqlsrv.username' => $dbUsername,
    'database.connections.sqlsrv.password' => $dbPassword,
]);
DB::purge('sqlsrv');

$accounts = [
    ['email' => 'admin@bakas.test', 'display_name' => 'BAKAS Dev Administrator', 'role_code' => 'ADMINISTRATOR', 'student_number' => null],
    ['email' => 'registrar@bakas.test', 'display_name' => 'BAKAS Dev Registrar', 'role_code' => 'REGISTRAR', 'student_number' => null],
    ['email' => 'instructor@bakas.test', 'display_name' => 'BAKAS Dev Instructor', 'role_code' => 'INSTRUCTOR', 'student_number' => null],
    ['email' => 'student@bakas.test', 'display_name' => 'BAKAS Dev Student', 'role_code' => 'STUDENT', 'student_number' => 'SYN-2026-001'],
];

$passwords = [];
foreach ($accounts as $account) {
    do {
        $candidate = Str::password(18, symbols: true);
    } while (isset($passwords[$candidate]));
    $passwords[$account['email']] = $candidate;
}

$now = now('UTC')->format('Y-m-d H:i:s');
$results = [];

DB::beginTransaction();
try {
    foreach ($accounts as $account) {
        $existing = DB::table('users')->where('email', $account['email'])->first();
        $passwordHash = Hash::make($passwords[$account['email']]);
        $action = $existing !== null ? 'DEV_ACCOUNT_RESET' : 'DEV_ACCOUNT_CREATED';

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
        } else {
            $userId = (int) DB::table('users')->insertGetId([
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
        }

        DB::table('audit_logs')->insert([
            'actor_user_id' => null,
            'event_category' => 'SECURITY',
            'event_name' => $action,
            'target_type' => 'users',
            'target_id' => (string) $userId,
            'result' => 'SUCCESS',
            'ip_address' => null,
            'user_agent' => null,
            'correlation_id' => (string) Str::uuid(),
            'details_json' => json_encode([
                'email' => $account['email'],
                'role_code' => $account['role_code'],
                'must_change_password' => true,
                'mfa_cleared' => true,
                'passkeys_cleared' => true,
                'source' => 'scripts/make-dev-accounts.php',
            ], JSON_THROW_ON_ERROR),
            'occurred_at_utc' => $now,
        ]);

        $results[] = [
            'action' => $existing !== null ? 'reset' : 'created',
            'email' => $account['email'],
            'role' => $account['role_code'],
        ];
    }

    DB::commit();
} catch (Throwable $e) {
    DB::rollBack();
    fwrite(STDERR, 'FAILED: '.$e->getMessage()."\n");
    exit(1);
}

echo "Dev accounts prepared in local database '{$dbName}' (one unique temporary password each):\n\n";
foreach ($results as $result) {
    echo str_pad($result['action'], 8)." {$result['email']} ({$result['role']})\n";
}
echo "\nTemporary passwords (shown once, change at first sign-in):\n";
foreach ($accounts as $account) {
    echo "  {$account['email']} : {$passwords[$account['email']]}\n";
}
echo "\nSign in at http://127.0.0.1:8000 (WebAuthn needs localhost) or http://bakas.test.\n";
