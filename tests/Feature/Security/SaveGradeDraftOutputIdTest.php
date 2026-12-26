<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P1-12: usp_SaveGradeDraft must return the grade_entries ID on the update
 * path, not @enrollment_id. IDs are deliberately diverged in this fixture.
 */
class SaveGradeDraftOutputIdTest extends TestCase
{
    use DatabaseMigrations;

    public function test_save_grade_draft_returns_grade_entry_id_on_insert_and_update(): void
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix]);
        $dummyStudentA = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-A'.$suffix]);
        $dummyStudentB = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-B'.$suffix]);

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

        // Two dummy enrollments first so enrollment_id diverges from grade_entry_id.
        DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $dummyStudentA->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);
        DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $dummyStudentB->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('55', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );
        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $saveDraft = function (string $score) use ($instructor, $enrollmentId, $formulaId): int {
            $rows = DB::transaction(fn () => DB::select(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_SaveGradeDraft
                    @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?,
                    @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?, @grade_entry_id = @id OUTPUT;
                 SELECT @id AS grade_entry_id;',
                [$instructor->user_id, $enrollmentId, $formulaId, json_encode(['FINAL' => $score]), $score.'.00000000', $score.'.0', '1.9', 'NUMERIC']
            ));

            return (int) $rows[0]->grade_entry_id;
        };

        $firstId = $saveDraft('80');
        $persistedId = (int) DB::table('grade_entries')->where('enrollment_id', $enrollmentId)->value('grade_entry_id');

        $this->assertNotSame($enrollmentId, $persistedId, 'Fixture must diverge enrollment_id from grade_entry_id.');
        $this->assertSame($persistedId, $firstId);

        $secondId = $saveDraft('85');

        $this->assertSame($persistedId, $secondId, 'Update path must return the existing grade_entry_id, not @enrollment_id.');
        $this->assertSame(1, DB::table('grade_entries')->where('enrollment_id', $enrollmentId)->count());
        $this->assertSame('85.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $persistedId)->value('percentage_raw'));
    }
}
