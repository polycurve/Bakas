<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HygieneConfigurationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_single_agent_instruction_source_license_and_security_policy_exist(): void
    {
        $agentsPath = base_path('AGENTS.md');
        $claudePath = base_path('CLAUDE.md');

        $this->assertFileExists($agentsPath);
        $this->assertFileExists($claudePath);
        $this->assertStringContainsString('@AGENTS.md', (string) file_get_contents($claudePath));
        $this->assertNotSame(
            (string) file_get_contents($agentsPath),
            (string) file_get_contents($claudePath),
            'CLAUDE.md must point to AGENTS.md instead of duplicating it.'
        );

        $license = (string) file_get_contents(base_path('LICENSE'));
        $this->assertStringStartsWith('MIT License', $license);
        $this->assertStringContainsString('THE SOFTWARE IS PROVIDED "AS IS"', $license);

        $security = (string) file_get_contents(base_path('SECURITY.md'));
        $this->assertStringContainsString('Reporting a vulnerability', $security);
        $this->assertStringContainsString('private vulnerability reporting', $security);
    }

    public function test_env_example_has_safe_defaults(): void
    {
        $env = (string) file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('APP_DEBUG=false', $env);
        $this->assertStringContainsString('LOG_LEVEL=warning', $env);
        $this->assertStringContainsString('SESSION_ENCRYPT=true', $env);
        $this->assertStringContainsString('DB_TRUST_SERVER_CERTIFICATE=false', $env);
        $this->assertStringNotContainsString('APP_DEBUG=true', $env);
        $this->assertStringNotContainsString('LOG_LEVEL=debug', $env);
    }

    public function test_provisioning_scripts_do_not_pass_passwords_via_argv(): void
    {
        $logins = (string) file_get_contents(base_path('database/provisioning/01_create_logins.sql'));
        $this->assertStringContainsString('$(BAKAS_APP_PASSWORD)', $logins);
        $this->assertStringContainsString('$(BAKAS_MIGRATION_PASSWORD)', $logins);
        $this->assertStringNotContainsString('$(BakasAppPassword)', $logins);
        $this->assertStringNotContainsString('$(BakasMigrationPassword)', $logins);

        $readme = (string) file_get_contents(base_path('database/provisioning/README.md'));
        $this->assertStringContainsString('BAKAS_APP_PASSWORD', $readme);
        $this->assertStringNotContainsString('-v "BakasAppPassword=', $readme);

        $workflow = (string) file_get_contents(base_path('.github/workflows/ci.yml'));
        $this->assertStringNotContainsString('-v "BakasAppPassword=', $workflow);
        $this->assertStringContainsString('01_create_logins.sql', $workflow);
    }

    public function test_grant_gate_revokes_stale_grants_and_keeps_only_the_required_procedures(): void
    {
        $script = (string) file_get_contents(base_path('database/provisioning/03_grant_application_execute.sql'));
        $this->assertStringContainsString('REVOKE EXECUTE ON OBJECT::', $script);
        $this->assertStringContainsString('@StaleGrants', $script);

        $runGate = function () use ($script): void {
            $batches = preg_split('/^\s*GO\s*$/mi', $script) ?: [];

            foreach ($batches as $batch) {
                $batch = trim($batch);
                if ($batch !== '') {
                    DB::unprepared($batch);
                }
            }
        };

        $countRequiredGrants = function (): int {
            return (int) DB::selectOne(
                "SELECT COUNT(*) AS total
                 FROM sys.database_permissions p
                 JOIN sys.database_principals r ON r.principal_id = p.grantee_principal_id
                 WHERE r.name = 'bakas_application_role'
                   AND p.class = 1
                   AND p.permission_name = 'EXECUTE'
                   AND p.state = 'G'"
            )->total;
        };

        $appenderGrant = function (): int {
            return (int) DB::selectOne(
                "SELECT COUNT(*) AS total
                 FROM sys.database_permissions p
                 JOIN sys.database_principals r ON r.principal_id = p.grantee_principal_id
                 WHERE r.name = 'bakas_application_role'
                   AND p.class = 1
                   AND p.permission_name = 'EXECUTE'
                   AND p.state = 'G'
                   AND p.major_id = OBJECT_ID('dbo.usp_AppendLedgerEvent')"
            )->total;
        };

        // Clean grant state, then prove the gate ends at exactly the required 27.
        $runGate();
        $this->assertSame(27, $countRequiredGrants());
        $this->assertSame(0, $appenderGrant());

        // Simulate a stale/accidental EXECUTE grant on the internal appender.
        DB::statement('GRANT EXECUTE ON OBJECT::dbo.usp_AppendLedgerEvent TO bakas_application_role');
        $this->assertSame(1, $appenderGrant());
        $this->assertSame(28, $countRequiredGrants());

        // Re-running the gate must revoke it again, not merely check existence.
        $runGate();
        $this->assertSame(0, $appenderGrant());
        $this->assertSame(27, $countRequiredGrants());
    }
}
