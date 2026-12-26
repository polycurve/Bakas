<?php

namespace Tests\Feature\Stage9;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditViewsTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
    private function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

    public function test_registrar_and_auditor_can_view_the_ledger_verification_page(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $auditor = User::factory()->create(['role_code' => 'AUDITOR', 'two_factor_confirmed_at' => now()]);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/ledger/verify')
            ->assertOk()
            ->assertSee('Chain valid');

        $this->actingAs($auditor)->withSession($this->activeSession())
            ->get('/auditor/ledger/verify')
            ->assertOk()
            ->assertSee('Chain valid');

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->get('/registrar/ledger/verify')->assertForbidden();
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->get('/auditor/ledger/verify')->assertForbidden();
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/auditor/ledger/verify')->assertForbidden();
    }

    public function test_ledger_verification_reports_invalid_chain_and_reconciliation_mismatches(): void
    {
        $auditor = User::factory()->create(['role_code' => 'AUDITOR', 'two_factor_confirmed_at' => now()]);

        // A submitted grade entry with no ledger event => current-state mismatch.
        $teacher = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT']);
        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'D1', 'department_name' => 'Dept', 'college_name' => 'College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T1', 'academic_year' => '2026-2027', 'semester_name' => 'First',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $teacher->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'S1', 'subject_title' => 'Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'A',
            'instructor_user_id' => $teacher->user_id,
            'grade_submission_deadline_utc' => '2026-12-19 23:59:00',
            'late_change_cutoff_utc' => '2027-01-09 23:59:00',
            'section_status' => 'OPEN', 'created_by' => $teacher->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $teacher->user_id,
        ]);
        DB::table('grade_entries')->insert([
            'enrollment_id' => $enrollmentId,
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'NUMERIC',
            'submitted_by' => $teacher->user_id,
            'submitted_at_utc' => '2026-12-01 00:00:00',
        ]);

        $this->actingAs($auditor)->withSession($this->activeSession())
            ->get('/auditor/ledger/verify')
            ->assertOk()
            ->assertSee('No ledger event exists for this submitted grade entry.');

        // Tampering ledger_head makes the chain invalid and is reported.
        DB::statement(
            'UPDATE dbo.ledger_head SET last_hash = CONVERT(BINARY(32), ?, 1) WHERE head_id = 1',
            ['0x'.str_repeat('22', 32)]
        );

        $this->actingAs($auditor)->withSession($this->activeSession())
            ->get('/auditor/ledger/verify')
            ->assertOk()
            ->assertSee('Chain INVALID');
    }

    public function test_auditor_security_events_view_is_redacted_and_role_restricted(): void
    {
        $auditor = User::factory()->create(['role_code' => 'AUDITOR', 'two_factor_confirmed_at' => now()]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);

        DB::table('audit_logs')->insert([
            'actor_user_id' => null,
            'event_category' => 'SECURITY',
            'event_name' => 'SYNTHETIC_PROBE_EVENT',
            'target_type' => 'users',
            'target_id' => '1',
            'result' => 'SUCCESS',
            'ip_address' => '192.168.10.55',
            'user_agent' => 'SyntheticAgent/1.0-Secret',
            'correlation_id' => (string) Str::uuid(),
            'details_json' => json_encode(['probe' => 'details-secret']),
            'occurred_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $response = $this->actingAs($auditor)->withSession($this->activeSession())
            ->get('/auditor/security-events');

        $response->assertOk()
            ->assertSee('Synthetic probe event')
            ->assertDontSee('SYNTHETIC_PROBE_EVENT')
            ->assertSee('192.168.10.x')
            ->assertDontSee('192.168.10.55')
            ->assertDontSee('SyntheticAgent/1.0-Secret')
            ->assertDontSee('details-secret');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/auditor/security-events')->assertForbidden();

        // Auditor is read-only: administrative endpoints are forbidden.
        $this->actingAs($auditor)->withSession($this->activeSession())
            ->get('/admin/users')->assertForbidden();
    }
}
