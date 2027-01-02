<?php

namespace Tests\Feature\Changes;

use App\Models\User;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Ledger\LedgerVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class GradeChangeWorkflowTest extends TestCase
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
    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);
        $step = (int) $google2fa->getTimestamp();

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, $step);
    }

    private function makeUser(string $role, ?string $personKey = null): User
    {
        $user = User::factory()->create(['role_code' => $role]);

        $attributes = [];

        if ($personKey !== null) {
            $attributes['person_key'] = $personKey;
        }

        if ($role !== 'STUDENT') {
            $attributes['two_factor_secret'] = Crypt::encryptString(self::TOTP_SECRET);
            $attributes['two_factor_confirmed_at'] = now();
        }

        if ($attributes !== []) {
            $user->forceFill($attributes)->save();
        }

        return $user;
    }

    /**
     * @return array{instructor: User, ph: User, dean: User, vpaa: User, student: User, sectionId: int, entryId: int, enrollmentId: int}
     */
    private function buildSection(string $window = 'PRE'): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = $this->makeUser('INSTRUCTOR');
        $ph = $this->makeUser('PROGRAM_HEAD');
        $dean = $this->makeUser('COLLEGE_DEAN');
        $vpaa = $this->makeUser('VPAA');
        $student = $this->makeUser('STUDENT');

        $now = now('UTC');
        [$deadline, $cutoff] = match ($window) {
            'PRE' => [$now->copy()->addDays(30), $now->copy()->addDays(44)],
            'POST' => [$now->copy()->subDays(10), $now->copy()->addDays(4)],
            default => [$now->copy()->subDays(30), $now->copy()->subDays(16)],
        };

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
            'grade_submission_deadline_utc' => $deadline->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => $cutoff->format('Y-m-d H:i:s'),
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
                ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100'],
            ],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('11', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id,
            'submitted_at_utc' => $now->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'ph', 'dean', 'vpaa', 'student', 'sectionId', 'entryId', 'enrollmentId');
    }

    private function createRequest(User $instructor, int $entryId, array $payload = []): TestResponse
    {
        return $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', array_merge([
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic correction reason for workflow testing.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_reference' => 'Synthetic paper evidence',
            ], $payload));
    }

    private function decide(User $user, string $endpoint, int $changeRequestId, string $decision, ?string $code = null): TestResponse
    {
        return $this->actingAs($user)->withSession($this->activeSession())
            ->post('/changes/'.$changeRequestId.'/'.$endpoint, [
                'decision' => $decision,
                'decision_reason' => 'Synthetic decision reason.',
                'totp_code' => $code ?? $this->totpCode(),
            ]);
    }

    public function test_pre_deadline_request_recommend_approve_apply_workflow(): void
    {
        $ctx = $this->buildSection('PRE');

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $request = DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->first();
        $this->assertNotNull($request);
        $this->assertSame('PRE_DEADLINE', $request->route_type);
        $this->assertSame('PENDING', $request->request_status);
        $this->assertSame('1.9', (string) $request->old_grade);
        $this->assertSame('1.4', (string) $request->proposed_grade);
        $this->assertSame(
            strtolower((string) $ctx['instructor']->person_key),
            strtolower((string) $request->requester_person_key)
        );
        $this->assertNotNull($request->old_row_version);

        $requestId = (int) $request->change_request_id;

        // Queues render.
        $this->actingAs($ctx['ph'])->withSession($this->activeSession())->get('/changes/queues/program-head')->assertOk();
        $this->actingAs($ctx['ph'])->withSession($this->activeSession())->get('/changes/'.$requestId)->assertOk();

        $this->decide($ctx['ph'], 'program-head-decision', $requestId, 'RECOMMEND')->assertRedirect(route('changes.show', $requestId));
        $this->assertSame('RECOMMENDED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        $this->actingAs($ctx['dean'])->withSession($this->activeSession())->get('/changes/queues/college-dean')->assertOk();
        $this->decide($ctx['dean'], 'college-dean-decision', $requestId, 'APPROVE')->assertRedirect(route('changes.show', $requestId));
        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        // Final approval seals a GRADE_CHANGE_APPROVED ledger event (seq 1);
        // the earlier RECOMMEND appended nothing.
        $approvedEvents = DB::table('grade_ledger')->orderBy('sequence_no')->get();
        $this->assertCount(1, $approvedEvents);
        $this->assertSame('GRADE_CHANGE_APPROVED', $approvedEvents[0]->event_type);
        $this->assertSame(1, (int) $approvedEvents[0]->sequence_no);
        $this->assertSame($ctx['entryId'], (int) $approvedEvents[0]->aggregate_id);
        $approvedChain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($approvedChain['valid'], implode(' | ', $approvedChain['errors']));

        $approvals = DB::table('grade_change_approvals')->where('change_request_id', $requestId)->orderBy('step_no')->get();
        $this->assertCount(2, $approvals);
        $this->assertSame('PROGRAM_HEAD', $approvals[0]->required_role_code);
        $this->assertSame('RECOMMEND', $approvals[0]->decision);
        $this->assertSame('COLLEGE_DEAN', $approvals[1]->required_role_code);
        $this->assertSame('APPROVE', $approvals[1]->decision);
        $this->assertNotNull($approvals[0]->totp_verified_at_utc);

        $registrar = $this->makeUser('REGISTRAR');

        // Without passkey step-up the application is blocked.
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/apply')
            ->assertSessionHasErrors('passkey');

        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));

        $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/changes/approved-for-application')->assertOk();

        // With the action-bound, one-use step-up marker the application proceeds atomically.
        $stepUpSession = $this->activeSession() + [
            'passkey.step_up' => [
                'action' => PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE,
                'target_id' => (string) $requestId,
                'nonce' => 'synthetic-nonce',
                'user_id' => $registrar->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ];

        $this->actingAs($registrar)->withSession($stepUpSession)
            ->post('/changes/'.$requestId.'/apply')
            ->assertRedirect(route('registrar.changes.approved'));

        $this->assertSame('APPLIED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        $entry = DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->first();
        $this->assertSame('95.00000000', (string) $entry->percentage_raw);
        $this->assertSame('95.0', (string) $entry->percentage_normalized);
        $this->assertSame('1.4', (string) $entry->seait_grade);

        $ledger = DB::table('grade_ledger')->orderBy('sequence_no')->get();
        $this->assertCount(2, $ledger);
        $this->assertSame('GRADE_CHANGE_APPROVED', $ledger[0]->event_type);
        $this->assertSame(1, (int) $ledger[0]->sequence_no);
        $this->assertSame('GRADE_CHANGE_APPLIED', $ledger[1]->event_type);
        $this->assertSame(2, (int) $ledger[1]->sequence_no);
        $this->assertSame($ctx['entryId'], (int) $ledger[1]->aggregate_id);

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));

        $report = app(LedgerVerifier::class)->report();
        $this->assertSame([], $report['reconciliation']['mismatches']);
    }

    public function test_grade_change_approved_ledger_payload_binds_totp_action_hash(): void
    {
        $ctx = $this->buildSection('PRE');

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');

        $this->decide($ctx['ph'], 'program-head-decision', $requestId, 'RECOMMEND')->assertRedirect(route('changes.show', $requestId));
        $this->decide($ctx['dean'], 'college-dean-decision', $requestId, 'APPROVE')->assertRedirect(route('changes.show', $requestId));

        $deanApproval = DB::table('grade_change_approvals')
            ->where('change_request_id', $requestId)
            ->where('required_role_code', 'COLLEGE_DEAN')
            ->first();
        $this->assertNotNull($deanApproval);
        $this->assertNotNull($deanApproval->totp_action_hash);

        $ledgerRow = DB::table('grade_ledger')->where('event_type', 'GRADE_CHANGE_APPROVED')->orderBy('sequence_no')->first();
        $this->assertNotNull($ledgerRow);
        $envelope = json_decode((string) $ledgerRow->canonical_event_bytes, true);
        $this->assertIsArray($envelope);
        $this->assertArrayHasKey('totp_action_hash', $envelope['payload']);
        $this->assertSame(
            '0x'.bin2hex((string) $deanApproval->totp_action_hash),
            $envelope['payload']['totp_action_hash']
        );
    }

    public function test_decision_procedure_rejects_mismatched_totp_action_hash(): void
    {
        $ctx = $this->buildSection('PRE');

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');

        $this->decide($ctx['ph'], 'program-head-decision', $requestId, 'RECOMMEND')->assertRedirect(route('changes.show', $requestId));

        $thrown = null;

        try {
            DB::transaction(function () use ($ctx, $requestId): void {
                DB::select(
                    'DECLARE @aid BIGINT;
                     DECLARE @mismatched_hash BINARY(32) = CONVERT(BINARY(32), ?, 1);
                     EXEC dbo.usp_RecordGradeChangeDecision
                        @actor_user_id = ?, @change_request_id = ?, @decision = ?, @decision_reason = ?, @totp_verified_at_utc = ?,
                        @totp_action_hash = @mismatched_hash,
                        @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?,
                        @key_version = ?, @expected_previous_sequence = ?, @approval_id = @aid OUTPUT;
                     SELECT @aid AS approval_id;',
                    [
                        '0x'.str_repeat('aa', 32),
                        $ctx['dean']->user_id,
                        $requestId,
                        'APPROVE',
                        'Mismatched action hash test.',
                        now('UTC')->format('Y-m-d H:i:s.u'),
                        (string) Str::uuid(),
                        now('UTC')->format('Y-m-d H:i:s.u'),
                        '0x7B7D',
                        '0x'.str_repeat('bb', 32),
                        'v1',
                        0,
                    ]
                );
            });
        } catch (QueryException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'A mismatched TOTP action hash must be rejected by the procedure.');
        $this->assertStringContainsString('TOTP action hash', $thrown->getMessage());
        $this->assertSame('RECOMMENDED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
        $this->assertSame(1, DB::table('grade_change_approvals')->where('change_request_id', $requestId)->count());
        $this->assertSame(0, DB::table('grade_ledger')->count());
    }

    public function test_post_deadline_route_goes_to_vpaa_only_and_remains_processable_after_cutoff(): void
    {
        $ctx = $this->buildSection('POST');

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $request = DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->first();
        $this->assertSame('POST_DEADLINE', $request->route_type);
        $requestId = (int) $request->change_request_id;

        $this->actingAs($ctx['vpaa'])->withSession($this->activeSession())->get('/changes/queues/vpaa')->assertOk();

        $this->decide($ctx['vpaa'], 'vpaa-decision', $requestId, 'APPROVE')->assertRedirect(route('changes.show', $requestId));

        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
        $approval = DB::table('grade_change_approvals')->where('change_request_id', $requestId)->first();
        $this->assertSame('VPAA', $approval->required_role_code);
        $this->assertSame('APPROVE', $approval->decision);
        $this->assertDatabaseHas('grade_ledger', ['event_type' => 'GRADE_CHANGE_APPROVED', 'aggregate_id' => $ctx['entryId']]);
    }

    public function test_new_requests_are_rejected_after_the_intake_cutoff(): void
    {
        $ctx = $this->buildSection('CLOSED');

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertSessionHasErrors('reason_text');

        $this->assertSame(0, DB::table('grade_change_requests')->count());
    }

    public function test_maker_checker_rejects_same_person_key_decisions_and_duplicate_person_across_steps(): void
    {
        $ctx = $this->buildSection('PRE');

        // A second account belonging to the same synthetic person as the requester.
        $samePersonPh = $this->makeUser('PROGRAM_HEAD', $ctx['instructor']->person_key);

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');

        $this->decide($samePersonPh, 'program-head-decision', $requestId, 'RECOMMEND')->assertSessionHasErrors('decision');
        $this->assertSame('PENDING', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        // Same person acting as both Program Head and College Dean.
        $sharedPerson = (string) Str::uuid();
        $sharedPh = $this->makeUser('PROGRAM_HEAD', $sharedPerson);
        $sharedDean = $this->makeUser('COLLEGE_DEAN', $sharedPerson);

        $ctx2 = $this->buildSection('PRE');
        DB::table('class_sections')->where('section_id', $ctx2['sectionId'])->update([
            'program_head_user_id' => $sharedPh->user_id,
            'college_dean_user_id' => $sharedDean->user_id,
        ]);

        $this->createRequest($ctx2['instructor'], $ctx2['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx2['sectionId']));
        $requestId2 = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx2['entryId'])->value('change_request_id');

        $this->decide($sharedPh, 'program-head-decision', $requestId2, 'RECOMMEND')->assertRedirect(route('changes.show', $requestId2));
        $this->decide($sharedDean, 'college-dean-decision', $requestId2, 'APPROVE')->assertSessionHasErrors('decision');

        $this->assertSame('RECOMMENDED', DB::table('grade_change_requests')->where('change_request_id', $requestId2)->value('request_status'));
    }

    public function test_downgrade_of_passing_grade_and_inc_dr_transitions_are_blocked(): void
    {
        $ctx = $this->buildSection('PRE');

        // Passing 89.0 (1.9) -> worse numeric 80.0 (2.5): blocked downgrade
        // (SEAIT Student Handbook 2026 §7.3.5(1) — passing grades cannot be
        // downgraded or changed to a failing grade).
        $downgrade = $this->createRequest($ctx['instructor'], $ctx['entryId'], ['scores' => ['FINAL' => '80']]);
        $downgrade->assertSessionHasErrors('mark_type');
        $this->assertStringContainsString(
            'SEAIT Student Handbook 2026 §7.3.5(1)',
            (string) session('errors')->first('mark_type')
        );

        // INC/DR transitions are held.
        $this->createRequest($ctx['instructor'], $ctx['entryId'], ['mark_type' => 'INC', 'scores' => []])
            ->assertSessionHasErrors('mark_type');

        $this->assertSame(0, DB::table('grade_change_requests')->count());
    }

    public function test_only_one_open_request_per_grade_entry_is_allowed(): void
    {
        $ctx = $this->buildSection('PRE');

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertSessionHasErrors('reason_text');

        $this->assertSame(1, DB::table('grade_change_requests')->count());
    }

    public function test_decisions_require_a_valid_fresh_totp(): void
    {
        $ctx = $this->buildSection('PRE');

        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');

        $this->decide($ctx['ph'], 'program-head-decision', $requestId, 'RECOMMEND', '000000')->assertSessionHasErrors('totp_code');

        $this->assertSame('PENDING', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
        $this->assertSame(0, DB::table('grade_change_approvals')->count());
    }

    public function test_approvers_cannot_access_unrelated_queues_or_requests(): void
    {
        $ctx = $this->buildSection('PRE');
        $this->createRequest($ctx['instructor'], $ctx['entryId'])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');

        // Student cannot read others' requests; Dean cannot access Program Head queue.
        $outsider = $this->makeUser('STUDENT');
        $this->actingAs($outsider)->withSession($this->activeSession())->get('/changes/'.$requestId)->assertForbidden();
        $this->actingAs($ctx['dean'])->withSession($this->activeSession())->get('/changes/queues/program-head')->assertForbidden();
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->get('/changes/queues/college-dean')->assertForbidden();
    }
}
