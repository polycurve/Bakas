<?php

namespace Tests\Feature\Instructor;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GradebookTest extends TestCase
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

    private function definitionJson(string $weights = '30.00,30.00,40.00'): string
    {
        [$q, $o, $e] = explode(',', $weights);

        return (string) json_encode([
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'components' => [
                ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100.00', 'weight_percent' => $q],
                ['code' => 'OUTPUTS', 'label' => 'Outputs', 'maximum_score' => '100.00', 'weight_percent' => $o],
                ['code' => 'EXAMS', 'label' => 'Exams', 'maximum_score' => '100.00', 'weight_percent' => $e],
            ],
        ]);
    }

    private function singleComponentDefinitionJson(): string
    {
        return (string) json_encode([
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'components' => [
                ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100'],
            ],
        ]);
    }

    /**
     * @return array{instructor: User, otherInstructor: User, student: User, sectionId: int, enrollmentId: int}
     */
    private function buildSection(): array
    {
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $otherInstructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT',
            'department_name' => 'Synthetic ICT',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);

        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => '2026-2027-1',
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $instructor->user_id,
        ]);

        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => 'IT101',
            'subject_title' => 'Synthetic Subject',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);

        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'IT101-A',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => '2026-12-19 23:59:00',
            'late_change_cutoff_utc' => '2027-01-09 23:59:00',
            'section_status' => 'OPEN',
            'created_by' => $instructor->user_id,
        ]);

        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId,
            'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $instructor->user_id,
        ]);

        return compact('instructor', 'otherInstructor', 'student', 'sectionId', 'enrollmentId');
    }

    private function createFormulaViaHttp(User $instructor, int $sectionId, ?string $definitionJson = null, string $name = 'Synthetic 30/30/40'): int
    {
        $this->actingAs($instructor)->withSession($this->activeSession())->post(
            '/instructor/sections/'.$sectionId.'/formulas',
            ['formula_name' => $name, 'definition_json' => $definitionJson ?? $this->definitionJson()]
        )->assertRedirect(route('instructor.sections.formulas.index', $sectionId));

        return (int) DB::table('grade_formula_versions')
            ->where('section_id', $sectionId)
            ->orderByDesc('version_no')
            ->value('formula_version_id');
    }

    public function test_non_instructors_cannot_access_instructor_routes(): void
    {
        foreach (['STUDENT', 'REGISTRAR', 'ADMINISTRATOR'] as $role) {
            $user = User::factory()->create(array_merge(
                ['role_code' => $role],
                $role === 'STUDENT' ? [] : ['two_factor_confirmed_at' => now()]
            ));

            $this->actingAs($user)->withSession($this->activeSession())
                ->get('/instructor/sections')->assertForbidden();
        }
    }

    public function test_instructor_only_sees_and_accesses_own_assigned_sections(): void
    {
        $ctx = $this->buildSection();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections')
            ->assertOk()
            ->assertSee('IT101-A');

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook')
            ->assertOk();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/formulas')
            ->assertOk();

        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook')
            ->assertForbidden();

        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())
            ->post('/instructor/sections/'.$ctx['sectionId'].'/formulas', [
                'formula_name' => 'Unauthorized',
                'definition_json' => $this->definitionJson(),
            ])->assertForbidden();
    }

    public function test_instructor_can_create_and_update_formula_version_and_weights_must_total_100(): void
    {
        $ctx = $this->buildSection();

        $formulaId = $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId']);

        $formula = DB::table('grade_formula_versions')->where('formula_version_id', $formulaId)->first();
        $this->assertNotNull($formula);
        $this->assertSame(1, (int) $formula->version_no);
        $this->assertSame($ctx['instructor']->user_id, (int) $formula->created_by);
        $this->assertSame(1, (int) $formula->is_active);
        $this->assertSame(32, strlen((string) $formula->definition_hash));

        // Weights that do not total exactly 100.00 are rejected.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->post(
            '/instructor/sections/'.$ctx['sectionId'].'/formulas',
            ['formula_name' => 'Bad weights', 'definition_json' => $this->definitionJson('33.33,33.33,33.33')]
        )->assertSessionHasErrors('definition_json');

        $this->assertSame(1, DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->count());

        // Editable version can be updated.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->patch('/instructor/formula-versions/'.$formulaId, [
                'formula_name' => 'Renamed 30/30/40',
                'definition_json' => $this->definitionJson(),
            ])->assertRedirect(route('instructor.sections.formulas.index', $ctx['sectionId']));

        $this->assertSame('Renamed 30/30/40', DB::table('grade_formula_versions')->where('formula_version_id', $formulaId)->value('formula_name'));

        // A new version gets version_no 2.
        $secondId = $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId'], $this->definitionJson('40.00,20.00,40.00'), 'Second version');
        $this->assertSame(2, (int) DB::table('grade_formula_versions')->where('formula_version_id', $secondId)->value('version_no'));
    }

    public function test_formula_version_is_locked_once_a_submitted_grade_uses_it(): void
    {
        $ctx = $this->buildSection();
        $formulaId = $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId']);

        DB::table('grade_entries')->insert([
            'enrollment_id' => $ctx['enrollmentId'],
            'formula_version_id' => $formulaId,
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'NUMERIC',
            'submitted_by' => $ctx['instructor']->user_id,
            'submitted_at_utc' => now()->format('Y-m-d H:i:s'),
        ]);

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->patch('/instructor/formula-versions/'.$formulaId, [
                'formula_name' => 'Attempt to edit locked formula',
                'definition_json' => $this->definitionJson('40.00,20.00,40.00'),
            ])->assertSessionHasErrors('definition_json');

        $this->assertSame('Synthetic 30/30/40', DB::table('grade_formula_versions')->where('formula_version_id', $formulaId)->value('formula_name'));
    }

    public function test_instructor_can_save_draft_grade_with_decimal_calculation_and_seait_conversion(): void
    {
        $ctx = $this->buildSection();
        $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId']);

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft',
            [
                'mark_type' => 'NUMERIC',
                'scores' => ['QUIZZES' => '80', 'OUTPUTS' => '90', 'EXAMS' => '95'],
            ]
        )->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();

        $this->assertNotNull($entry);
        $this->assertSame('DRAFT', $entry->entry_state);
        $this->assertSame('NUMERIC', $entry->mark_type);
        $this->assertSame('89.00000000', (string) $entry->percentage_raw);
        $this->assertSame('89.0', (string) $entry->percentage_normalized);
        $this->assertSame('1.9', (string) $entry->seait_grade);

        // Update the same draft through the registry route.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/grade-entries/'.$entry->grade_entry_id,
            [
                'mark_type' => 'NUMERIC',
                'scores' => ['QUIZZES' => '100', 'OUTPUTS' => '100', 'EXAMS' => '100'],
            ]
        )->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $updated = DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->first();
        $this->assertSame('100.00000000', (string) $updated->percentage_raw);
        $this->assertSame('100.0', (string) $updated->percentage_normalized);
        $this->assertSame('1.0', (string) $updated->seait_grade);

        // Gradebook page now renders the draft row.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook')
            ->assertOk()
            ->assertSee($ctx['student']->display_name);
    }

    public function test_rounding_boundary_cases_are_converted_end_to_end(): void
    {
        $ctx = $this->buildSection();
        $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId'], $this->singleComponentDefinitionJson(), 'Single final component');

        $put = function (string $score) use ($ctx) {
            $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
                '/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft',
                ['mark_type' => 'NUMERIC', 'scores' => ['FINAL' => $score]]
            )->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        };

        $put('99.35');
        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertSame('99.35000000', (string) $entry->percentage_raw);
        $this->assertSame('99.4', (string) $entry->percentage_normalized);
        $this->assertSame('1.0', (string) $entry->seait_grade);

        $put('74.95');
        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertSame('75.0', (string) $entry->percentage_normalized);
        $this->assertSame('3.0', (string) $entry->seait_grade);

        $put('74.94');
        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertSame('74.9', (string) $entry->percentage_normalized);
        $this->assertSame('5.0', (string) $entry->seait_grade);
    }

    public function test_inc_and_dr_marks_store_no_numeric_percentage_or_grade(): void
    {
        $ctx = $this->buildSection();
        $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId']);

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft',
            ['mark_type' => 'INC']
        )->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();

        $this->assertSame('INC', $entry->mark_type);
        $this->assertNull($entry->percentage_raw);
        $this->assertNull($entry->percentage_normalized);
        $this->assertNull($entry->seait_grade);

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/grade-entries/'.$entry->grade_entry_id,
            ['mark_type' => 'DR']
        )->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $updated = DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->first();
        $this->assertSame('DR', $updated->mark_type);
        $this->assertNull($updated->percentage_normalized);
        $this->assertNull($updated->seait_grade);
    }

    public function test_submitted_grade_entry_cannot_be_changed_through_draft_save(): void
    {
        $ctx = $this->buildSection();
        $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId']);

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $ctx['enrollmentId'],
            'formula_version_id' => (int) DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->value('formula_version_id'),
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'NUMERIC',
            'submitted_by' => $ctx['instructor']->user_id,
            'submitted_at_utc' => now()->format('Y-m-d H:i:s'),
        ]);

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/grade-entries/'.$entryId,
            ['mark_type' => 'NUMERIC', 'scores' => ['QUIZZES' => '100', 'OUTPUTS' => '100', 'EXAMS' => '100']]
        )->assertSessionHasErrors('scores');

        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('percentage_raw'));
    }

    public function test_scores_above_maximum_and_cross_section_drafts_are_rejected(): void
    {
        $ctx = $this->buildSection();
        $this->createFormulaViaHttp($ctx['instructor'], $ctx['sectionId']);

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft',
            ['mark_type' => 'NUMERIC', 'scores' => ['QUIZZES' => '100.01', 'OUTPUTS' => '90', 'EXAMS' => '95']]
        )->assertSessionHasErrors('scores');

        $this->assertSame(0, DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->count());

        $this->actingAs($ctx['otherInstructor'])->withSession($this->activeSession())->put(
            '/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft',
            ['mark_type' => 'NUMERIC', 'scores' => ['QUIZZES' => '80', 'OUTPUTS' => '90', 'EXAMS' => '95']]
        )->assertForbidden();
    }

    public function test_formulas_page_offers_structured_component_editor(): void
    {
        $ctx = $this->buildSection();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/formulas')
            ->assertOk()
            ->assertSee('Add component')
            ->assertSee('data-formula-editor', false)
            ->assertSee('data-component-row', false)
            ->assertSee('formula-editor.js', false)
            ->assertSee('data-weight-total', false);
    }
}
