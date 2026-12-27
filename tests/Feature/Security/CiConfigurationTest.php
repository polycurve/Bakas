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
            'sqlsrv-5.14.0',
            'pdo_sqlsrv-5.14.0',
            'coverage: pcov',
            'vendor/bin/phpunit --coverage-text --coverage-clover=coverage.xml',
            'actions/upload-artifact@v4',
            'coverage.xml',
            'composer install --no-interaction',
            'npm ci',
            'npm run build',
            'composer audit --no-interaction',
            'npm audit',
            'php vendor/bin/pint --test',
            'database/provisioning/01_create_logins.sql',
            'database/provisioning/02_configure_database.sql',
            'database/provisioning/03_grant_application_execute.sql',
            'php artisan migrate --env=migration --force',
        ] as $command) {
            $this->assertStringContainsString($command, $workflow, "CI workflow is missing: {$command}");
        }

        // Coverage is reported only: no minimum/coverage gate may be added silently.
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
