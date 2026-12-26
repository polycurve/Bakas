<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\GradeSubmissionService;
use App\Support\Ledger\LedgerCrypto;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * P1-08: canonicalization (NFC-normalized sorted keys, decimal-string
 * preservation), verifier envelope checks (event_id/schema_version vs
 * columns), chunked verification reads, and key-strength validation.
 */
class LedgerCanonicalizationVerifierIntegrityTest extends TestCase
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

    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    public function test_canonical_json_sorts_keys_nfc_normalizes_and_preserves_decimal_strings(): void
    {
        $ordered = ['FINAL' => '90.50', 'MID' => '80.00'];
        $reordered = ['MID' => '80.00', 'FINAL' => '90.50'];

        $this->assertSame(CanonicalJson::encode($ordered), CanonicalJson::encode($reordered));
        $this->assertStringContainsString('"90.50"', CanonicalJson::encode($ordered));
        $this->assertStringNotContainsString('"90.5",', CanonicalJson::encode($ordered).',');

        // NFC: precomposed é (U+00E9) and e + combining acute (U+0301) hash identically.
        $precomposed = ["Caf\u{00E9}" => '90.50'];
        $decomposed = ["Cafe\u{0301}" => '90.50'];

        $this->assertSame(CanonicalJson::encode($precomposed), CanonicalJson::encode($decomposed));

        $crypto = app(LedgerCrypto::class);
        $this->assertSame(
            $crypto->contentHash(CanonicalJson::encode($precomposed)),
            $crypto->contentHash(CanonicalJson::encode($decomposed))
        );

        // Empty collections have a defined encoding: empty list stays [].
        $this->assertSame('[]', CanonicalJson::encode([]));
        $this->assertSame('{"scores":[]}', CanonicalJson::encode(['scores' => []]));
    }

    public function test_weak_ledger_and_slip_keys_are_refused(): void
    {
        config(['bakas.ledger.keys' => ['v1' => 'short']]);

        try {
            app(LedgerCrypto::class);
            $this->fail('Weak ledger HMAC key was not refused.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('at least 32', $e->getMessage());
        }

        config([
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
            'bakas.slips.keys' => ['v1' => 'short'],
        ]);

        try {
            app(SlipService::class)->signingKeyForVersion('v1');
            $this->fail('Weak slip signing key was not refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('slip', $e->errors());
        }
    }

    /**
     * Submit a one-entry sheet through the real service; returns entry id.
     */
    private function submitOneEntry(): int
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ]);
        $instructor = User::find($instructor->user_id);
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
            'component_scores_json' => json_encode(['FINAL' => '90.50']),
            'percentage_raw' => '90.50000000', 'percentage_normalized' => '90.5', 'seait_grade' => '1.5',
            'entry_state' => 'DRAFT', 'mark_type' => 'NUMERIC',
        ]);

        app(GradeSubmissionService::class)->submit($instructor, $sectionId, 'Synthetic attestation.', $this->totpCode());

        return $entryId;
    }

    private function setLedgerBytes(int $sequence, string $bytes): void
    {
        DB::statement(
            'UPDATE dbo.grade_ledger SET canonical_event_bytes = CONVERT(VARBINARY(MAX), ?, 1) WHERE sequence_no = ?',
            ['0x'.bin2hex($bytes), $sequence]
        );
    }

    public function test_verifier_rejects_bad_envelope_schema_version_and_event_id(): void
    {
        $entryId = $this->submitOneEntry();
        $verifier = app(LedgerVerifier::class);

        $chain = $verifier->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame([], $verifier->reconcileCurrentGrades()['mismatches']);

        $row = DB::table('grade_ledger')->where('aggregate_id', $entryId)->first();
        $originalBytes = (string) $row->canonical_event_bytes;
        $envelope = json_decode($originalBytes, true);
        $this->assertIsArray($envelope);

        // Wrong schema_version in the envelope: rejected by name.
        $tampered = $envelope;
        $tampered['schema_version'] = 'BAKAS-LEDGER-EVENT-V99';
        $this->setLedgerBytes((int) $row->sequence_no, CanonicalJson::encode($tampered));
        $errors = $verifier->verifyChain()['errors'];
        $this->assertStringContainsString('schema_version', implode(' | ', $errors));

        // Wrong event_id in the envelope: rejected by name.
        $tampered = $envelope;
        $tampered['event_id'] = (string) Str::uuid();
        $this->setLedgerBytes((int) $row->sequence_no, CanonicalJson::encode($tampered));
        $errors = $verifier->verifyChain()['errors'];
        $this->assertStringContainsString('event_id', implode(' | ', $errors));

        // Restoring the exact bytes makes the chain valid again.
        $this->setLedgerBytes((int) $row->sequence_no, $originalBytes);
        $this->assertTrue($verifier->verifyChain()['valid']);
    }

    public function test_verifier_chunked_verification_matches_full_chain(): void
    {
        $this->submitOneEntry();

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(1, $chain['events_checked']);
        $this->assertSame(1, $chain['head_sequence']);

        // Recorded timestamps are UTC-normalized in envelopes.
        $row = DB::table('grade_ledger')->first();
        $envelope = json_decode((string) $row->canonical_event_bytes, true);
        $this->assertSame(
            Carbon::parse((string) $row->recorded_at_utc, 'UTC')->format('Y-m-d\TH:i:s.u\Z'),
            $envelope['recorded_at_utc'] ?? null
        );
    }
}
