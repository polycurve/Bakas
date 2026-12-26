<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * P1-06: evidence handling and TOTP action binding.
 * Rule enforced: a correction request must carry either an uploaded
 * evidence file (server-generated ev1 reference) or a non-empty recorded
 * evidence reference as justification; crafted ev1 references without an
 * upload are rejected; files are stored before the DB transaction and
 * cleaned up on failure; decision rows carry a bound totp_action_hash.
 */
class EvidenceHandlingIntegrityTest extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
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

    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function staff(string $role, array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'role_code' => $role,
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ], $overrides));

        return User::find($user->user_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = $this->staff('INSTRUCTOR');
        $ph = $this->staff('PROGRAM_HEAD');
        $dean = $this->staff('COLLEGE_DEAN');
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
            'program_head_user_id' => $ph->user_id,
            'college_dean_user_id' => $dean->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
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
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('44', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'ph', 'dean', 'student', 'sectionId', 'entryId');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postCorrection(array $ctx, array $payload): TestResponse
    {
        return $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', array_merge([
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic correction for evidence handling.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
            ], $payload));
    }

    public function test_missing_evidence_is_rejected_and_crafted_ev1_reference_is_rejected(): void
    {
        $ctx = $this->buildScenario();

        $this->postCorrection($ctx, [])->assertSessionHasErrors('evidence_reference');
        $this->assertSame(0, DB::table('grade_change_requests')->count());

        $crafted = 'ev1:11111111-1111-1111-1111-111111111111.pdf:'.str_repeat('a', 64);
        $this->postCorrection($ctx, ['evidence_reference' => $crafted])->assertSessionHasErrors('evidence_reference');
        $this->assertSame(0, DB::table('grade_change_requests')->count());
    }

    public function test_plain_recorded_reference_is_accepted_as_justification(): void
    {
        $ctx = $this->buildScenario();

        $this->postCorrection($ctx, ['evidence_reference' => 'Paper record filed at Registrar office'])
            ->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $this->assertSame(1, DB::table('grade_change_requests')->count());
    }

    public function test_storage_failure_leaves_no_orphan_row(): void
    {
        $ctx = $this->buildScenario();

        // Point the local disk root at an existing regular file so storing
        // the upload fails before any DB work.
        $blockingFile = tempnam(sys_get_temp_dir(), 'bakas-block-');
        $this->assertNotFalse($blockingFile);
        config(['filesystems.disks.local.root' => $blockingFile]);
        app('filesystem')->forgetDisk('local');

        try {
            $this->postCorrection($ctx, [
                'evidence_file' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
            ])->assertSessionHasErrors('evidence_file');
        } finally {
            @unlink($blockingFile);
        }

        $this->assertSame(0, DB::table('grade_change_requests')->count());
    }

    public function test_db_failure_cleans_up_stored_evidence_file(): void
    {
        Storage::fake('local');
        $ctx = $this->buildScenario();

        $this->postCorrection($ctx, [
            'evidence_file' => UploadedFile::fake()->create('proof-a.pdf', 20, 'application/pdf'),
        ])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertSame(1, DB::table('grade_change_requests')->count());

        // Second request for the same entry fails in the DB (open request
        // exists); its just-stored file must be cleaned up, leaving only the
        // first request's file.
        $this->postCorrection($ctx, [
            'evidence_file' => UploadedFile::fake()->create('proof-b.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors('reason_text');

        $this->assertSame(1, DB::table('grade_change_requests')->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_decision_rows_carry_bound_totp_action_hash(): void
    {
        $ctx = $this->buildScenario();

        $this->postCorrection($ctx, ['evidence_reference' => 'Paper record at Registrar office'])
            ->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');

        $this->actingAs($ctx['ph'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/program-head-decision', [
                'decision' => 'RECOMMEND', 'decision_reason' => 'Synthetic recommend.', 'totp_code' => $this->totpCode(),
            ])->assertRedirect();

        $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/college-dean-decision', [
                'decision' => 'APPROVE', 'decision_reason' => 'Synthetic approve.', 'totp_code' => $this->totpCode(),
            ])->assertRedirect();

        $approvals = DB::table('grade_change_approvals')->where('change_request_id', $requestId)->orderBy('step_no')->get();
        $this->assertCount(2, $approvals);

        foreach ($approvals as $approval) {
            $this->assertNotNull($approval->totp_action_hash, 'totp_action_hash must be bound, never NULL.');
            $this->assertSame(32, strlen((string) $approval->totp_action_hash));
        }

        $this->assertNotSame(
            bin2hex((string) $approvals[0]->totp_action_hash),
            bin2hex((string) $approvals[1]->totp_action_hash),
            'Different actors/steps/decisions must bind different action hashes.'
        );

        // Independently recompute the dean approval hash from stored fields.
        $dean = $approvals[1];
        $expected = DB::selectOne(
            "SELECT CONVERT(VARCHAR(66), HASHBYTES('SHA2_256', CAST(CONCAT(
                'BAKAS-TOTP-ACTION-V1|', a.decided_by, '|', a.change_request_id, '|', r.grade_entry_id, '|',
                a.required_role_code, '|', a.step_no, '|', a.decision, '|',
                ge.mark_type, '|', CONVERT(VARCHAR(40), ge.percentage_raw), '|', CONVERT(VARCHAR(40), ge.percentage_normalized), '|', CONVERT(VARCHAR(40), ge.seait_grade), '|',
                r.proposed_mark_type, '|', CONVERT(VARCHAR(40), r.proposed_percentage_raw), '|', CONVERT(VARCHAR(40), r.proposed_percentage_normalized), '|', CONVERT(VARCHAR(40), r.proposed_grade), '|',
                CONVERT(VARCHAR(33), a.totp_verified_at_utc, 121)
             ) AS VARBINARY(MAX))), 1) AS h
             FROM dbo.grade_change_approvals a
             INNER JOIN dbo.grade_change_requests r ON r.change_request_id = a.change_request_id
             INNER JOIN dbo.grade_entries ge ON ge.grade_entry_id = r.grade_entry_id
             WHERE a.approval_id = ?",
            [$dean->approval_id]
        );

        $this->assertSame(strtolower($expected->h), '0x'.bin2hex((string) $dean->totp_action_hash));
    }
}
