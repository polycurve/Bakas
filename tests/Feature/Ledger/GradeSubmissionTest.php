<?php

namespace Tests\Feature\Ledger;

use App\Models\User;
use App\Support\Ledger\LedgerVerifier;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class GradeSubmissionTest extends TestCase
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
        $step = (int) $google2fa->getTimestamp();

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, $step);
    }

    private function totpInstructor(): User
    {
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);

        $instructor->forceFill([
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $instructor;
    }

    /**
     * @return array{instructor: User, sectionId: int, enrollmentId: int, entryId: int, formulaId: int}
     */
    private function buildGradedSection(?User $instructor = null): array
    {
        $instructor ??= $this->totpInstructor();
        $student = User::factory()->create(['role_code' => 'STUDENT']);
        $suffix = substr(uniqid(), -6);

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
            'grade_submission_deadline_utc' => '2027-12-19 23:59:00',
            'late_change_cutoff_utc' => '2028-01-09 23:59:00',
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'version' => 1,
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'OUTPUTS', 'label' => 'Outputs', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'EXAMS', 'label' => 'Exams', 'maximum_score' => '100.00', 'weight_percent' => '40.00'],
            ],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Synthetic 30/30/40', json_encode($definition), '0x'.str_repeat('11', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')
            ->where('section_id', $sectionId)
            ->where('version_no', 1)
            ->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['QUIZZES' => '80', 'OUTPUTS' => '90', 'EXAMS' => '95']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'DRAFT', 'mark_type' => 'NUMERIC',
        ]);

        return compact('instructor', 'sectionId', 'enrollmentId', 'entryId', 'formulaId');
    }

    private function submit(User $instructor, int $sectionId, string $attestation = 'I attest these grades are accurate.'): TestResponse
    {
        return $this->actingAs($instructor)->withSession($this->activeSession())->post('/instructor/sections/'.$sectionId.'/submit', [
            'attestation' => $attestation,
            'totp_code' => $this->totpCode(),
        ]);
    }

    public function test_submission_locks_grades_appends_ledger_event_and_chain_verifies(): void
    {
        $ctx = $this->buildGradedSection();

        $this->submit($ctx['instructor'], $ctx['sectionId'])
            ->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $entry = DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->first();
        $this->assertSame('SUBMITTED', $entry->entry_state);
        $this->assertSame($ctx['instructor']->user_id, (int) $entry->submitted_by);
        $this->assertSame(1, (int) $entry->last_ledger_sequence);
        $this->assertNotNull($entry->grade_content_hash);

        $ledger = DB::table('grade_ledger')->orderBy('sequence_no')->get();
        $this->assertCount(1, $ledger);
        $this->assertSame(1, (int) $ledger[0]->sequence_no);
        $this->assertSame('GRADE_SUBMITTED', $ledger[0]->event_type);
        $this->assertSame('grade_entry', $ledger[0]->aggregate_type);
        $this->assertSame($ctx['entryId'], (int) $ledger[0]->aggregate_id);
        $this->assertNull($ledger[0]->previous_hash);
        $this->assertSame(32, strlen((string) $ledger[0]->entry_hash));
        $this->assertSame('v1', $ledger[0]->key_version);

        $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WHERE head_id = 1');
        $this->assertSame(1, (int) $head->last_sequence);
        $this->assertSame((string) $ledger[0]->entry_hash, (string) $head->last_hash);

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'SHEET_SUBMITTED',
            'target_id' => (string) $ctx['sectionId'],
        ]);

        $verifier = app(LedgerVerifier::class);
        $chain = $verifier->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(1, $chain['events_checked']);
        $this->assertTrue($chain['head_consistent']);

        $reconciliation = $verifier->reconcileCurrentGrades();
        $this->assertSame(1, $reconciliation['checked']);
        $this->assertSame([], $reconciliation['mismatches']);
        $this->assertTrue($verifier->report()['valid']);
    }

    public function test_second_submission_chains_to_the_previous_ledger_hash(): void
    {
        $ctxA = $this->buildGradedSection();
        $ctxB = $this->buildGradedSection();

        $this->submit($ctxA['instructor'], $ctxA['sectionId'])->assertRedirect(route('instructor.sections.gradebook', $ctxA['sectionId']));
        $this->submit($ctxB['instructor'], $ctxB['sectionId'])->assertRedirect(route('instructor.sections.gradebook', $ctxB['sectionId']));

        $ledger = DB::table('grade_ledger')->orderBy('sequence_no')->get();
        $this->assertCount(2, $ledger);
        $this->assertSame(2, (int) $ledger[1]->sequence_no);
        $this->assertSame((string) $ledger[0]->entry_hash, (string) $ledger[1]->previous_hash);

        $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WHERE head_id = 1');
        $this->assertSame(2, (int) $head->last_sequence);
        $this->assertSame((string) $ledger[1]->entry_hash, (string) $head->last_hash);

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(2, $chain['events_checked']);
    }

    public function test_submission_requires_attestation_and_valid_fresh_totp(): void
    {
        $ctx = $this->buildGradedSection();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->post('/instructor/sections/'.$ctx['sectionId'].'/submit', [
            'attestation' => '',
            'totp_code' => $this->totpCode(),
        ])->assertSessionHasErrors('attestation');

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->post('/instructor/sections/'.$ctx['sectionId'].'/submit', [
            'attestation' => 'I attest these grades are accurate.',
            'totp_code' => '000000',
        ])->assertSessionHasErrors('totp_code');

        $this->assertSame(0, DB::table('grade_ledger')->count());
        $this->assertSame('DRAFT', DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('entry_state'));
    }

    public function test_totp_replay_is_rejected_on_submission(): void
    {
        $ctx = $this->buildGradedSection();
        $step = (int) app(Google2FA::class)->getTimestamp();
        DB::transaction(fn () => DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$ctx['instructor']->user_id, $step]));

        $this->submit($ctx['instructor'], $ctx['sectionId'])->assertSessionHasErrors('totp_code');

        $this->assertSame(0, DB::table('grade_ledger')->count());
        $this->assertSame('DRAFT', DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('entry_state'));
    }

    public function test_unassigned_instructor_cannot_submit(): void
    {
        $ctx = $this->buildGradedSection();
        $other = $this->totpInstructor();

        $this->submit($other, $ctx['sectionId'])->assertForbidden();

        $this->assertSame(0, DB::table('grade_ledger')->count());
    }

    public function test_submitted_grades_are_locked_against_draft_edits(): void
    {
        $ctx = $this->buildGradedSection();
        $this->submit($ctx['instructor'], $ctx['sectionId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/grade-entries/'.$ctx['entryId'],
            ['mark_type' => 'NUMERIC', 'scores' => ['QUIZZES' => '100', 'OUTPUTS' => '100', 'EXAMS' => '100']]
        )->assertSessionHasErrors('scores');

        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));
    }

    public function test_chain_verification_detects_modified_event_bytes_and_head_tampering(): void
    {
        $ctx = $this->buildGradedSection();
        $this->submit($ctx['instructor'], $ctx['sectionId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $verifier = app(LedgerVerifier::class);
        $this->assertTrue($verifier->verifyChain()['valid']);

        // Tamper with the stored canonical bytes of the event.
        $row = DB::table('grade_ledger')->first();
        $originalBytes = (string) $row->canonical_event_bytes;
        $tampered = str_replace('89.00000000', '99.00000000', $originalBytes);
        $this->assertNotSame($originalBytes, $tampered);
        DB::statement(
            'UPDATE dbo.grade_ledger SET canonical_event_bytes = CONVERT(VARBINARY(MAX), ?, 1) WHERE ledger_id = ?',
            ['0x'.bin2hex($tampered), $row->ledger_id]
        );

        $chain = $verifier->verifyChain();
        $this->assertFalse($chain['valid']);
        $this->assertNotEmpty($chain['errors']);

        // Restore the bytes, then tamper with ledger_head only.
        DB::statement(
            'UPDATE dbo.grade_ledger SET canonical_event_bytes = CONVERT(VARBINARY(MAX), ?, 1) WHERE ledger_id = ?',
            ['0x'.bin2hex($originalBytes), $row->ledger_id]
        );
        $this->assertTrue($verifier->verifyChain()['valid']);

        DB::statement(
            'UPDATE dbo.ledger_head SET last_hash = CONVERT(BINARY(32), ?, 1) WHERE head_id = 1',
            ['0x'.str_repeat('22', 32)]
        );
        $headChain = $verifier->verifyChain();
        $this->assertFalse($headChain['valid']);
        $this->assertFalse($headChain['head_consistent']);
    }

    public function test_current_grade_row_tampering_is_detected_by_reconciliation_while_chain_stays_valid(): void
    {
        $ctx = $this->buildGradedSection();
        $this->submit($ctx['instructor'], $ctx['sectionId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $verifier = app(LedgerVerifier::class);
        $this->assertTrue($verifier->report()['valid']);

        // Directly alter the current grade row (simulating a compromised writer).
        DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->update([
            'percentage_normalized' => '99.0',
            'seait_grade' => '1.0',
        ]);

        $chain = $verifier->verifyChain();
        $this->assertTrue($chain['valid']);

        $report = $verifier->report();
        $this->assertFalse($report['valid']);
        $this->assertCount(1, $report['reconciliation']['mismatches']);
        $this->assertSame($ctx['entryId'], $report['reconciliation']['mismatches'][0]['grade_entry_id']);

        // The verifier never auto-repairs the row.
        $this->assertSame('1.0', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('seait_grade'));
    }
}
