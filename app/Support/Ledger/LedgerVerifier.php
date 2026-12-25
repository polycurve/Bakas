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
        $rows = DB::table('grade_ledger')->orderBy('sequence_no')->get();
        $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WHERE head_id = 1');

        $errors = [];
        $expectedSequence = 1;
        $previousHash = LedgerCrypto::ZERO_HASH;
        $lastHash = null;
        $eventsChecked = 0;

        foreach ($rows as $row) {
            $eventsChecked++;
            $sequence = (int) $row->sequence_no;

            if ($sequence !== $expectedSequence) {
                $errors[] = "Sequence gap: expected {$expectedSequence}, found {$sequence}.";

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

            try {
                $envelopeTimestamp = Carbon::parse((string) $row->recorded_at_utc, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
            } catch (Throwable) {
                $envelopeTimestamp = null;
            }

            if (($envelope['recorded_at_utc'] ?? null) !== $envelopeTimestamp) {
                $errors[] = "Event {$sequence}: envelope recorded_at_utc disagrees with the column.";
            }

            try {
                $computed = $this->crypto->entryHash((string) $row->key_version, $previousHash, $bytes);
            } catch (Throwable) {
                $errors[] = "Event {$sequence}: HMAC key version [{$row->key_version}] is not configured.";
                break;
            }

            if (! hash_equals($computed, (string) $row->entry_hash)) {
                $errors[] = "Event {$sequence}: entry_hash does not match the recomputed HMAC chain value.";
            }

            $previousHash = (string) $row->entry_hash;
            $lastHash = (string) $row->entry_hash;
            $expectedSequence++;
        }

        $headSequence = (int) ($head->last_sequence ?? 0);
        $headConsistent = $head !== null && $headSequence === $rows->count();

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
        $entries = DB::table('grade_entries')
            ->whereIn('entry_state', ['SUBMITTED', 'FINAL'])
            ->orderBy('grade_entry_id')
            ->get();

        $mismatches = [];
        $checked = 0;

        foreach ($entries as $entry) {
            $checked++;

            $event = DB::table('grade_ledger')
                ->where('aggregate_type', 'grade_entry')
                ->where('aggregate_id', $entry->grade_entry_id)
                ->whereIn('event_type', ['GRADE_SUBMITTED', 'GRADE_CHANGE_APPLIED'])
                ->orderByDesc('sequence_no')
                ->first();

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
                'percentage_raw' => $entry->percentage_raw !== null ? (string) $entry->percentage_raw : null,
                'percentage_normalized' => $entry->percentage_normalized !== null ? (string) $entry->percentage_normalized : null,
                'seait_grade' => $entry->seait_grade !== null ? (string) $entry->seait_grade : null,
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
        }

        return ['checked' => $checked, 'mismatches' => $mismatches];
    }

    /**
     * @return array{valid: bool, chain: array<string, mixed>, reconciliation: array{checked: int, mismatches: array<int, array{grade_entry_id: int, reason: string}>}}
     */
    public function report(): array
    {
        $chain = $this->verifyChain();
        $reconciliation = $this->reconcileCurrentGrades();

        return [
            'valid' => $chain['valid'] && $reconciliation['mismatches'] === [],
            'chain' => $chain,
            'reconciliation' => $reconciliation,
        ];
    }
}
