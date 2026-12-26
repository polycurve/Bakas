<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P0-05: public slip compare must require the COMPLETE printed subject set
 * and compare the official seait_grade only. Subsets, supersets, duplicates,
 * altered grades, and percentage-only submissions must all return no-match.
 */
class SlipCompareCompletenessTest extends TestCase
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
     * @return array<string, mixed>
     */
    private function issueTwoSubjectSlip(): array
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

        $codes = [];
        foreach ([['ALPA', '89.0', '1.9'], ['BETB', '80.0', '2.5']] as [$prefix, $percentage, $grade]) {
            $code = $prefix.$suffix;
            $codes[] = [$code, $percentage, $grade];

            $subjectId = DB::table('subjects')->insertGetId([
                'department_id' => $departmentId, 'subject_code' => $code, 'subject_title' => 'Synthetic '.$prefix,
                'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
            ]);
            $sectionId = DB::table('class_sections')->insertGetId([
                'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId,
                'section_code' => 'SEC'.$prefix.$suffix, 'instructor_user_id' => $instructor->user_id,
                'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
                'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
                'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
            ]);
            $enrollmentId = DB::table('enrollments')->insertGetId([
                'section_id' => $sectionId, 'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
            ]);
            DB::table('grade_entries')->insertGetId([
                'enrollment_id' => $enrollmentId,
                'component_scores_json' => json_encode(['FINAL' => $percentage]),
                'percentage_raw' => number_format((float) $percentage, 8, '.', ''),
                'percentage_normalized' => $percentage,
                'seait_grade' => $grade,
                'entry_state' => 'SUBMITTED',
                'mark_type' => 'NUMERIC',
                'submitted_by' => $instructor->user_id,
                'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
            ]);
        }

        $issued = app(SlipService::class)->issue($registrar, $student->user_id, $termId);

        return ['token' => $issued['token'], 'codes' => $codes, 'suffix' => $suffix];
    }

    private function compare(string $token, string $printed): string
    {
        $response = $this->post('/slips/verify/'.$token.'/compare', ['printed' => $printed]);
        $response->assertRedirect();

        return (string) session('compare_result');
    }

    public function test_subset_submission_is_no_match(): void
    {
        $ctx = $this->issueTwoSubjectSlip();
        [$a, $b] = $ctx['codes'];

        $this->assertSame('No match', $this->compare($ctx['token'], $a[0].' '.$a[2]));
        $this->assertSame('No match', $this->compare($ctx['token'], $b[0].' '.$b[2]));
    }

    public function test_exact_complete_set_with_seait_grades_matches(): void
    {
        $ctx = $this->issueTwoSubjectSlip();
        [$a, $b] = $ctx['codes'];

        $this->assertSame('Match', $this->compare($ctx['token'], $a[0].' '.$a[2]."\n".$b[0].' '.$b[2]));
        // Order on the printed slip does not matter, completeness does.
        $this->assertSame('Match', $this->compare($ctx['token'], $b[0].' '.$b[2]."\n".$a[0].' '.$a[2]));
        // Service-level agreement with the HTTP result.
        $this->assertTrue(app(SlipService::class)->compare($ctx['token'], $a[0].' '.$a[2]."\n".$b[0].' '.$b[2]));
    }

    public function test_percentage_only_submission_is_no_match(): void
    {
        $ctx = $this->issueTwoSubjectSlip();
        [$a, $b] = $ctx['codes'];

        // percentage_normalized must never substitute for the official grade.
        $this->assertSame('No match', $this->compare($ctx['token'], $a[0].' '.$a[1]."\n".$b[0].' '.$b[1]));
        // Mixed: one official grade + one percentage still fails.
        $this->assertSame('No match', $this->compare($ctx['token'], $a[0].' '.$a[2]."\n".$b[0].' '.$b[1]));
        $this->assertFalse(app(SlipService::class)->compare($ctx['token'], $a[0].' '.$a[1]."\n".$b[0].' '.$b[1]));
    }

    public function test_superset_duplicate_and_altered_submissions_are_no_match(): void
    {
        $ctx = $this->issueTwoSubjectSlip();
        [$a, $b] = $ctx['codes'];
        $extra = 'XTRA'.$ctx['suffix'];

        // Superset: complete set plus an extra subject.
        $this->assertSame('No match', $this->compare(
            $ctx['token'],
            $a[0].' '.$a[2]."\n".$b[0].' '.$b[2]."\n".$extra.' 1.0'
        ));

        // Duplicate line instead of the missing subject.
        $this->assertSame('No match', $this->compare(
            $ctx['token'],
            $a[0].' '.$a[2]."\n".$a[0].' '.$a[2]."\n".$b[0].' '.$b[2]
        ));

        // One altered grade in an otherwise complete set.
        $this->assertSame('No match', $this->compare(
            $ctx['token'],
            $a[0].' '.$a[2]."\n".$b[0].' 2.6'
        ));
    }
}
