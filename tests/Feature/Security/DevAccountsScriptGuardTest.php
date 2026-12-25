<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/**
 * P0-01: scripts/make-dev-accounts.php must refuse non-local settings before
 * opening any database connection, must not accept passwords via argv, and
 * must use unique passwords/audit rows when it does run.
 *
 * These tests only exercise the refusal paths (no database access):
 * the script exits non-zero before connecting.
 */
class DevAccountsScriptGuardTest extends TestCase
{
    /**
     * @param  array<string, string>  $envOverrides
     * @param  array<int, string>  $args
     * @return array{exit: int, output: string}
     */
    private function runScript(array $envOverrides = [], array $args = []): array
    {
        $env = getenv();
        if (! is_array($env)) {
            $env = [];
        }
        foreach ($envOverrides as $key => $value) {
            $env[$key] = $value;
        }

        $command = array_merge([PHP_BINARY, base_path('scripts/make-dev-accounts.php')], $args);
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, base_path(), $env);
        $this->assertIsResource($process, 'Could not start the dev accounts script.');

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return ['exit' => $exit, 'output' => ((string) $stdout).((string) $stderr)];
    }

    public function test_refuses_when_app_env_is_not_local(): void
    {
        $result = $this->runScript([
            'APP_ENV' => 'production',
            'DB_HOST' => '127.0.0.1',
            'DB_DATABASE' => 'bakas',
        ]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('Refusing', $result['output']);
        $this->assertStringContainsString('APP_ENV', $result['output']);
    }

    public function test_refuses_non_local_database_host(): void
    {
        $result = $this->runScript([
            'APP_ENV' => 'local',
            'DB_HOST' => '10.255.255.1',
            'DB_DATABASE' => 'bakas',
        ]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('Refusing', $result['output']);
        $this->assertStringContainsString('local', strtolower($result['output']));
    }

    public function test_refuses_database_name_outside_dev_allowlist(): void
    {
        $result = $this->runScript([
            'APP_ENV' => 'local',
            'DB_HOST' => '127.0.0.1',
            'DB_DATABASE' => 'bakas_prod',
        ]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('Refusing', $result['output']);
        $this->assertStringContainsString('allowlist', strtolower($result['output']));
    }

    public function test_refuses_password_supplied_via_argv(): void
    {
        $result = $this->runScript(
            ['APP_ENV' => 'local', 'DB_HOST' => '127.0.0.1', 'DB_DATABASE' => 'bakas'],
            ['--password=Example-Pass-123!']
        );

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('Refusing', $result['output']);
        $this->assertStringContainsString('--password', $result['output']);
    }
}
