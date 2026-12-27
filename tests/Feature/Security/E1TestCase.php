<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Grades\FormulaEngine;
use App\Support\Ledger\GradeSubmissionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

abstract class E1TestCase extends TestCase
{
    use DatabaseMigrations;

    protected const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
        ]);
    }

    protected function totpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    /**
     * @return array<string, mixed>
     */
    protected function definition(): array
    {
        return [
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'version' => 1,
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'OUTPUTS', 'label' => 'Outputs', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'EXAMS', 'label' => 'Exams', 'maximum_score' => '100.00', 'weight_percent' => '40.00'],
            ],
        ];
    }

    /**
     * @return array{instructor: User, sectionId: int, enrollmentId: int, formulaId: int}
     */
    protected function buildSection(bool $withFormula = true): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ]);
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'E1'.$suffix,
            'department_name' => 'Synthetic E1 Department',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix,
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $instructor->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => 'IT'.$suffix,
            'subject_title' => 'Synthetic E1 Subject',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId,
            'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $instructor->user_id,
        ]);

        $formulaId = 0;

        if ($withFormula) {
            $engine = app(FormulaEngine::class);
            $definition = $this->definition();

            DB::statement(
                'INSERT INTO dbo.grade_formula_versions
                    (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
                 VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
                [
                    $sectionId,
                    1,
                    'Synthetic 30/30/40',
                    $engine->canonicalJson($definition),
                    $engine->definitionHashHex($definition),
                    $instructor->user_id,
                    '2026-08-17 00:00:00',
                    1,
                ]
            );
            $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');
        }

        return compact('instructor', 'sectionId', 'enrollmentId', 'formulaId');
    }

    protected function saveDraftViaHttp(User $instructor, int $sectionId, int $enrollmentId, array $scores = ['QUIZZES' => '80', 'OUTPUTS' => '90', 'EXAMS' => '95'])
    {
        return $this->actingAs($instructor)->withSession($this->activeSession())->put(
            '/instructor/sections/'.$sectionId.'/enrollments/'.$enrollmentId.'/grade-draft',
            ['mark_type' => 'NUMERIC', 'scores' => $scores]
        );
    }

    protected function submitViaService(User $instructor, int $sectionId): int
    {
        return app(GradeSubmissionService::class)->submit(
            $instructor,
            $sectionId,
            'I attest these synthetic grades are accurate.',
            $this->totpCode()
        );
    }
}
