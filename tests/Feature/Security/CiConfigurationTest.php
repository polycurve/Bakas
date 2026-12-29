<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class CiConfigurationTest extends TestCase
{
    public function test_github_actions_workflow_runs_quality_gates_and_sql_server_suite(): void
    {
        $workflowPath = base_path('.github/workflows/ci.yml');
        $this->assertFileExists($workflowPath);

        $workflow = (string) file_get_contents($workflowPath);

        foreach ([
            'mcr.microsoft.com/mssql/server',
            'msodbcsql18',
            // Declared baseline is the PECL-published 5.13.3 (no 5.14.0 on PECL);
            // the workflow asserts the loaded extension version matches exactly.
            'sqlsrv-5.13.3',
            'pdo_sqlsrv-5.13.3',
            'phpversion("sqlsrv")',
            'phpversion("pdo_sqlsrv")',
            'coverage: pcov',
            'vendor/bin/phpunit --coverage-text --coverage-clover=coverage.xml',
            'scripts/coverage-gate.php',
            'actions/upload-artifact@v4',
            'coverage.xml',
            'composer install --no-interaction',
            'npm ci',
            'npm run build',
            'composer audit --no-interaction',
            'npm audit',
            'php vendor/bin/pint --test',
            'vendor/bin/phpstan analyse',
            // ODBC repo via Microsoft's packages-microsoft-prod.deb (keyring + list
            // together); full history checkout so the secret scan covers all commits.
            'packages-microsoft-prod.deb',
            'fetch-depth: 0',
            'gitleaks_8.30.1_linux_x64.tar.gz',
            'gitleaks git .',
            'database/provisioning/01_create_logins.sql',
            'database/provisioning/02_configure_database.sql',
            'database/provisioning/03_grant_application_execute.sql',
            'php artisan migrate --env=migration --force',
        ] as $command) {
            $this->assertStringContainsString($command, $workflow, "CI workflow is missing: {$command}");
        }

        // The 5.14.0 pin is gone (setup-php silently fell back to 5.13.3 behind a
        // warning), and the manual gpg/keyring + duplicate-list bootstrap is gone.
        $this->assertStringNotContainsString('5.14.0', $workflow);
        $this->assertStringNotContainsString('mssql-release.list', $workflow);
        $this->assertStringNotContainsString('microsoft-prod.gpg', $workflow);

        // Coverage gating lives in scripts/coverage-gate.php (per-module floors),
        // not in phpunit --min-* flags.
        $this->assertStringNotContainsString('--min-coverage', $workflow);
        $this->assertStringNotContainsString('--min=', $workflow);
    }

    public function test_local_ci_script_discovers_sqlcmd_and_fails_when_missing(): void
    {
        $script = (string) file_get_contents(base_path('scripts/ci.ps1'));

        $this->assertStringContainsString('function Resolve-Sqlcmd', $script);
        $this->assertStringContainsString('Get-Command sqlcmd', $script);
        $this->assertStringContainsString('SQLCMD_PATH', $script);
        $this->assertStringNotContainsString('skipping restore', $script);
        $this->assertStringNotContainsString('C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\SQLCMD.EXE', $script);
        $this->assertStringContainsString('npm run build', $script);
        $this->assertStringContainsString('npm audit', $script);

        $this->assertMatchesRegularExpression(
            '/sqlcmd not found.*?\$script:stepFailed = \$true/s',
            $script,
            'Missing sqlcmd must fail the restore step, not skip it.'
        );
    }
}
