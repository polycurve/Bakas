<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_bakas_tables_exist_and_physical_count_is_18(): void
    {
        $tables = collect(DB::select("SELECT name FROM sys.tables WHERE schema_id = SCHEMA_ID('dbo')"))
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        $expected = collect([
            'academic_departments',
            'academic_terms',
            'audit_logs',
            'class_sections',
            'enrollments',
            'grade_change_approvals',
            'grade_change_requests',
            'grade_concern_tickets',
            'grade_entries',
            'grade_formula_versions',
            'grade_ledger',
            'grade_slips',
            'ledger_head',
            'migrations',
            'passkeys',
            'password_reset_tokens',
            'subjects',
            'users',
        ])->sort()->values()->all();

        $this->assertSame($expected, $tables);
        $this->assertCount(18, $tables);
    }

    public function test_ledger_head_singleton_is_initialized(): void
    {
        $rows = DB::select('SELECT head_id, last_sequence, last_hash FROM dbo.ledger_head');

        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]->head_id);
        $this->assertSame(0, (int) $rows[0]->last_sequence);
        $this->assertNull($rows[0]->last_hash);
    }

    public function test_filtered_unique_indexes_exist(): void
    {
        $indexes = collect(DB::select('SELECT name FROM sys.indexes WHERE has_filter = 1 AND name IS NOT NULL'))
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            'UX_grade_change_one_open_per_grade',
            'UX_grade_slips_one_valid_per_student_term',
            'UX_users_student_number_present',
        ], $indexes);
    }

    public function test_users_role_check_constraint_rejects_unknown_role(): void
    {
        $this->expectException(QueryException::class);

        DB::statement(
            "INSERT INTO dbo.users (person_key, email, display_name, role_code, password)
             VALUES (NEWID(), 'invalid-role@example.test', 'Invalid Role', 'SUPERADMIN', 'hash')"
        );
    }

    public function test_grade_entries_mark_type_and_state_are_separated(): void
    {
        $columns = collect(DB::select(
            "SELECT name FROM sys.columns WHERE object_id = OBJECT_ID('dbo.grade_entries')"
        ))->pluck('name')->all();

        $this->assertContains('entry_state', $columns);
        $this->assertContains('mark_type', $columns);
    }
}
