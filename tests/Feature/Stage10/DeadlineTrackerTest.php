<?php

namespace Tests\Feature\Stage10;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FR-18 deadline / INC tracker: alert-only, role-scoped, no mark mutation,
 * no invented INC completion/conversion policy.
 */
class DeadlineTrackerTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $instructorA = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $instructorB = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $studentA = User::factory()->create([
            'role_code' => 'STUDENT', 'student_number' => 'SYN-A'.$suffix,
        ]);
        $studentB = User::factory()->create([
            'role_code' => 'STUDENT', 'student_number' => 'SYN-B'.$suffix,
        ]);

        $now = now('UTC');

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT',
            'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructorA->user_id,
        ]);

        $makeSection = function (string $subjectCode, string $sectionCode, User $instructor, string $deadline, string $cutoff) use ($departmentId, $termId) {
            $subjectId = DB::table('subjects')->insertGetId([
                'department_id' => $departmentId, 'subject_code' => $subjectCode, 'subject_title' => 'Synthetic Subject '.$subjectCode,
                'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
            ]);
            $sectionId = DB::table('class_sections')->insertGetId([
                'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => $sectionCode,
                'instructor_user_id' => $instructor->user_id,
                'grade_submission_deadline_utc' => $deadline,
                'late_change_cutoff_utc' => $cutoff,
                'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
            ]);

            $definition = [
                'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
                'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
            ];

            DB::statement(
                'INSERT INTO dbo.grade_formula_versions
                    (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
                 VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
                [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('22', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
            );

            $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

            return [$sectionId, $formulaId];
        };

        // Section A: deadline already past; its numeric entry was submitted late.
        $deadlineA = $now->copy()->subDays(2);
        [$sectionA, $formulaA] = $makeSection(
            'ITA'.$suffix, 'SECA'.$suffix, $instructorA,
            $deadlineA->format('Y-m-d H:i:s'), $now->copy()->subDay()->format('Y-m-d H:i:s')
        );
        $enrollmentA = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionA, 'student_user_id' => $studentA->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $instructorA->user_id,
        ]);
        DB::table('grade_entries')->insert([
            'enrollment_id' => $enrollmentA, 'formula_version_id' => $formulaA,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructorA->user_id,
            'submitted_at_utc' => $deadlineA->copy()->addDay()->format('Y-m-d H:i:s'),
        ]);

        // Section B: future deadline; one INC entry.
        [$sectionB, $formulaB] = $makeSection(
            'ITB'.$suffix, 'SECB'.$suffix, $instructorB,
            $now->copy()->addDays(30)->format('Y-m-d H:i:s'), $now->copy()->addDays(44)->format('Y-m-d H:i:s')
        );
        $enrollmentB = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionB, 'student_user_id' => $studentB->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $instructorB->user_id,
        ]);
        DB::table('grade_entries')->insert([
            'enrollment_id' => $enrollmentB, 'formula_version_id' => $formulaB,
            'entry_state' => 'SUBMITTED', 'mark_type' => 'INC',
            'submitted_by' => $instructorB->user_id,
            'submitted_at_utc' => $now->copy()->subDay()->format('Y-m-d H:i:s'),
        ]);

        return compact(
            'registrar', 'instructorA', 'instructorB', 'studentA', 'studentB',
            'suffix', 'sectionA', 'sectionB'
        );
    }

    public function test_registrar_sees_all_deadlines_late_flag_and_inc_register(): void
    {
        $ctx = $this->buildScenario();

        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/registrar/deadlines')
            ->assertOk()
            ->assertSee('SECA'.$ctx['suffix'])
            ->assertSee('SECB'.$ctx['suffix'])
            ->assertSee('Past deadline')
            ->assertSee('Late submissions recorded (1)')
            ->assertSee('SYN-B'.$ctx['suffix'])
            ->assertSee('INC register')
            ->assertSee('no approved institutional INC rule');
    }

    public function test_instructor_tracker_is_scoped_to_own_sections(): void
    {
        $ctx = $this->buildScenario();

        $this->actingAs($ctx['instructorA'])->withSession($this->activeSession())
            ->get('/instructor/deadlines')
            ->assertOk()
            ->assertSee('SECA'.$ctx['suffix'])
            ->assertDontSee('SECB'.$ctx['suffix'])
            ->assertDontSee('SYN-B'.$ctx['suffix'])
            ->assertSee('No INC entries in scope');

        $this->actingAs($ctx['instructorB'])->withSession($this->activeSession())
            ->get('/instructor/deadlines')
            ->assertOk()
            ->assertSee('SECB'.$ctx['suffix'])
            ->assertSee('SYN-B'.$ctx['suffix'])
            ->assertDontSee('SECA'.$ctx['suffix']);
    }

    public function test_student_tracker_shows_only_own_deadlines_and_marks(): void
    {
        $ctx = $this->buildScenario();

        $this->actingAs($ctx['studentB'])->withSession($this->activeSession())
            ->get('/student/deadlines')
            ->assertOk()
            ->assertSee('ITB'.$ctx['suffix'])
            ->assertSee('INC')
            ->assertDontSee('ITA'.$ctx['suffix']);

        $this->actingAs($ctx['studentA'])->withSession($this->activeSession())
            ->get('/student/deadlines')
            ->assertOk()
            ->assertSee('Past deadline')
            ->assertSee('1.9')
            ->assertDontSee('ITB'.$ctx['suffix'])
            ->assertSee('You have no INC or DR marks');
    }

    public function test_tracker_routes_are_role_gated(): void
    {
        $ctx = $this->buildScenario();

        $this->actingAs($ctx['studentA'])->withSession($this->activeSession())
            ->get('/registrar/deadlines')->assertForbidden();
        $this->actingAs($ctx['studentA'])->withSession($this->activeSession())
            ->get('/instructor/deadlines')->assertForbidden();
        $this->actingAs($ctx['instructorA'])->withSession($this->activeSession())
            ->get('/registrar/deadlines')->assertForbidden();
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/instructor/deadlines')->assertForbidden();
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/student/deadlines')->assertForbidden();
    }
}
