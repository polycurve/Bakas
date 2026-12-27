<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Grades\GradeConverter;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @var array<int, string>
     */
    private array $workerFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->workerFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeUser(string $role, array $attributes = []): User
    {
        $defaults = ['role_code' => $role];

        if ($role !== 'STUDENT' && ! array_key_exists('two_factor_confirmed_at', $attributes)) {
            $defaults['two_factor_confirmed_at'] = now('UTC');
        }

        return User::factory()->create(array_merge($defaults, $attributes));
    }

    private function writeWorker(string $name, string $body): string
    {
        $base = base_path();
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bakas_worker_'.$name.'_'.bin2hex(random_bytes(4)).'.php';

        $code = "<?php\n\n"
            .'require '.var_export($base.'/vendor/autoload.php', true).";\n"
            .'$app = require '.var_export($base.'/bootstrap/app.php', true).";\n"
            ."\$app->loadEnvironmentFrom('.env.testing');\n"
            .'$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();'."\n"
            ."if (Illuminate\\Support\\Facades\\DB::connection()->getDatabaseName() !== 'bakas_test') {\n"
            ."    fwrite(STDERR, \"Refusing to run worker outside bakas_test\\n\");\n"
            ."    exit(2);\n"
            ."}\n"
            .$body."\n";

        file_put_contents($path, $code);
        $this->workerFiles[] = $path;

        return $path;
    }

    /**
     * @param  array<int, array<int, string>>  $commands
     * @return array<int, array{output: string, error: string, exit: int}>
     */
    private function runParallel(array $commands, int $timeout = 120): array
    {
        $processes = [];

        foreach ($commands as $command) {
            $process = new Process($command);
            $process->setTimeout($timeout);
            $process->start();
            $processes[] = $process;
        }

        $results = [];

        foreach ($processes as $process) {
            $process->wait();
            $results[] = [
                'output' => $process->getOutput(),
                'error' => $process->getErrorOutput(),
                'exit' => $process->getExitCode(),
            ];
        }

        return $results;
    }

    public function test_parallel_slip_issue_allocates_unique_ids_and_keeps_the_ledger_chain_valid(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $instructor = $this->makeUser('INSTRUCTOR');
        $suffix = substr(uniqid(), -7);

        $departmentId = (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'D'.$suffix,
            'department_name' => 'Concurrency Department',
            'college_name' => 'Concurrency College',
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
            'subject_title' => 'Concurrency Subject',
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
            $student = $this->makeUser('STUDENT', ['student_number' => 'CONC-'.$suffix.'-'.$index]);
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

        $worker = $this->writeWorker('slip_issue', <<<'PHP'
$registrar = App\Models\User::find((int) $argv[1]);

try {
    $result = app(App\Support\Slips\SlipService::class)->issue($registrar, (int) $argv[2], (int) $argv[3]);
    echo json_encode(['ok' => true, 'slip_id' => (int) $result['slip_id']]);
} catch (Illuminate\Validation\ValidationException $e) {
    echo json_encode(['ok' => false, 'errors' => $e->errors()]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'exception' => get_class($e).': '.$e->getMessage()]);
}
PHP
        );

        $commands = [];
        foreach ($studentIds as $studentId) {
            $commands[] = [PHP_BINARY, $worker, (string) $registrar->user_id, (string) $studentId, (string) $termId];
        }

        $results = $this->runParallel($commands);
        $slipIds = [];
        $retryStudentIds = [];

        foreach ($results as $index => $result) {
            $decoded = json_decode(trim($result['output']), true);
            $this->assertIsArray($decoded, 'Worker output must be JSON: '.$result['output'].' '.$result['error']);
            $this->assertSame(0, $result['exit'], 'Worker exited non-zero: '.$result['error']);

            if (($decoded['ok'] ?? false) === true) {
                $slipIds[] = (int) $decoded['slip_id'];

                continue;
            }

            $errors = json_encode($decoded['errors'] ?? $decoded['exception'] ?? $decoded);
            $this->assertStringContainsString(
                'concurrently',
                (string) $errors,
                'Only a retryable concurrent-ledger error is acceptable from a losing writer: '.$errors
            );
            $retryStudentIds[] = $studentIds[$index];
        }

        $this->assertNotEmpty($slipIds, 'At least one concurrent slip issue must succeed.');

        // Retry the losing writer(s) sequentially; each retry must succeed.
        foreach ($retryStudentIds as $studentId) {
            try {
                $retry = app(SlipService::class)->issue($registrar, $studentId, $termId);
                $slipIds[] = (int) $retry['slip_id'];
            } catch (ValidationException $e) {
                $this->fail('Sequential retry after a concurrent slip-issue conflict failed: '.json_encode($e->errors()));
            }
        }

        $this->assertCount(2, $slipIds);
        $this->assertCount(2, array_unique($slipIds), 'Parallel slip issuance must allocate unique slip IDs.');

        $slips = DB::table('grade_slips')->where('term_id', $termId)->orderBy('grade_slip_id')->get(['grade_slip_id', 'slip_status']);
        $this->assertCount(2, $slips);
        $sortedSlipIds = $slipIds;
        sort($sortedSlipIds);
        $this->assertSame($sortedSlipIds, $slips->pluck('grade_slip_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['VALID', 'VALID'], $slips->pluck('slip_status')->all());

        $verifier = app(LedgerVerifier::class);
        $chain = $verifier->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(2, $chain['events_checked']);
        $this->assertSame(2, $chain['head_sequence']);
        $this->assertTrue($chain['head_consistent']);
        $this->assertSame([], $verifier->reconcileSlipStatuses()['mismatches']);
    }

    public function test_parallel_ledger_append_serializes_on_expected_previous_sequence(): void
    {
        $actor = $this->makeUser('INSTRUCTOR');

        $worker = $this->writeWorker('ledger_append', <<<'PHP'
$crypto = app(App\Support\Ledger\LedgerCrypto::class);
$keyVersion = $crypto->activeKeyVersion();
$now = Illuminate\Support\Carbon::now('UTC');
$eventId = (string) Illuminate\Support\Str::uuid();
$envelope = [
    'schema_version' => App\Support\Ledger\LedgerCrypto::SCHEMA_VERSION,
    'sequence_no' => 1,
    'event_id' => $eventId,
    'event_type' => 'GRADE_SUBMITTED',
    'aggregate_type' => 'grade_entry',
    'aggregate_id' => (int) $argv[2],
    'actor_user_id' => (int) $argv[1],
    'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
    'key_version' => $keyVersion,
    'payload' => ['concurrency_probe' => (int) $argv[2]],
];
$bytes = App\Support\Ledger\CanonicalJson::encode($envelope);
$hash = $crypto->entryHash($keyVersion, App\Support\Ledger\LedgerCrypto::ZERO_HASH, $bytes);

try {
    $rows = Illuminate\Support\Facades\DB::transaction(function () use ($eventId, $bytes, $hash, $keyVersion, $now, $argv) {
        return Illuminate\Support\Facades\DB::select(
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
                (int) $argv[2],
                (int) $argv[1],
                $now->format('Y-m-d H:i:s.u'),
                $keyVersion,
                0,
            ]
        );
    });

    echo json_encode(['ok' => true, 'sequence_no' => (int) $rows[0]->sequence_no]);
} catch (Illuminate\Database\QueryException $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
PHP
        );

        $commands = [
            [PHP_BINARY, $worker, (string) $actor->user_id, '901'],
            [PHP_BINARY, $worker, (string) $actor->user_id, '902'],
        ];

        $results = $this->runParallel($commands);
        $successes = [];
        $failures = [];

        foreach ($results as $result) {
            $decoded = json_decode(trim($result['output']), true);
            $this->assertIsArray($decoded, 'Worker output must be JSON: '.$result['output'].' '.$result['error']);
            $this->assertSame(0, $result['exit'], 'Worker exited non-zero: '.$result['error']);

            if (($decoded['ok'] ?? false) === true) {
                $successes[] = (int) $decoded['sequence_no'];
            } else {
                $failures[] = (string) ($decoded['error'] ?? '');
            }
        }

        $this->assertCount(1, $successes, 'Exactly one concurrent ledger append may claim sequence 1.');
        $this->assertSame([1], $successes);
        $this->assertCount(1, $failures, 'The losing concurrent ledger append must fail.');
        $this->assertStringContainsString('Ledger head changed concurrently', $failures[0]);

        $this->assertSame(1, DB::table('grade_ledger')->count());
        $this->assertSame(1, (int) DB::table('ledger_head')->where('head_id', 1)->value('last_sequence'));

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(1, $chain['events_checked']);
        $this->assertTrue($chain['head_consistent']);
    }

    public function test_parallel_grade_sheet_submissions_keep_the_ledger_chain_valid(): void
    {
        $suffix = substr(uniqid(), -7);
        $registrar = $this->makeUser('REGISTRAR');
        $departmentId = (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'D'.$suffix,
            'department_name' => 'Submission Concurrency Department',
            'college_name' => 'Concurrency College',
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
            'subject_title' => 'Submission Concurrency Subject',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
        ];
        $converted = app(GradeConverter::class)->convert('90');

        // Two rounds of six parallel submissions: widening the race window so a
        // stale-envelope append (envelope sequence_no != assigned column
        // sequence) cannot slip through unnoticed.
        for ($round = 1; $round <= 2; $round++) {
            $jobs = [];

            foreach ([1, 2, 3, 4, 5, 6] as $index) {
                $instructor = $this->makeUser('INSTRUCTOR');
                $instructor->forceFill([
                    'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
                    'two_factor_confirmed_at' => now(),
                    'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
                ])->save();
                $instructor = User::find($instructor->user_id);

                $student = $this->makeUser('STUDENT', ['student_number' => 'SUBC-'.$suffix.'-'.$round.'-'.$index]);

                $sectionId = (int) DB::table('class_sections')->insertGetId([
                    'term_id' => $termId,
                    'subject_id' => $subjectId,
                    'department_id' => $departmentId,
                    'section_code' => 'SEC'.$round.$index.'-'.$suffix,
                    'instructor_user_id' => $instructor->user_id,
                    'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
                    'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
                    'section_status' => 'OPEN',
                    'created_by' => $registrar->user_id,
                ]);
                $enrollmentId = (int) DB::table('enrollments')->insertGetId([
                    'section_id' => $sectionId,
                    'student_user_id' => $student->user_id,
                    'enrollment_status' => 'ENROLLED',
                    'created_by' => $registrar->user_id,
                ]);
                DB::statement(
                    'INSERT INTO dbo.grade_formula_versions
                    (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
                 VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
                    [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('88', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
                );
                $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

                DB::transaction(function () use ($instructor, $enrollmentId, $formulaId, $converted): void {
                    DB::statement(
                        'EXEC dbo.usp_SaveGradeDraft @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?, @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?',
                        [$instructor->user_id, $enrollmentId, $formulaId, json_encode(['FINAL' => '90']), '90.00000000', $converted['percentage_normalized'], $converted['seait_grade'], 'NUMERIC']
                    );
                });

                $jobs[] = ['instructor' => $instructor, 'sectionId' => $sectionId];
            }

            $worker = $this->writeWorker('grade_submit', <<<'PHP'
$instructor = App\Models\User::find((int) $argv[1]);
$google2fa = app(PragmaRX\Google2FA\Google2FA::class);
$service = app(App\Support\Ledger\GradeSubmissionService::class);

for ($attempt = 1; $attempt <= 12; $attempt++) {
    $code = (string) $google2fa->oathTotp($argv[3], (int) $google2fa->getTimestamp());
    try {
        $count = $service->submit($instructor, (int) $argv[2], 'Synthetic concurrent submission attestation.', $code);
        echo json_encode(['ok' => true, 'count' => $count, 'attempts' => $attempt]);
        exit(0);
    } catch (Illuminate\Validation\ValidationException $e) {
        $errors = json_encode($e->errors());
        if (str_contains($errors, 'concurrently') && $attempt < 12) {
            usleep(200000 * $attempt);
            continue;
        }
        echo json_encode(['ok' => false, 'errors' => $e->errors(), 'attempts' => $attempt]);
        exit(3);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'exception' => get_class($e).': '.$e->getMessage(), 'attempts' => $attempt]);
        exit(3);
    }
}
PHP
            );

            $commands = [];
            foreach ($jobs as $job) {
                $commands[] = [PHP_BINARY, $worker, (string) $job['instructor']->user_id, (string) $job['sectionId'], 'JBSWY3DPEHPK3PXP'];
            }

            $results = $this->runParallel($commands, 180);

            foreach ($results as $result) {
                $decoded = json_decode(trim($result['output']), true);
                $this->assertIsArray($decoded, 'Worker output must be JSON: '.$result['output'].' '.$result['error']);
                $this->assertSame(0, $result['exit'], 'Submission worker failed: '.$result['error'].' '.json_encode($decoded));
                $this->assertTrue($decoded['ok'] ?? false, json_encode($decoded));
                $this->assertSame(1, $decoded['count']);
            }

            $this->assertSame(6 * $round, DB::table('grade_entries')->where('entry_state', 'SUBMITTED')->count());
            $this->assertSame(6 * $round, DB::table('grade_ledger')->where('event_type', 'GRADE_SUBMITTED')->count());

            $verifier = app(LedgerVerifier::class);
            $chain = $verifier->verifyChain();
            $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
            $this->assertSame(6 * $round, $chain['events_checked']);
            $this->assertSame(6 * $round, $chain['head_sequence']);
            $this->assertSame([], $verifier->reconcileCurrentGrades()['mismatches']);

            // Every stored envelope must claim exactly the position it was appended at.
            foreach (DB::table('grade_ledger')->orderBy('sequence_no')->get(['sequence_no', 'canonical_event_bytes']) as $row) {
                $envelope = json_decode((string) $row->canonical_event_bytes, true);
                $this->assertSame((int) $row->sequence_no, (int) ($envelope['sequence_no'] ?? -1));
            }
        }
    }

    public function test_append_ledger_event_rejects_envelope_claiming_stale_sequence_position(): void
    {
        $actor = $this->makeUser('INSTRUCTOR');
        $crypto = app(LedgerCrypto::class);
        $keyVersion = $crypto->activeKeyVersion();
        $now = Carbon::now('UTC');

        $buildEnvelope = function (int $claimedSequence, string $previousHash, int $aggregateId) use ($crypto, $keyVersion, $now, $actor): array {
            $envelope = [
                'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                'sequence_no' => $claimedSequence,
                'event_id' => (string) Str::uuid(),
                'event_type' => 'GRADE_SUBMITTED',
                'aggregate_type' => 'grade_entry',
                'aggregate_id' => $aggregateId,
                'actor_user_id' => (int) $actor->user_id,
                'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
                'key_version' => $keyVersion,
                'payload' => ['stale_envelope_probe' => $aggregateId],
            ];
            $bytes = CanonicalJson::encode($envelope);

            return [
                'event_id' => $envelope['event_id'],
                'bytes' => $bytes,
                'hash' => $crypto->entryHash($keyVersion, $previousHash, $bytes),
            ];
        };

        $append = function (array $built, int $expectedPrevious) use ($keyVersion, $now, $actor): int {
            $rows = DB::transaction(function () use ($built, $expectedPrevious, $keyVersion, $now, $actor): array {
                return DB::select(
                    'DECLARE @seq BIGINT;
                     DECLARE @bytes VARBINARY(MAX) = CONVERT(VARBINARY(MAX), ?, 1);
                     DECLARE @hash BINARY(32) = CONVERT(BINARY(32), ?, 1);
                     EXEC dbo.usp_AppendLedgerEvent
                        @event_id = ?, @event_type = ?, @aggregate_type = ?, @aggregate_id = ?, @actor_user_id = ?,
                        @recorded_at_utc = ?, @canonical_event_bytes = @bytes, @entry_hash = @hash,
                        @key_version = ?, @expected_previous_sequence = ?, @sequence_no = @seq OUTPUT;
                     SELECT @seq AS sequence_no;',
                    [
                        '0x'.bin2hex($built['bytes']),
                        '0x'.bin2hex($built['hash']),
                        $built['event_id'],
                        'GRADE_SUBMITTED',
                        'grade_entry',
                        $expectedPrevious === 0 ? 9101 : 9102,
                        (int) $actor->user_id,
                        $now->format('Y-m-d H:i:s.u'),
                        $keyVersion,
                        $expectedPrevious,
                    ]
                );
            });

            return (int) $rows[0]->sequence_no;
        };

        // Valid first append at position 1.
        $first = $buildEnvelope(1, LedgerCrypto::ZERO_HASH, 9101);
        $this->assertSame(1, $append($first, 0));

        // Stale envelope: claims sequence_no 1 chained to genesis, but the head
        // has already advanced to 1, so it would be appended at position 2.
        // The appender must fail closed with the retryable concurrent error and
        // append nothing, instead of corrupting the chain.
        $stale = $buildEnvelope(1, LedgerCrypto::ZERO_HASH, 9102);

        try {
            $append($stale, 1);
            $this->fail('Stale envelope claiming sequence 1 was appended at position 2.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Ledger head changed concurrently', $e->getMessage());
        }

        $this->assertSame(1, DB::table('grade_ledger')->count());

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(1, $chain['events_checked']);
    }
}
