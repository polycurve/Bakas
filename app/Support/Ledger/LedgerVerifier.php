<?php

namespace App\Support\Ledger;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tamper-evident ledger checks (blueprint §4.7):
 *
 * 1. verifyChain() walks grade_ledger in sequence order, recomputes the HMAC
 *    chain from the exact stored canonical bytes, checks the genesis entry,
 *    checks that duplicated envelope metadata agrees with the columns, and
 *    compares the result with ledger_head.
 * 2. reconcileCurrentGrades() compares the current grade_entries rows with the
 *    latest ledger event per entry. A valid chain does not prove the current
 *    grade row was never changed, so both results are reported separately.
 * 3. derivedSlipStatuses()/reconcileSlipStatuses() replay slip ledger events
 *    (issued/revoked/superseded, including supersession by reissue or by an
 *    applied grade change) and compare the derived status with the
 *    grade_slips slip_status column. Verification never trusts the column
 *    alone; mismatches are evidence, never auto-repaired.
 *
 * This class never repairs anything: mismatches are evidence for an
 * authorized investigation.
 */
class LedgerVerifier
{
    public function __construct(private readonly LedgerCrypto $crypto) {}

    /**
     * @return array{valid: bool, events_checked: int, head_sequence: int, head_consistent: bool, errors: array<int, string>}
     */
    public function verifyChain(): array
    {
        // Read ledger_head (UPDLOCK, HOLDLOCK) and the ledger inside one
        // transaction so appenders cannot move the head mid-verification.
        return DB::transaction(fn (): array => $this->verifyChainLocked());
    }

