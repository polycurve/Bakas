<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Slips\SlipService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Throwable;

/**
 * P1-07: slip issuance robustness — sequence-allocated slip IDs (no MAX+1
 * race), PDF rendered before commit (render failure leaves nothing issued
 * and is retryable), snapshot respects enrollment status, and student PDF
 * downloads verify snapshot signature/hash before rendering.
 */
class SlipIssuanceIntegrityTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
            'bakas.slips.active_key_version' => 'v1',
            'bakas.slips.keys' => ['v1' => str_repeat('cd', 32)],
        ]);
    }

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

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(string $enrollmentStatus = 'ENROLLED'): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix]);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'IT'.$suffix, 'subject_title' => 'Synthetic Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id,
            'enrollment_status' => $enrollmentStatus, 'created_by' => $instructor->user_id,
        ]);
        DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'registrar', 'student', 'sectionId', 'enrollmentId', 'termId', 'suffix');
    }

    public function test_slip_ids_are_sequence_allocated_and_duplicates_cannot_collide(): void
    {
        $ctx = $this->buildScenario();
        $slips = app(SlipService::class);

        $first = $slips->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
        $second = $slips->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);

        $this->assertNotSame($first['slip_id'], $second['slip_id']);
        $this->assertGreaterThan($first['slip_id'], $second['slip_id']);
        $this->assertSame(2, DB::table('grade_slips')->count());

        // The dedicated sequence exists (not a table; counts unchanged).
        $sequence = DB::selectOne("SELECT COUNT(*) AS c FROM sys.sequences WHERE name = 'seq_grade_slip_id'");
        $this->assertSame(1, (int) $sequence->c);
        $this->assertSame(18, (int) DB::selectOne('SELECT COUNT(*) AS c FROM sys.tables')->c);

        // Reusing an already-issued explicit slip ID is rejected by the
        // procedure boundary instead of silently colliding/duplicating.
        try {
            DB::transaction(function () use ($ctx, $first): void {
                DB::select(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_IssueGradeSlip
                        @actor_user_id = ?, @student_user_id = ?, @term_id = ?, @version_no = ?,
                        @snapshot_bytes_hex = ?, @snapshot_hash_hex = ?, @signature_hex = ?, @signing_key_version = ?,
                        @verification_token_hash_hex = ?, @event_id = ?, @recorded_at_utc = ?,
                        @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?,
                        @expected_previous_sequence = ?, @grade_slip_id = @id OUTPUT;
                     SELECT @id AS grade_slip_id;',
                    [
                        $first['slip_id'],
                        $ctx['registrar']->user_id, $ctx['student']->user_id, $ctx['termId'], 99,
                        '0x7B7D', '0x'.str_repeat('11', 32), '0x'.str_repeat('22', 32), 'v1',
                        '0x'.str_repeat('33', 32), (string) Str::uuid(), now('UTC')->format('Y-m-d H:i:s'),
                        '0x7B7D', '0x'.str_repeat('44', 32), 'v1',
                        (int) DB::table('ledger_head')->where('head_id', 1)->value('last_sequence'),
                    ]
                );
            });
            $this->fail('Duplicate explicit slip ID was not rejected.');
        } catch (QueryException) {
            $this->assertSame(2, DB::table('grade_slips')->count());
        }
    }

    public function test_pdf_render_failure_leaves_nothing_issued_and_retry_succeeds(): void
    {
        $ctx = $this->buildScenario();
        $slips = app(SlipService::class);

        // Force rendering to fail by temporarily removing the slip PDF view.
        $viewFile = resource_path('views/slips/pdf.blade.php');
        $hiddenViewFile = $viewFile.'.bak-test';
        rename($viewFile, $hiddenViewFile);

        try {
            $slips->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
            $this->fail('Render failure did not surface.');
        } catch (Throwable) {
            // Expected: rendering fails before commit.
        } finally {
            rename($hiddenViewFile, $viewFile);
        }

        $this->assertSame(0, DB::table('grade_slips')->count());
        $this->assertSame(0, DB::table('grade_ledger')->count());

        $issued = $slips->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
        $this->assertStringStartsWith('%PDF', $issued['pdf']);
        $this->assertSame(1, DB::table('grade_slips')->count());
    }

    public function test_withdrawn_enrollment_is_excluded_from_snapshot(): void
    {
        $ctx = $this->buildScenario('WITHDRAWN');

        try {
            app(SlipService::class)->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
            $this->fail('Issuance for a withdrawn enrollment was not rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slip', $e->errors());
        }

        $this->assertSame(0, DB::table('grade_slips')->count());
    }

    public function test_student_slip_pdf_download_verifies_signature_and_hash_before_rendering(): void
    {
        $ctx = $this->buildScenario();
        $issued = app(SlipService::class)->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
        $slipId = $issued['slip_id'];

        $response = $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/slips/'.$slipId.'/pdf')
            ->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));

        $originalHex = DB::selectOne('SELECT CONVERT(VARCHAR(MAX), snapshot_bytes, 1) AS h FROM dbo.grade_slips WHERE grade_slip_id = ?', [$slipId])->h;

        DB::statement('UPDATE dbo.grade_slips SET snapshot_bytes = 0x7B7D WHERE grade_slip_id = ?', [$slipId]);
        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/slips/'.$slipId.'/pdf')
            ->assertForbidden();

        DB::statement('UPDATE dbo.grade_slips SET snapshot_bytes = CONVERT(VARBINARY(MAX), ?, 1) WHERE grade_slip_id = ?', [$originalHex, $slipId]);
        DB::statement('UPDATE dbo.grade_slips SET signature = CONVERT(BINARY(32), ?, 1) WHERE grade_slip_id = ?', ['0x'.str_repeat('99', 32), $slipId]);
        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/slips/'.$slipId.'/pdf')
            ->assertForbidden();
    }
}
