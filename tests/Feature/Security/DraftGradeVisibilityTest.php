<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P0-04: students must never see DRAFT (or VOIDED) grades in the student
 * portal, deadline tracker, or slip views. Only SUBMITTED/FINAL entries are
 * student-visible, filtered in the query itself.
 */
class DraftGradeVisibilityTest extends TestCase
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
     * Build one enrolled section (one subject) per entry state for a student.
     *
     * @return array<string, mixed>
     */
    private function buildStudentEntries(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix]);
        $draftOnlyStudent = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-D'.$suffix]);
        $otherStudent = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-O'.$suffix]);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);

        $makeEntry = function (string $code, string $state, ?string $markType, ?string $percentage, ?string $grade, ?User $owner = null) use ($instructor, $student, $departmentId, $termId, $suffix): array {
            $owner ??= $student;

            $subjectId = DB::table('subjects')->insertGetId([
                'department_id' => $departmentId, 'subject_code' => $code.$suffix, 'subject_title' => 'Synthetic '.$code,
                'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
            ]);
            $sectionId = DB::table('class_sections')->insertGetId([
                'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId,
                'section_code' => 'SEC'.$code.$suffix, 'instructor_user_id' => $instructor->user_id,
                'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
                'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
                'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
            ]);
            $enrollmentId = DB::table('enrollments')->insertGetId([
                'section_id' => $sectionId, 'student_user_id' => $owner->user_id,
                'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
            ]);
            $entryId = DB::table('grade_entries')->insertGetId([
                'enrollment_id' => $enrollmentId,
                'component_scores_json' => $percentage !== null ? json_encode(['FINAL' => $percentage]) : null,
                'percentage_raw' => $percentage !== null ? number_format((float) $percentage, 8, '.', '') : null,
                'percentage_normalized' => $percentage,
                'seait_grade' => $grade,
                'entry_state' => $state,
                'mark_type' => $markType,
                'submitted_by' => $state === 'DRAFT' ? null : $instructor->user_id,
                'submitted_at_utc' => $state === 'DRAFT' ? null : now('UTC')->format('Y-m-d H:i:s'),
            ]);

            return ['subjectCode' => $code.$suffix, 'sectionId' => $sectionId, 'enrollmentId' => $enrollmentId, 'entryId' => $entryId];
        };

        return [
            'instructor' => $instructor,
            'registrar' => $registrar,
            'student' => $student,
            'draftOnlyStudent' => $draftOnlyStudent,
            'otherStudent' => $otherStudent,
            'termId' => $termId,
            'submitted' => $makeEntry('SUBA', 'SUBMITTED', 'NUMERIC', '89.0', '1.9'),
            'final' => $makeEntry('FINB', 'FINAL', 'NUMERIC', '80.0', '2.5'),
            'draft' => $makeEntry('DRFC', 'DRAFT', 'NUMERIC', '95.0', '1.4'),
            'voided' => $makeEntry('VOID', 'VOIDED', 'NUMERIC', '70.0', '3.0'),
            'draftInc' => $makeEntry('DINC', 'DRAFT', 'INC', null, null),
            'submittedInc' => $makeEntry('SINC', 'SUBMITTED', 'INC', null, null),
            'draftOnly' => $makeEntry('ONLY', 'DRAFT', 'NUMERIC', '66.0', '2.9', $draftOnlyStudent),
            'otherSubmitted' => $makeEntry('OTHR', 'SUBMITTED', 'NUMERIC', '75.0', '2.8', $otherStudent),
        ];
    }

    public function test_student_grades_list_shows_only_submitted_and_final_entries(): void
    {
        $ctx = $this->buildStudentEntries();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades')
            ->assertOk()
            ->assertSee($ctx['submitted']['subjectCode'])
            ->assertSee('1.9')
            ->assertSee($ctx['final']['subjectCode'])
            ->assertSee('2.5')
            ->assertDontSee($ctx['draft']['subjectCode'])
            ->assertDontSee('>1.4<')
            ->assertDontSee('95.0')
            ->assertDontSee($ctx['voided']['subjectCode'])
            ->assertDontSee($ctx['otherSubmitted']['subjectCode']);
    }

    public function test_student_with_only_draft_grades_sees_honest_empty_state(): void
    {
        $ctx = $this->buildStudentEntries();

        $this->actingAs($ctx['draftOnlyStudent'])->withSession($this->activeSession())
            ->get('/student/grades')
            ->assertOk()
            ->assertSee('No grade records yet.')
            ->assertDontSee($ctx['draftOnly']['subjectCode'])
            ->assertDontSee('2.9');
    }

    public function test_grade_history_is_hidden_for_draft_and_visible_for_submitted_entries(): void
    {
        $ctx = $this->buildStudentEntries();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades/'.$ctx['submitted']['entryId'].'/history')
            ->assertOk();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades/'.$ctx['draft']['entryId'].'/history')
            ->assertNotFound();

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades/'.$ctx['voided']['entryId'].'/history')
            ->assertNotFound();
    }

    public function test_student_deadline_tracker_never_shows_draft_marks(): void
    {
        $ctx = $this->buildStudentEntries();

        $response = $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/deadlines')
            ->assertOk()
            ->assertSee('1.9')
            ->assertDontSee('1.4 (DRAFT)')
            ->assertDontSee('(DRAFT)')
            ->assertDontSee('DRAFT');
    }

    public function test_issued_slip_snapshot_excludes_draft_and_voided_entries(): void
    {
        $ctx = $this->buildStudentEntries();

        $issued = app(SlipService::class)->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);

        $snapshot = json_decode((string) DB::table('grade_slips')->where('grade_slip_id', $issued['slip_id'])->value('snapshot_bytes'), true);
        $codes = array_column($snapshot['grades'], 'subject_code');
        sort($codes);

        $expected = [$ctx['submitted']['subjectCode'], $ctx['final']['subjectCode'], $ctx['submittedInc']['subjectCode']];
        sort($expected);

        $this->assertSame($expected, $codes);
        $this->assertNotContains($ctx['draft']['subjectCode'], $codes);
        $this->assertNotContains($ctx['voided']['subjectCode'], $codes);
        $this->assertNotContains($ctx['draftInc']['subjectCode'], $codes);

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/slips')
            ->assertOk()
            ->assertSeeText('Valid');
    }
}
