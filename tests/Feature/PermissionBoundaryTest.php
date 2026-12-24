<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PermissionBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureConnections();
        $this->applyProvisioningPermissions();
    }

    private function configureConnections(): void
    {
        $base = [
            'driver' => 'sqlsrv',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'bakas_test'),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'encrypt' => env('DB_ENCRYPT', 'yes'),
            'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ];

        config([
            'database.connections.sqlsrv_admin' => $base + [
                'username' => env('DB_USERNAME'),
                'password' => env('DB_PASSWORD'),
            ],
            'database.connections.sqlsrv_app' => $base + [
                'username' => env('BAKAS_APP_DB_USERNAME', 'bakas_app_login'),
                'password' => env('BAKAS_APP_DB_PASSWORD', ''),
            ],
        ]);
    }

    private function applyProvisioningPermissions(): void
    {
        $sql = file_get_contents(base_path('database/provisioning/02_configure_database.sql'));

        foreach (preg_split('/^\s*GO\s*$/mi', $sql) as $batch) {
            if (trim($batch) === '') {
                continue;
            }

            DB::connection('sqlsrv_admin')->unprepared($batch);
        }
    }

    private function assertPermissionDenied(string $sql): void
    {
        try {
            DB::connection('sqlsrv_app')->statement($sql);
            $this->fail('Expected a permission denial for: '.$sql);
        } catch (QueryException $e) {
            $this->assertStringContainsString('permission was denied', strtolower($e->getMessage()));
        }
    }

    public function test_runtime_login_can_select_all_fifteen_business_tables(): void
    {
        $tables = [
            'academic_departments',
            'users',
            'academic_terms',
            'subjects',
            'class_sections',
            'enrollments',
            'grade_formula_versions',
            'grade_entries',
            'grade_change_requests',
            'grade_change_approvals',
            'grade_slips',
            'grade_concern_tickets',
            'grade_ledger',
            'ledger_head',
            'audit_logs',
        ];

        foreach ($tables as $table) {
            $rows = DB::connection('sqlsrv_app')->select("SELECT TOP 1 * FROM dbo.[{$table}]");
            $this->assertIsArray($rows, "SELECT should be allowed on dbo.{$table}");
        }
    }

    public function test_runtime_login_cannot_insert_update_or_delete_business_tables(): void
    {
        $this->assertPermissionDenied(
            "INSERT INTO dbo.audit_logs (event_category, event_name, result, correlation_id)
             VALUES ('TEST', 'PERMISSION_PROBE', 'SUCCESS', NEWID())"
        );

        $this->assertPermissionDenied("UPDATE dbo.users SET display_name = 'probe' WHERE user_id = 0");

        $this->assertPermissionDenied('DELETE FROM dbo.ledger_head');

        $this->assertPermissionDenied(
            "INSERT INTO dbo.grade_concern_tickets (enrollment_id, student_user_id, category, message)
             VALUES (0, 0, 'TEST', 'probe')"
        );
    }

    public function test_runtime_login_cannot_execute_internal_ledger_append_procedure(): void
    {
        $this->assertPermissionDenied(
            "DECLARE @seq BIGINT;
             DECLARE @eid UNIQUEIDENTIFIER = '00000000-0000-0000-0000-000000000001';
             DECLARE @rt DATETIME2(6) = '2026-01-01T00:00:00';
             EXEC dbo.usp_AppendLedgerEvent
                @event_id = @eid,
                @event_type = 'TEST',
                @aggregate_type = 'TEST',
                @aggregate_id = 1,
                @actor_user_id = 1,
                @recorded_at_utc = @rt,
                @canonical_event_bytes = 0x01,
                @entry_hash = 0x0102030405060708090A0B0C0D0E0F101112131415161718191A1B1C1D1E1F20,
                @key_version = 'v1',
                @expected_previous_sequence = 0,
                @sequence_no = @seq OUTPUT"
        );
    }

    public function test_owner_executed_procedure_writes_through_ownership_chain_despite_deny(): void
    {
        DB::connection('sqlsrv_admin')->statement(
            'GRANT EXECUTE ON OBJECT::dbo.usp_AppendAuditLog TO [bakas_application_role];'
        );

        $correlation = (string) Str::uuid();

        try {
            $rows = DB::connection('sqlsrv_app')->select(
                "DECLARE @id BIGINT;
                 EXEC dbo.usp_AppendAuditLog
                    @event_category = 'SECURITY',
                    @event_name = 'OWNERSHIP_CHAIN_PROBE',
                    @result = 'SUCCESS',
                    @correlation_id = ?,
                    @details_json = NULL,
                    @audit_log_id = @id OUTPUT;
                 SELECT @id AS audit_log_id;",
                [$correlation]
            );

            $this->assertNotEmpty($rows);
            $auditLogId = (int) $rows[0]->audit_log_id;
            $this->assertGreaterThan(0, $auditLogId);

            $row = DB::connection('sqlsrv_admin')->selectOne(
                'SELECT audit_log_id, event_name, correlation_id FROM dbo.audit_logs WHERE audit_log_id = ?',
                [$auditLogId]
            );

            $this->assertNotNull($row);
            $this->assertSame('OWNERSHIP_CHAIN_PROBE', $row->event_name);
        } finally {
            DB::connection('sqlsrv_admin')->statement(
                'REVOKE EXECUTE ON OBJECT::dbo.usp_AppendAuditLog FROM [bakas_application_role];'
            );
            DB::connection('sqlsrv_admin')->statement(
                'DELETE FROM dbo.audit_logs WHERE event_name = ? AND correlation_id = ?',
                ['OWNERSHIP_CHAIN_PROBE', $correlation]
            );
        }
    }

    public function test_audit_procedure_rejects_sensitive_keys_in_details_json(): void
    {
        DB::connection('sqlsrv_admin')->statement(
            'GRANT EXECUTE ON OBJECT::dbo.usp_AppendAuditLog TO [bakas_application_role];'
        );

        try {
            DB::connection('sqlsrv_app')->statement(
                "DECLARE @id BIGINT;
                 EXEC dbo.usp_AppendAuditLog
                    @event_category = 'SECURITY',
                    @event_name = 'SENSITIVE_KEY_PROBE',
                    @result = 'SUCCESS',
                    @details_json = N'{\"password\":\"leak\"}',
                    @audit_log_id = @id OUTPUT;"
            );

            $this->fail('Audit procedure should reject forbidden sensitive keys.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('forbidden sensitive key', strtolower($e->getMessage()));
        } finally {
            DB::connection('sqlsrv_admin')->statement(
                'REVOKE EXECUTE ON OBJECT::dbo.usp_AppendAuditLog FROM [bakas_application_role];'
            );
        }
    }

    public function test_grant_gate_throws_when_required_procedures_are_missing(): void
    {
        $this->expectException(QueryException::class);

        $sql = file_get_contents(base_path('database/provisioning/03_grant_application_execute.sql'));

        foreach (preg_split('/^\s*GO\s*$/mi', $sql) as $batch) {
            if (trim($batch) === '') {
                continue;
            }

            DB::connection('sqlsrv_admin')->unprepared($batch);
        }
    }

    public function test_runtime_pdo_session_has_quoted_identifier_on_for_filtered_indexes(): void
    {
        $row = DB::connection('sqlsrv_app')->selectOne(
            "SELECT SESSIONPROPERTY('QUOTED_IDENTIFIER') AS quoted_identifier,
                    SESSIONPROPERTY('ANSI_NULLS') AS ansi_nulls"
        );

        $this->assertSame(1, (int) $row->quoted_identifier);
        $this->assertSame(1, (int) $row->ansi_nulls);
    }
}
