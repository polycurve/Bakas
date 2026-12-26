<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class KeyRotationTest extends TestCase
{
    use DatabaseMigrations;

    private const LEDGER_V1 = '1111111111111111111111111111111111111111111111111111111111111111';

    private const LEDGER_V2 = '2222222222222222222222222222222222222222222222222222222222222222';

    private const SLIP_V1 = 'cdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcd';

    private const SLIP_V2 = 'efefefefefefefefefefefefefefefefefefefefefefefefefefefefefefefef';

    public function test_ledger_verifies_v1_and_v2_events_during_rotation_and_fails_when_old_key_is_removed(): void
    {
        $actor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => self::LEDGER_V1, 'v2' => self::LEDGER_V2],
        ]);

        $this->appendLedgerEvent($actor, 1, 0, 701);

        config(['bakas.ledger.active_key_version' => 'v2']);

        $this->appendLedgerEvent($actor, 2, 1, 702);

        $this->assertSame(
            ['v1', 'v2'],
            DB::table('grade_ledger')->orderBy('sequence_no')->pluck('key_version')->all()
        );

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(2, $chain['events_checked']);
        $this->assertSame(2, $chain['head_sequence']);
        $this->assertTrue($chain['head_consistent']);

        // During rotation both keys are configured. Removing the old key must
        // fail closed for the historical v1 event instead of silently skipping it.
        config(['bakas.ledger.keys' => ['v2' => self::LEDGER_V2]]);
        $broken = app(LedgerVerifier::class)->verifyChain();
        $this->assertFalse($broken['valid']);
        $this->assertStringContainsString('v1', implode(' ', $broken['errors']));
    }

    public function test_slip_signing_verifies_stored_v1_and_v2_versions_and_fails_when_old_key_is_removed(): void
    {
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $suffix = substr(uniqid(), -7);

        $departmentId = (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'D'.$suffix,
            'department_name' => 'Rotation Department',
            'college_name' => 'Rotation College',
            'is_active' => 1,
        ]);
        $termId = (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix,
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $registrar->user_id,
        ]);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => 'S'.$suffix,
            'subject_title' => 'Rotation Subject',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
        $sectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'program_head_user_id' => null,
            'college_dean_user_id' => null,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $registrar->user_id,
        ]);

        $studentIds = [];

        foreach ([1, 2] as $index) {
            $student = User::factory()->create([
                'role_code' => 'STUDENT',
                'student_number' => 'ROT-'.$suffix.'-'.$index,
            ]);
            $studentIds[] = (int) $student->user_id;
            $enrollmentId = (int) DB::table('enrollments')->insertGetId([
                'section_id' => $sectionId,
                'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED',
                'created_by' => $registrar->user_id,
            ]);
            DB::table('grade_entries')->insert([
                'enrollment_id' => $enrollmentId,
                'entry_state' => 'SUBMITTED',
                'mark_type' => 'NUMERIC',
                'percentage_raw' => '89.00000000',
                'percentage_normalized' => '89.0',
                'seait_grade' => '1.9',
                'submitted_by' => $instructor->user_id,
                'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
            ]);
        }

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => self::LEDGER_V1, 'v2' => self::LEDGER_V2],
            'bakas.slips.active_key_version' => 'v1',
            'bakas.slips.keys' => ['v1' => self::SLIP_V1, 'v2' => self::SLIP_V2],
        ]);

        $first = app(SlipService::class)->issue($registrar, $studentIds[0], $termId);

        config([
            'bakas.ledger.active_key_version' => 'v2',
            'bakas.slips.active_key_version' => 'v2',
        ]);

        $second = app(SlipService::class)->issue($registrar, $studentIds[1], $termId);

        $versions = DB::table('grade_slips')
            ->where('term_id', $termId)
            ->orderBy('grade_slip_id')
            ->pluck('signing_key_version')
            ->all();
        $this->assertSame(['v1', 'v2'], $versions);

        $ledgerChain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($ledgerChain['valid'], implode(' | ', $ledgerChain['errors']));
        $this->assertSame(['v1', 'v2'], DB::table('grade_ledger')->orderBy('sequence_no')->pluck('key_version')->all());

        $service = app(SlipService::class);
        $this->assertSame('valid', $service->verify($first['token'])['status']);
        $this->assertSame('valid', $service->verify($second['token'])['status']);

        // Removing the old slip signing key invalidates only the v1 slip.
        config(['bakas.slips.keys' => ['v2' => self::SLIP_V2]]);
        $service = app(SlipService::class);
        $this->assertSame('invalid', $service->verify($first['token'])['status']);
        $this->assertSame('valid', $service->verify($second['token'])['status']);
    }

    private function appendLedgerEvent(User $actor, int $sequence, int $expectedPreviousSequence, int $aggregateId): void
    {
        $crypto = app(LedgerCrypto::class);
        $keyVersion = $crypto->activeKeyVersion();
        $now = Carbon::now('UTC');
        $eventId = (string) Str::uuid();

        $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WHERE head_id = 1');
        $previousHash = is_string($head->last_hash ?? null) && strlen((string) $head->last_hash) === 32
            ? (string) $head->last_hash
            : LedgerCrypto::ZERO_HASH;

        $envelope = [
            'schema_version' => LedgerCrypto::SCHEMA_VERSION,
            'sequence_no' => $sequence,
            'event_id' => $eventId,
            'event_type' => 'GRADE_SUBMITTED',
            'aggregate_type' => 'grade_entry',
            'aggregate_id' => $aggregateId,
            'actor_user_id' => (int) $actor->user_id,
            'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
            'key_version' => $keyVersion,
            'payload' => ['rotation_probe' => $sequence],
        ];

        $bytes = CanonicalJson::encode($envelope);
        $hash = $crypto->entryHash($keyVersion, $previousHash, $bytes);

        DB::transaction(function () use ($eventId, $bytes, $hash, $keyVersion, $now, $actor, $aggregateId, $expectedPreviousSequence): void {
            DB::select(
                'DECLARE @seq BIGINT;
                 DECLARE @bytes VARBINARY(MAX) = CONVERT(VARBINARY(MAX), ?, 1);
                 DECLARE @hash BINARY(32) = CONVERT(BINARY(32), ?, 1);
                 EXEC dbo.usp_AppendLedgerEvent
                    @event_id = ?, @event_type = ?, @aggregate_type = ?, @aggregate_id = ?, @actor_user_id = ?,
                    @recorded_at_utc = ?, @canonical_event_bytes = @bytes, @entry_hash = @hash,
                    @key_version = ?, @expected_previous_sequence = ?, @sequence_no = @seq OUTPUT;
                 SELECT @seq AS sequence_no;',
                [
                    '0x'.bin2hex($bytes),
                    '0x'.bin2hex($hash),
                    $eventId,
                    'GRADE_SUBMITTED',
                    'grade_entry',
                    $aggregateId,
                    (int) $actor->user_id,
                    $now->format('Y-m-d H:i:s.u'),
                    $keyVersion,
                    $expectedPreviousSequence,
                ]
            );
        });
    }
}
