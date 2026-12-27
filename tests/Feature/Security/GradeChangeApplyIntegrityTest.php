<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\TestCase;

/**
 * P0-09: applying an approved grade change must update component_scores_json
 * and grade_content_hash atomically with the grade values, supersede issued
 * slips with a SLIP_SUPERSEDED ledger event in the same transaction, and
 * reconciliation must compare full grade content (components + hash).
 */
class GradeChangeApplyIntegrityTest extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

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
        $registrar = $this->staff('REGISTRAR');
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

        DB::statement(
            'UPDATE dbo.grade_entries SET grade_content_hash = CONVERT(BINARY(32), ?, 1) WHERE grade_entry_id = ?',
            ['0x'.str_repeat('11', 32), $entryId]
        );

        return compact('instructor', 'ph', 'dean', 'registrar', 'student', 'sectionId', 'enrollmentId', 'entryId', 'termId');
    }

    private function contentHashHex(int $entryId): ?string
    {
        $row = DB::selectOne('SELECT CONVERT(VARCHAR(66), grade_content_hash, 1) AS h FROM dbo.grade_entries WHERE grade_entry_id = ?', [$entryId]);

        return $row?->h;
    }

    private function createApprovedRequest(array $ctx): int
    {
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic correction for apply integrity.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_reference' => 'Paper evidence',
            ])->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');
        $this->assertGreaterThan(0, $requestId);

        $this->actingAs($ctx['ph'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/program-head-decision', [
                'decision' => 'RECOMMEND', 'decision_reason' => 'Synthetic recommend.', 'totp_code' => $this->totpCode(),
            ])->assertRedirect();

        $this->actingAs($ctx['dean'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/college-dean-decision', [
                'decision' => 'APPROVE', 'decision_reason' => 'Synthetic approve.', 'totp_code' => $this->totpCode(),
            ])->assertRedirect();

        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));

        return $requestId;
    }

    private function applyViaHttp(array $ctx, int $requestId): void
    {
        $stepUpSession = $this->activeSession() + [
            'passkey.step_up' => [
                'action' => PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE,
                'target_id' => (string) $requestId,
                'nonce' => 'synthetic-nonce',
                'user_id' => $ctx['registrar']->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ];

        $this->actingAs($ctx['registrar'])->withSession($stepUpSession)
            ->post('/changes/'.$requestId.'/apply')
            ->assertRedirect(route('registrar.changes.approved'));
    }

    /**
     * Direct procedure apply with dummy ledger envelopes (hash correctness is
     * covered by the HTTP-flow test; here we exercise procedure guards).
     *
     * @param  array<string, mixed>  $params
     */
    private function applyDirectly(array $ctx, int $requestId, array $params): void
    {
        DB::transaction(function () use ($ctx, $requestId, $params): void {
            DB::select(
                'DECLARE @seq BIGINT, @sseq BIGINT;
                 EXEC dbo.usp_ApplyApprovedGradeChange
                    @actor_user_id = ?, @change_request_id = ?,
                    @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?,
                    @key_version = ?, @expected_previous_sequence = ?,
                    @grade_content_hash_hex = ?,
                    @supersede_event_id = ?, @supersede_recorded_at_utc = ?, @supersede_canonical_event_bytes_hex = ?,
                    @supersede_entry_hash_hex = ?, @supersede_key_version = ?, @supersede_expected_previous_sequence = ?,
                    @sequence_no = @seq OUTPUT, @supersede_sequence_no = @sseq OUTPUT;
                 SELECT @seq AS sequence_no;',
                array_values(array_replace([
                    $ctx['registrar']->user_id,
                    $requestId,
                    (string) Str::uuid(),
                    now('UTC')->format('Y-m-d H:i:s'),
                    '0x7B7D',
                    '0x'.str_repeat('aa', 32),
                    'v1',
                    (int) DB::table('ledger_head')->where('head_id', 1)->value('last_sequence'),
                    '0x'.str_repeat('ee', 32),
                    null, null, null, null, null, null,
                ], $params))
            );
        });
    }

    private function expectSqlError(string $needle, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected SQL error containing [{$needle}] was not thrown.");
        } catch (QueryException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    public function test_apply_updates_components_and_content_hash_and_supersedes_slip_with_event(): void
    {
        $ctx = $this->buildScenario();
        $requestId = $this->createApprovedRequest($ctx);

        $preHash = $this->contentHashHex($ctx['entryId']);
        $this->assertNotNull($preHash);

        $issued = app(SlipService::class)->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
        $this->assertSame('valid', app(SlipService::class)->verify($issued['token'])['status']);

        // The correction request captured the proposed component scores.
        $storedScores = DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('proposed_component_scores_json');
        $this->assertSame(['FINAL' => '95'], json_decode((string) $storedScores, true));

        $this->applyViaHttp($ctx, $requestId);

        $entry = DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->first();
        $this->assertSame('95.00000000', (string) $entry->percentage_raw);
        $this->assertSame('1.4', (string) $entry->seait_grade);
        $this->assertSame(['FINAL' => '95'], json_decode((string) $entry->component_scores_json, true));

        $postHash = $this->contentHashHex($ctx['entryId']);
        $this->assertNotNull($postHash);
        $this->assertNotSame($preHash, $postHash);

        // Applied ledger payload carries the full new content.
        $applied = DB::table('grade_ledger')
            ->where('event_type', 'GRADE_CHANGE_APPLIED')
            ->where('aggregate_id', $ctx['entryId'])
            ->orderByDesc('sequence_no')
            ->first();
        $this->assertNotNull($applied);
        $payload = json_decode((string) $applied->canonical_event_bytes, true)['payload'] ?? [];
        $this->assertSame(['FINAL' => '95'], $payload['component_scores'] ?? null);

        // Slip superseded in DB, SLIP_SUPERSEDED event appended, verify fails as superseded.
        $this->assertSame('SUPERSEDED', DB::table('grade_slips')->where('grade_slip_id', $issued['slip_id'])->value('slip_status'));
        $this->assertDatabaseHas('grade_ledger', [
            'event_type' => 'SLIP_SUPERSEDED',
            'aggregate_type' => 'grade_slip',
            'aggregate_id' => $issued['slip_id'],
        ]);
        $this->assertSame('superseded', app(SlipService::class)->verify($issued['token'])['status']);
        $this->get('/slips/verify/'.$issued['token'])->assertOk()->assertSee('Superseded');

        // Full-content reconciliation is clean after the apply.
        $this->assertSame([], app(LedgerVerifier::class)->reconcileCurrentGrades()['mismatches']);

        // Tamper component scores: verifier catches it; restore; tamper hash: caught.
        DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->update([
            'component_scores_json' => '{"FINAL":"50"}',
        ]);
        $mismatches = app(LedgerVerifier::class)->reconcileCurrentGrades()['mismatches'];
        $this->assertNotSame([], $mismatches);
        $this->assertStringContainsString('component', strtolower(implode(' ', array_column($mismatches, 'reason'))));

        DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->update([
            'component_scores_json' => json_encode(['FINAL' => '95']),
        ]);
        $this->assertSame([], app(LedgerVerifier::class)->reconcileCurrentGrades()['mismatches']);

        DB::statement(
            'UPDATE dbo.grade_entries SET grade_content_hash = CONVERT(BINARY(32), ?, 1) WHERE grade_entry_id = ?',
            ['0x'.str_repeat('22', 32), $ctx['entryId']]
        );
        $mismatches = app(LedgerVerifier::class)->reconcileCurrentGrades()['mismatches'];
        $this->assertNotSame([], $mismatches);
        $this->assertStringContainsString('content hash', strtolower(implode(' ', array_column($mismatches, 'reason'))));

        DB::statement(
            'UPDATE dbo.grade_entries SET grade_content_hash = CONVERT(BINARY(32), ?, 1) WHERE grade_entry_id = ?',
            [$postHash, $ctx['entryId']]
        );
        $this->assertSame([], app(LedgerVerifier::class)->reconcileCurrentGrades()['mismatches']);

        // Tampering the superseded slip column back to VALID still fails verify.
        DB::table('grade_slips')->where('grade_slip_id', $issued['slip_id'])->update(['slip_status' => 'VALID']);
        $this->assertSame('invalid', app(SlipService::class)->verify($issued['token'])['status']);
    }

    public function test_apply_rolls_back_grade_slips_and_ledger_together_on_forced_failure(): void
    {
        $ctx = $this->buildScenario();
        $requestId = $this->createApprovedRequest($ctx);
        $issued = app(SlipService::class)->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);

        $preHash = $this->contentHashHex($ctx['entryId']);
        $ledgerBefore = DB::table('grade_ledger')->count();
        $headBefore = (int) DB::table('ledger_head')->where('head_id', 1)->value('last_sequence');

        try {
            DB::transaction(function () use ($ctx, $requestId, $issued): void {
                $headRow = DB::table('ledger_head')->where('head_id', 1)->first(['last_sequence', 'last_hash']);
                $head = (int) $headRow->last_sequence;

                // Well-formed chained envelopes (the appender now rejects
                // dummy bytes, so the forced rollback below must happen after
                // real writes, exactly as in production apply).
                $crypto = app(LedgerCrypto::class);
                $previousHash = is_string($headRow->last_hash ?? null) && strlen((string) $headRow->last_hash) === 32
                    ? (string) $headRow->last_hash
                    : LedgerCrypto::ZERO_HASH;
                $now = Carbon::now('UTC');
                $appliedEventId = (string) Str::uuid();
                $appliedEnvelope = [
                    'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                    'sequence_no' => $head + 1,
                    'event_id' => $appliedEventId,
                    'event_type' => 'GRADE_CHANGE_APPLIED',
                    'aggregate_type' => 'grade_entry',
                    'aggregate_id' => $ctx['entryId'],
                    'actor_user_id' => (int) $ctx['registrar']->user_id,
                    'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
                    'key_version' => 'v1',
                    'payload' => ['grade_entry_id' => $ctx['entryId']],
                ];
                $appliedBytes = CanonicalJson::encode($appliedEnvelope);
                $appliedHash = $crypto->entryHash('v1', $previousHash, $appliedBytes);

                $supersedeEventId = (string) Str::uuid();
                $supersedeEnvelope = [
                    'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                    'sequence_no' => $head + 2,
                    'event_id' => $supersedeEventId,
                    'event_type' => 'SLIP_SUPERSEDED',
                    'aggregate_type' => 'grade_slip',
                    'aggregate_id' => $issued['slip_id'],
                    'actor_user_id' => (int) $ctx['registrar']->user_id,
                    'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
                    'key_version' => 'v1',
                    'payload' => ['grade_slip_id' => $issued['slip_id']],
                ];
                $supersedeBytes = CanonicalJson::encode($supersedeEnvelope);
                $supersedeHash = $crypto->entryHash('v1', $appliedHash, $supersedeBytes);

                $this->applyDirectly($ctx, $requestId, [
                    2 => $appliedEventId,
                    4 => '0x'.bin2hex($appliedBytes),
                    5 => '0x'.bin2hex($appliedHash),
                    9 => $supersedeEventId,
                    10 => now('UTC')->format('Y-m-d H:i:s'),
                    11 => '0x'.bin2hex($supersedeBytes),
                    12 => '0x'.bin2hex($supersedeHash),
                    13 => 'v1',
                    14 => $head + 1,
                ]);

                $this->assertSame(['FINAL' => '95'], json_decode((string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('component_scores_json'), true));
                $this->assertSame('SUPERSEDED', DB::table('grade_slips')->where('grade_slip_id', $issued['slip_id'])->value('slip_status'));
                $this->assertSame(1, DB::table('grade_ledger')->where('event_type', 'SLIP_SUPERSEDED')->count());

                throw new RuntimeException('forced failure after apply writes');
            });
            $this->fail('Forced failure did not propagate.');
        } catch (RuntimeException $e) {
            $this->assertSame('forced failure after apply writes', $e->getMessage());
        }

        $entry = DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->first();
        $this->assertSame(['FINAL' => '89'], json_decode((string) $entry->component_scores_json, true));
        $this->assertSame('89.00000000', (string) $entry->percentage_raw);
        $this->assertSame($preHash, $this->contentHashHex($ctx['entryId']));
        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $issued['slip_id'])->value('slip_status'));
        $this->assertSame($ledgerBefore, DB::table('grade_ledger')->count());
        $this->assertSame($headBefore, (int) DB::table('ledger_head')->where('head_id', 1)->value('last_sequence'));
        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $requestId)->value('request_status'));
    }

    public function test_apply_fails_closed_without_content_hash_or_supersede_parameters(): void
    {
        $ctx = $this->buildScenario();
        $requestId = $this->createApprovedRequest($ctx);
        $issued = app(SlipService::class)->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);

        // Missing content hash: rejected before any mutation.
        $this->expectSqlError('Grade content hash is required', function () use ($ctx, $requestId): void {
            $this->applyDirectly($ctx, $requestId, [8 => null]);
        });
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));

        // Valid hash but missing SLIP_SUPERSEDED parameters while a VALID slip
        // will be superseded: rejected before any mutation.
        $this->expectSqlError('SLIP_SUPERSEDED ledger event parameters are required', function () use ($ctx, $requestId): void {
            $this->applyDirectly($ctx, $requestId, []);
        });
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));
        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $issued['slip_id'])->value('slip_status'));
        $this->assertSame(0, DB::table('grade_ledger')->where('event_type', 'GRADE_CHANGE_APPLIED')->count());
    }

    public function test_apply_fails_closed_when_proposed_component_scores_are_missing(): void
    {
        $ctx = $this->buildScenario();

        // Create the request directly through the procedure WITHOUT proposed
        // component scores (pre-fix style row), then approve it in place.
        $rows = DB::transaction(fn () => DB::select(
            'DECLARE @id BIGINT;
             EXEC dbo.usp_CreateGradeChangeRequest
                @actor_user_id = ?, @grade_entry_id = ?, @proposed_mark_type = ?, @reason_code = ?, @reason_text = ?,
                @proposed_percentage_raw = ?, @proposed_percentage_normalized = ?, @proposed_grade = ?,
                @evidence_reference = ?, @change_request_id = @id OUTPUT;
             SELECT @id AS change_request_id;',
            [$ctx['instructor']->user_id, $ctx['entryId'], 'NUMERIC', 'COMPUTATION_ERROR', 'Synthetic direct request', '95.00000000', '95.0', '1.4', 'Paper evidence']
        ));
        $requestId = (int) $rows[0]->change_request_id;

        DB::update(
            "UPDATE dbo.grade_change_requests SET request_status = 'APPROVED', old_row_version = (SELECT row_version FROM dbo.grade_entries WHERE grade_entry_id = ?) WHERE change_request_id = ?",
            [$ctx['entryId'], $requestId]
        );

        $this->expectSqlError('Proposed component scores are required', function () use ($ctx, $requestId): void {
            $this->applyDirectly($ctx, $requestId, []);
        });

        $this->assertSame(['FINAL' => '89'], json_decode((string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('component_scores_json'), true));
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $ctx['entryId'])->value('percentage_raw'));
    }
}
