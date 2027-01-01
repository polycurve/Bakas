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
        $files = [
            base_path('database/provisioning/02_configure_database.sql'),
            base_path('database/provisioning/03_grant_application_execute.sql'),
        ];

        foreach ($files as $file) {
            $sql = file_get_contents($file);

            foreach (preg_split('/^\s*GO\s*$/mi', $sql) as $batch) {
                if (trim($batch) === '') {
                    continue;
                }

                DB::connection('sqlsrv_admin')->unprepared($batch);
            }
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
                'DELETE FROM dbo.audit_logs WHERE event_name = ? AND correlation_id = ?',
                ['OWNERSHIP_CHAIN_PROBE', $correlation]
            );
        }
    }

    public function test_audit_procedure_rejects_sensitive_keys_in_details_json(): void
    {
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
        }
    }

    public function test_gate_grants_execute_on_all_required_procedures_but_not_internal_ledger_append(): void
    {
        $required = [
            'usp_ProvisionUser', 'usp_UpdateUserAccount', 'usp_SetUserTwoFactorSecret',
            'usp_ConfirmUserTwoFactor', 'usp_ConsumeTotpStep', 'usp_DisableUserTwoFactor',
            'usp_ResetUserMfa', 'usp_ReplaceRecoveryCodes', 'usp_UpdatePasswordHash',
            'usp_UpdateLastLogin', 'usp_SaveAcademicDepartment', 'usp_SaveAcademicTerm',
            'usp_SaveSubject', 'usp_SaveClassSection', 'usp_SaveEnrollment',
            'usp_SaveGradeFormula', 'usp_SaveGradeDraft', 'usp_SubmitGradeSheet',
            'usp_CreateGradeChangeRequest', 'usp_RecordGradeChangeDecision',
            'usp_ApplyApprovedGradeChange', 'usp_IssueGradeSlip', 'usp_RevokeGradeSlip',
            'usp_CreateGradeConcernTicket', 'usp_UpdateGradeConcernTicket', 'usp_AppendAuditLog',
            'usp_MarkNotificationsRead',
        ];

        $grants = collect(DB::connection('sqlsrv_admin')->select(
            "SELECT OBJECT_NAME(major_id) AS proc_name
             FROM sys.database_permissions
             WHERE permission_name = 'EXECUTE'
               AND state = 'G'
               AND grantee_principal_id = DATABASE_PRINCIPAL_ID('bakas_application_role')"
        ))->pluck('proc_name')->sort()->values()->all();

        $this->assertCount(27, $required);
        $this->assertContains('usp_AppendAuditLog', $grants);

        foreach ($required as $proc) {
            $this->assertContains($proc, $grants, "Missing EXECUTE grant on {$proc}");
        }

        $this->assertNotContains('usp_AppendLedgerEvent', $grants);
    }

    public function test_runtime_role_can_allocate_grade_slip_ids_via_sequence(): void
    {
        $permission = DB::connection('sqlsrv_app')->selectOne(
            "SELECT HAS_PERMS_BY_NAME('dbo.seq_grade_slip_id', 'OBJECT', 'UPDATE') AS can_update"
        );

        $this->assertSame(1, (int) $permission->can_update);

        $next = DB::connection('sqlsrv_app')->selectOne('SELECT NEXT VALUE FOR dbo.seq_grade_slip_id AS v');
        $this->assertGreaterThanOrEqual(1, (int) $next->v);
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