    /**
     * @return array{valid: bool, events_checked: int, head_sequence: int, head_consistent: bool, errors: array<int, string>}
     */
    private function verifyChainLocked(): array
    {
        $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WITH (UPDLOCK, HOLDLOCK) WHERE head_id = 1');

        $errors = [];
        $expectedSequence = 1;
        $previousHash = LedgerCrypto::ZERO_HASH;
        $lastHash = null;
        $eventsChecked = 0;
        $totalRows = 0;
        $stop = false;

        DB::table('grade_ledger')->orderBy('sequence_no')->chunk(1000, function ($rows) use (&$errors, &$expectedSequence, &$previousHash, &$lastHash, &$eventsChecked, &$totalRows, &$stop): bool {
            foreach ($rows as $row) {
                $eventsChecked++;
                $totalRows++;
                $sequence = (int) $row->sequence_no;

                if ($sequence !== $expectedSequence) {
                    $errors[] = "Sequence gap: expected {$expectedSequence}, found {$sequence}.";
                    $stop = true;

                    break;
                }

                $isGenesis = $expectedSequence === 1;
                $storedPrevious = $row->previous_hash;

                if ($isGenesis) {
                    if ($storedPrevious !== null) {
                        $errors[] = 'Genesis event must have NULL previous_hash.';
                    }
                } elseif (! is_string($storedPrevious) || ! hash_equals((string) $lastHash, $storedPrevious)) {
                    $errors[] = "Event {$sequence}: previous_hash does not match the prior entry_hash.";
                }

                $bytes = (string) $row->canonical_event_bytes;
                $envelope = json_decode($bytes, true);

                if (! is_array($envelope)) {
                    $errors[] = "Event {$sequence}: canonical_event_bytes are not valid JSON.";

                    break;
                }

                if ((int) ($envelope['sequence_no'] ?? -1) !== $sequence) {
                    $errors[] = "Event {$sequence}: envelope sequence_no disagrees with the column.";
                }

                if (($envelope['event_type'] ?? null) !== $row->event_type) {
                    $errors[] = "Event {$sequence}: envelope event_type disagrees with the column.";
                }

                if (($envelope['aggregate_type'] ?? null) !== $row->aggregate_type) {
                    $errors[] = "Event {$sequence}: envelope aggregate_type disagrees with the column.";
                }

                if ((int) ($envelope['aggregate_id'] ?? -1) !== (int) $row->aggregate_id) {
                    $errors[] = "Event {$sequence}: envelope aggregate_id disagrees with the column.";
                }

                if ((int) ($envelope['actor_user_id'] ?? -1) !== (int) $row->actor_user_id) {
                    $errors[] = "Event {$sequence}: envelope actor_user_id disagrees with the column.";
                }

                if (($envelope['key_version'] ?? null) !== $row->key_version) {
                    $errors[] = "Event {$sequence}: envelope key_version disagrees with the column.";
                }

                if (($envelope['schema_version'] ?? null) !== LedgerCrypto::SCHEMA_VERSION) {
                    $errors[] = "Event {$sequence}: envelope schema_version disagrees with the supported schema.";
                }

                $envelopeEventId = $envelope['event_id'] ?? null;

                if (! is_string($envelopeEventId)
                    || preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $envelopeEventId) !== 1
                    || strtolower($envelopeEventId) !== strtolower((string) $row->event_id)) {
                    $errors[] = "Event {$sequence}: envelope event_id disagrees with the column.";
                }

                // Fast path for the canonical stored format; Carbon fallback
                // keeps identical semantics for any other parseable value.
                $rawTimestamp = trim((string) $row->recorded_at_utc);

                if (preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})(?:\.(\d+))?$/', $rawTimestamp, $matches) === 1) {
                    $envelopeTimestamp = $matches[1].'T'.$matches[2].'.'.str_pad(substr($matches[3] ?? '0', 0, 6), 6, '0').'Z';
                } else {
                    try {
                        $envelopeTimestamp = Carbon::parse($rawTimestamp, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
                    } catch (Throwable) {
                        $envelopeTimestamp = null;
                    }
                }

                if (($envelope['recorded_at_utc'] ?? null) !== $envelopeTimestamp) {
                    $errors[] = "Event {$sequence}: envelope recorded_at_utc disagrees with the column.";
                }

                try {
                    $computed = $this->crypto->entryHash((string) $row->key_version, $previousHash, $bytes);
                } catch (Throwable) {
                    $errors[] = "Event {$sequence}: HMAC key version [{$row->key_version}] is not configured.";
                    $stop = true;
                    break;
                }

                if (! hash_equals($computed, (string) $row->entry_hash)) {
                    $errors[] = "Event {$sequence}: entry_hash does not match the recomputed HMAC chain value.";
                }

                $previousHash = (string) $row->entry_hash;
                $lastHash = (string) $row->entry_hash;
                $expectedSequence++;
            }

            return ! $stop;
        });

        $headSequence = (int) ($head->last_sequence ?? 0);
        $headConsistent = $head !== null && $headSequence === $totalRows;

        if ($headConsistent) {
            if ($lastHash === null) {
                $headConsistent = $head->last_hash === null;
            } else {
                $headConsistent = is_string($head->last_hash) && hash_equals($lastHash, (string) $head->last_hash);
            }
        }

        if (! $headConsistent) {
            $errors[] = 'ledger_head does not match the last ledger event.';
        }

        return [
            'valid' => $errors === [],
            'events_checked' => $eventsChecked,
            'head_sequence' => $headSequence,
            'head_consistent' => $headConsistent,
            'errors' => $errors,
        ];
    }

    /**
     * @return array{checked: int, mismatches: array<int, array{grade_entry_id: int, reason: string}>}
     */
    public function reconcileCurrentGrades(): array
    {
        $mismatches = [];
        $checked = 0;

        DB::table('grade_entries')
            ->whereIn('entry_state', ['SUBMITTED', 'FINAL'])
            ->chunkById(500, function ($entries) use (&$mismatches, &$checked): void {
                // Batch latest-event lookup per chunk (one grouped query instead
                // of one query per entry — the E-3 scale hotspot).
                $entryIds = $entries->map(fn ($entry): int => (int) $entry->grade_entry_id)->all();
                $latestByEntryId = [];

                if ($entryIds !== []) {
                    $placeholders = implode(',', array_fill(0, count($entryIds), '?'));
                    $latestRows = DB::select(
                        "SELECT l.aggregate_id, l.canonical_event_bytes
                         FROM dbo.grade_ledger AS l
                         INNER JOIN (
                             SELECT aggregate_id, MAX(sequence_no) AS max_seq
                             FROM dbo.grade_ledger
                             WHERE aggregate_type = 'grade_entry'
                               AND event_type IN ('GRADE_SUBMITTED', 'GRADE_CHANGE_APPLIED')
                               AND aggregate_id IN ({$placeholders})
                             GROUP BY aggregate_id
                         ) AS latest ON latest.aggregate_id = l.aggregate_id AND latest.max_seq = l.sequence_no",
                        $entryIds
                    );

                    foreach ($latestRows as $latestRow) {
                        $latestByEntryId[(int) $latestRow->aggregate_id] = $latestRow;
                    }
                }

                foreach ($entries as $entry) {
                    $checked++;

                    $event = $latestByEntryId[(int) $entry->grade_entry_id] ?? null;

                    if ($event === null) {
                        $mismatches[] = [
                            'grade_entry_id' => (int) $entry->grade_entry_id,
                            'reason' => 'No ledger event exists for this submitted grade entry.',
                        ];

                        continue;
                    }

                    $envelope = json_decode((string) $event->canonical_event_bytes, true);
                    $payload = is_array($envelope) ? ($envelope['payload'] ?? null) : null;

                    if (! is_array($payload)) {
                        $mismatches[] = [
                            'grade_entry_id' => (int) $entry->grade_entry_id,
                            'reason' => 'Latest ledger event payload is unreadable.',
                        ];

                        continue;
                    }

                    $current = [
                        'mark_type' => (string) $entry->mark_type,
                        'percentage_raw' => self::normalizeSqlDecimal($entry->percentage_raw),
                        'percentage_normalized' => self::normalizeSqlDecimal($entry->percentage_normalized),
                        'seait_grade' => self::normalizeSqlDecimal($entry->seait_grade),
                    ];

                    $ledgered = [
                        'mark_type' => $payload['mark_type'] ?? null,
                        'percentage_raw' => $payload['percentage_raw'] ?? null,
                        'percentage_normalized' => $payload['percentage_normalized'] ?? null,
                        'seait_grade' => $payload['seait_grade'] ?? null,
                    ];

                    if ($current !== $ledgered) {
                        $mismatches[] = [
                            'grade_entry_id' => (int) $entry->grade_entry_id,
                            'reason' => 'Current grade state differs from the latest ledger event (CURRENT_STATE_MISMATCH).',
                        ];
                    }

                    // Full grade content (P0-09): component scores, formula version,
                    // and the stored content hash must also match the ledger payload.
                    // A tampered component score or hash is detected even when the
                    // headline mark/percentage/grade still agree.
                    if (! array_key_exists('component_scores', $payload)) {
                        $mismatches[] = [
                            'grade_entry_id' => (int) $entry->grade_entry_id,
                            'reason' => 'Latest ledger event payload lacks component scores (CURRENT_STATE_MISMATCH).',
                        ];
                    } else {
                        $currentScores = null;

                        if (is_string($entry->component_scores_json) && $entry->component_scores_json !== '') {
                            $decodedScores = json_decode($entry->component_scores_json, true);
                            $currentScores = is_array($decodedScores) ? $decodedScores : null;
                        }

                        if (CanonicalJson::encode($currentScores) !== CanonicalJson::encode($payload['component_scores'])) {
                            $mismatches[] = [
                                'grade_entry_id' => (int) $entry->grade_entry_id,
                                'reason' => 'Current component scores differ from the latest ledger event (CURRENT_STATE_MISMATCH).',
                            ];
                        }
                    }

                    if (array_key_exists('formula_version_id', $payload)) {
                        $payloadFormulaId = $payload['formula_version_id'] !== null ? (int) $payload['formula_version_id'] : null;
                        $currentFormulaId = $entry->formula_version_id !== null ? (int) $entry->formula_version_id : null;

                        if ($payloadFormulaId !== $currentFormulaId) {
                            $mismatches[] = [
                                'grade_entry_id' => (int) $entry->grade_entry_id,
                                'reason' => 'Current formula version differs from the latest ledger event (CURRENT_STATE_MISMATCH).',
                            ];
                        }
                    }

                    $expectedContentHash = $this->crypto->contentHash(CanonicalJson::encode($payload));
                    $actualContentHash = $entry->grade_content_hash !== null ? (string) $entry->grade_content_hash : null;

                    if ($actualContentHash === null || ! hash_equals($expectedContentHash, $actualContentHash)) {
                        $mismatches[] = [
                            'grade_entry_id' => (int) $entry->grade_entry_id,
                            'reason' => 'Current grade content hash differs from the latest ledger event (CURRENT_STATE_MISMATCH).',
                        ];
                    }
                }

            }, 'grade_entry_id');

        return ['checked' => $checked, 'mismatches' => $mismatches];
    }

    /**
     * Derive each slip's current status by replaying the ledger in sequence:
     * SLIP_ISSUED makes a slip VALID and supersedes any other VALID slip for
     * the same student+term, SLIP_REVOKED/SLIP_SUPERSEDED set terminal states,
     * and GRADE_CHANGE_APPLIED supersedes the student's VALID slips for the
     * entry's term (mirroring usp_ApplyApprovedGradeChange). Slips with no
     * slip event are absent from the result (fail closed at call sites).
     *
     * @return array<int, string> grade_slip_id => VALID|REVOKED|SUPERSEDED
     */
    public function derivedSlipStatuses(): array
    {
        $slipScope = [];

        DB::table('grade_slips')->select(['grade_slip_id', 'student_user_id', 'term_id'])
            ->chunkById(1000, function ($slips) use (&$slipScope): void {
                foreach ($slips as $slip) {
                    $slipScope[(int) $slip->grade_slip_id] = (int) $slip->student_user_id.':'.(int) $slip->term_id;
                }
            }, 'grade_slip_id');

        $entryScope = [];

        DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->select(['ge.grade_entry_id', 'e.student_user_id', 's.term_id'])
            ->chunkById(1000, function ($entries) use (&$entryScope): void {
                foreach ($entries as $entry) {
                    $entryScope[(int) $entry->grade_entry_id] = (int) $entry->student_user_id.':'.(int) $entry->term_id;
                }
            }, 'grade_entry_id');

        $statusBySlip = [];
        $scopeBySlip = [];
        // At most one VALID slip per student+term (filtered unique index), so a
        // scope-indexed pointer replaces rescanning every slip per event.
        $validByScope = [];

        DB::table('grade_ledger')
            ->where(function ($query): void {
                $query->where(function ($slipQuery): void {
                    $slipQuery->where('aggregate_type', 'grade_slip')
                        ->whereIn('event_type', ['SLIP_ISSUED', 'SLIP_REVOKED', 'SLIP_SUPERSEDED']);
                })->orWhere('event_type', 'GRADE_CHANGE_APPLIED');
            })
            ->chunkById(1000, function ($events) use (&$statusBySlip, &$scopeBySlip, &$validByScope, $slipScope, $entryScope): void {
                foreach ($events as $event) {
                    $aggregateId = (int) $event->aggregate_id;

                    if ($event->event_type === 'GRADE_CHANGE_APPLIED') {
                        $key = $entryScope[$aggregateId] ?? null;

                        if ($key !== null && isset($validByScope[$key])) {
                            $statusBySlip[$validByScope[$key]] = 'SUPERSEDED';
                            unset($validByScope[$key]);
                        }

                        continue;
                    }

                    if ($event->aggregate_type !== 'grade_slip') {
                        continue;
                    }

                    $envelope = json_decode((string) $event->canonical_event_bytes, true);
                    $payload = is_array($envelope) && is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [];

                    $key = isset($payload['student_user_id'], $payload['term_id'])
                        ? (int) $payload['student_user_id'].':'.(int) $payload['term_id']
                        : ($slipScope[$aggregateId] ?? null);

                    if ($key !== null) {
                        $scopeBySlip[$aggregateId] = $key;
                    }

                    if ($event->event_type === 'SLIP_ISSUED') {
                        if ($key !== null && isset($validByScope[$key]) && $validByScope[$key] !== $aggregateId) {
                            $statusBySlip[$validByScope[$key]] = 'SUPERSEDED';
                        }

                        $statusBySlip[$aggregateId] = 'VALID';

                        if ($key !== null) {
                            $validByScope[$key] = $aggregateId;
                        }
                    } elseif ($event->event_type === 'SLIP_REVOKED') {
                        $statusBySlip[$aggregateId] = 'REVOKED';

                        if ($key !== null && ($validByScope[$key] ?? null) === $aggregateId) {
                            unset($validByScope[$key]);
                        }
                    } elseif ($event->event_type === 'SLIP_SUPERSEDED') {
                        $statusBySlip[$aggregateId] = 'SUPERSEDED';

                        if ($key !== null && ($validByScope[$key] ?? null) === $aggregateId) {
                            unset($validByScope[$key]);
                        }
                    }
                }
            }, 'sequence_no');

        return $statusBySlip;
    }

    /**
     * Compare every grade_slips row's status column with the ledger-derived
     * status. A slip with no ledger event cannot be cross-checked and is a
     * mismatch (fail closed); nothing is ever auto-repaired.
     *
     * @return array{checked: int, mismatches: array<int, array{grade_slip_id: int, reason: string, expected_status: string|null, actual_status: string}>}
     */
    public function reconcileSlipStatuses(): array
    {
        $derived = $this->derivedSlipStatuses();
        $slips = DB::table('grade_slips')
            ->orderBy('grade_slip_id')
            ->get(['grade_slip_id', 'slip_status']);

        $mismatches = [];
        $checked = 0;

        foreach ($slips as $slip) {
            $checked++;

            $slipId = (int) $slip->grade_slip_id;
            $actual = strtoupper((string) $slip->slip_status);
            $expected = $derived[$slipId] ?? null;

            if ($expected === null) {
                $mismatches[] = [
                    'grade_slip_id' => $slipId,
                    'reason' => 'No slip ledger event exists for this grade slip.',
                    'expected_status' => null,
                    'actual_status' => $actual,
                ];
            } elseif ($expected !== $actual) {
                $mismatches[] = [
                    'grade_slip_id' => $slipId,
                    'reason' => 'Slip status differs from the ledger-derived status (SLIP_STATUS_MISMATCH).',
                    'expected_status' => $expected,
                    'actual_status' => $actual,
                ];
            }
        }

        return ['checked' => $checked, 'mismatches' => $mismatches];
    }

    /**
     * @return array{valid: bool, chain: array<string, mixed>, reconciliation: array{checked: int, mismatches: array<int, array{grade_entry_id: int, reason: string}>}, slip_reconciliation: array{checked: int, mismatches: array<int, array<string, mixed>>}}
     */
    public function report(): array
    {
        $chain = $this->verifyChain();
        $reconciliation = $this->reconcileCurrentGrades();
        $slipReconciliation = $this->reconcileSlipStatuses();

        return [
            'valid' => $chain['valid'] && $reconciliation['mismatches'] === [] && $slipReconciliation['mismatches'] === [],
            'chain' => $chain,
            'reconciliation' => $reconciliation,
            'slip_reconciliation' => $slipReconciliation,
        ];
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
