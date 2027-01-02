<?php

namespace App\Support\Ledger;

use App\Models\User;
use App\Support\Auth\TotpService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Instructor grade-sheet submission (blueprint Stage 6 / §11.6):
 * fresh TOTP + attestation -> atomic usp_SubmitGradeSheet in one SQL
 * transaction that locks ledger_head (UPDLOCK, HOLDLOCK), appends one
 * GRADE_SUBMITTED event per draft grade entry via usp_AppendLedgerEvent,
 * updates the ledger head, locks the grade rows, and writes the audit event.
 */
class GradeSubmissionService
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly LedgerCrypto $crypto,
    ) {}

    public function submit(User $instructor, int $sectionId, string $attestation, string $totpCode): int
    {
        $encryptedSecret = $instructor->getRawOriginal('two_factor_secret');

        if (! is_string($encryptedSecret) || $encryptedSecret === '' || $instructor->two_factor_confirmed_at === null) {
            throw ValidationException::withMessages([
                'totp_code' => 'Two-factor authentication must be enabled before submitting grades.',
            ]);
        }

        $secret = Crypt::decryptString($encryptedSecret);
        $step = $this->totp->verifyAndGetStep($secret, trim($totpCode));

        if ($step === null) {
            throw ValidationException::withMessages(['totp_code' => 'The authentication code is invalid.']);
        }

        $entries = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->where('e.section_id', $sectionId)
            ->where('ge.entry_state', 'DRAFT')
            ->orderBy('ge.grade_entry_id')
            ->get([
                'ge.grade_entry_id',
                'ge.enrollment_id',
                'ge.formula_version_id',
                'ge.component_scores_json',
                'ge.percentage_raw',
                'ge.percentage_normalized',
                'ge.seait_grade',
                'ge.mark_type',
                'ge.row_version',
            ]);

        if ($entries->isEmpty()) {
            throw ValidationException::withMessages([
                'submit' => 'There are no draft grades to submit for this section.',
            ]);
        }

        $keyVersion = $this->crypto->activeKeyVersion();
        $now = Carbon::now('UTC');
        $recordedAtEnvelope = $now->format('Y-m-d\TH:i:s.u\Z');
        $recordedAtDb = $now->format('Y-m-d H:i:s.u');

        try {
            $submittedCount = DB::transaction(function () use ($instructor, $sectionId, $attestation, $step, $recordedAtEnvelope, $recordedAtDb, $entries, $keyVersion): int {
                DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$instructor->user_id, $step]);

                // Lock ledger_head BEFORE building signed envelopes, so
                // sequence_no and the previous hash are read under the same
                // lock that serializes appends. Building envelopes from an
                // unlocked stale read let a concurrent commit append an
                // envelope at a position its sequence/hash do not claim.
                $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WITH (UPDLOCK, HOLDLOCK) WHERE head_id = 1');
                $sequence = (int) ($head->last_sequence ?? 0);
                $pendingPrevious = is_string($head->last_hash ?? null) && strlen((string) $head->last_hash) === 32
                    ? (string) $head->last_hash
                    : LedgerCrypto::ZERO_HASH;

                $items = [];

                foreach ($entries as $entry) {
                    $sequence++;

                    $scores = null;

                    if (is_string($entry->component_scores_json) && $entry->component_scores_json !== '') {
                        $decoded = json_decode($entry->component_scores_json, true);
                        $scores = is_array($decoded) ? $decoded : null;
                    }

                    $percentageRaw = self::normalizeSqlDecimal($entry->percentage_raw);
                    $percentageNormalized = self::normalizeSqlDecimal($entry->percentage_normalized);
                    $seaitGrade = self::normalizeSqlDecimal($entry->seait_grade);

                    $payload = [
                        'grade_entry_id' => (int) $entry->grade_entry_id,
                        'enrollment_id' => (int) $entry->enrollment_id,
                        'formula_version_id' => $entry->formula_version_id !== null ? (int) $entry->formula_version_id : null,
                        'entry_state' => 'SUBMITTED',
                        'attestation' => $attestation,
                        'mark_type' => (string) $entry->mark_type,
                        'component_scores' => $scores,
                        'percentage_raw' => $percentageRaw,
                        'percentage_normalized' => $percentageNormalized,
                        'seait_grade' => $seaitGrade,
                    ];

                    $eventId = (string) Str::uuid();

                    $envelope = [
                        'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                        'sequence_no' => $sequence,
                        'event_id' => $eventId,
                        'event_type' => 'GRADE_SUBMITTED',
                        'aggregate_type' => 'grade_entry',
                        'aggregate_id' => (int) $entry->grade_entry_id,
                        'actor_user_id' => (int) $instructor->user_id,
                        'recorded_at_utc' => $recordedAtEnvelope,
                        'key_version' => $keyVersion,
                        'payload' => $payload,
                    ];

                    $canonicalBytes = CanonicalJson::encode($envelope);
                    $entryHash = $this->crypto->entryHash($keyVersion, $pendingPrevious, $canonicalBytes);
                    $contentHash = $this->crypto->contentHash(CanonicalJson::encode($payload));

                    $items[] = [
                        'grade_entry_id' => (int) $entry->grade_entry_id,
                        'component_scores_json' => $scores !== null ? CanonicalJson::encode($scores) : null,
                        'percentage_raw' => $percentageRaw,
                        'percentage_normalized' => $percentageNormalized,
                        'seait_grade' => $seaitGrade,
                        'mark_type' => (string) $entry->mark_type,
                        'row_version_hex' => '0x'.bin2hex((string) $entry->row_version),
                        'event_id' => $eventId,
                        'canonical_event_bytes_hex' => '0x'.bin2hex($canonicalBytes),
                        'entry_hash_hex' => '0x'.bin2hex($entryHash),
                        'key_version' => $keyVersion,
                        'grade_content_hash_hex' => '0x'.bin2hex($contentHash),
                    ];

                    $pendingPrevious = $entryHash;
                }

                $entriesJson = $this->buildEntriesJson($items);

                DB::select(
                    'DECLARE @cnt INT;
                     EXEC dbo.usp_SubmitGradeSheet
                        @actor_user_id = ?, @section_id = ?, @attestation_text = ?, @submitted_at_utc = ?, @entries_json = ?,
                        @submitted_count = @cnt OUTPUT;
                     SELECT @cnt AS submitted_count;',
                    [$instructor->user_id, $sectionId, $attestation, $recordedAtDb, $entriesJson]
                );

                return count($items);
            });
        } catch (QueryException $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'Ledger head changed concurrently')) {
                throw ValidationException::withMessages([
                    'submit' => 'The ledger was updated concurrently. Please submit again.',
                ]);
            }

            if (str_contains($message, 'TOTP step already consumed')) {
                throw ValidationException::withMessages([
                    'totp_code' => 'This authentication code has already been used. Wait for the next code.',
                ]);
            }

            if (str_contains($message, 'Grade entry is locked or changed concurrently')) {
                throw ValidationException::withMessages([
                    'submit' => 'A grade entry changed concurrently. Reload the gradebook and try again.',
                ]);
            }

            if (str_contains($message, 'recomputation')) {
                throw ValidationException::withMessages([
                    'submit' => 'Grade values do not match the formula recomputation. Reload the gradebook and try again.',
                ]);
            }

            throw $e;
        }

        return $submittedCount;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function buildEntriesJson(array $items): string
    {
        $encodeString = static fn (?string $value): string => $value === null
            ? 'null'
            : (string) json_encode($value, JSON_THROW_ON_ERROR);

        // Decimal columns are embedded as JSON numeric literals (no PHP float
        // conversion) so OPENJSON DECIMAL() conversion receives exact values.
        $encodeDecimal = static function (?string $value): string {
            if ($value === null) {
                return 'null';
            }

            if (preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1) {
                throw ValidationException::withMessages(['submit' => 'A stored grade value is not a valid decimal.']);
            }

            return $value;
        };

        $objects = [];

        foreach ($items as $item) {
            $objects[] = '{'
                .'"grade_entry_id":'.$item['grade_entry_id']
                .',"component_scores_json":'.$encodeString($item['component_scores_json'])
                .',"percentage_raw":'.$encodeDecimal($item['percentage_raw'])
                .',"percentage_normalized":'.$encodeDecimal($item['percentage_normalized'])
                .',"seait_grade":'.$encodeDecimal($item['seait_grade'])
                .',"mark_type":'.$encodeString($item['mark_type'])
                .',"row_version_hex":'.$encodeString($item['row_version_hex'])
                .',"event_id":'.$encodeString($item['event_id'])
                .',"canonical_event_bytes_hex":'.$encodeString($item['canonical_event_bytes_hex'])
                .',"entry_hash_hex":'.$encodeString($item['entry_hash_hex'])
                .',"key_version":'.$encodeString($item['key_version'])
                .',"grade_content_hash_hex":'.$encodeString($item['grade_content_hash_hex'])
                .'}';
        }

        return '['.implode(',', $objects).']';
    }

    /**
     * Normalize SQL Server sqlsrv driver decimals like ".00000000" to "0.00000000".
     */
    private static function normalizeSqlDecimal(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = (string) $value;
        if (str_starts_with($text, '.')) {
            return '0'.$text;
        }
        if (str_starts_with($text, '-.')) {
            return '-0'.substr($text, 1);
        }

        return $text;
    }
}
