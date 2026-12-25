<?php

namespace App\Support\Slips;

use App\Models\User;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Versioned term-level grade-slip snapshots (blueprint Stage 8 / §11.8):
 * - snapshot bytes are canonical JSON; snapshot_hash = sha256(bytes)
 * - signature = HMAC-SHA-256 with a slip-signing key (separate purpose from
 *   the ledger HMAC; versioned, kept outside SQL Server)
 * - verification token is 256-bit random and only its sha256 hash is stored
 * - issue/revoke go through usp_IssueGradeSlip / usp_RevokeGradeSlip in one
 *   transaction and append SLIP_ISSUED / SLIP_REVOKED ledger events
 */
class SlipService
{
    public const SNAPSHOT_SCHEMA = 'BAKAS-SLIP-SNAPSHOT-V1';

    public function __construct(private readonly LedgerCrypto $crypto) {}

    public function signingKeyVersion(): string
    {
        return (string) config('bakas.slips.active_key_version', 'v1');
    }

    public function signingKeyForVersion(string $version): string
    {
        $key = ((array) config('bakas.slips.keys', []))[$version] ?? null;

        if (! is_string($key) || $key === '') {
            throw ValidationException::withMessages(['slip' => 'The slip signing key is not configured.']);
        }

        return $key;
    }

    /**
     * @return array{slip_id: int, token: string, verify_url: string, pdf: string, snapshot: array<string, mixed>}
     */
    public function issue(User $registrar, int $studentId, int $termId): array
    {
        $student = DB::table('users')->where('user_id', $studentId)->first();

        if ($student === null || $student->role_code !== 'STUDENT') {
            throw ValidationException::withMessages(['student' => 'The target user is not a student.']);
        }

        $now = Carbon::now('UTC');
        $envelopeTimestamp = $now->format('Y-m-d\TH:i:s.u\Z');
        $dbTimestamp = $now->format('Y-m-d H:i:s.u');
        $keyVersion = $this->crypto->activeKeyVersion();
        $signingKeyVersion = $this->signingKeyVersion();
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token, true);

        try {
            $result = DB::transaction(function () use (
                $registrar, $student, $studentId, $termId, $envelopeTimestamp, $dbTimestamp,
                $keyVersion, $signingKeyVersion, $tokenHash
            ): array {
                // Reserve the next slip id inside the transaction (slips are never deleted).
                DB::select('SELECT COUNT(*) AS locked_rows FROM dbo.grade_slips WITH (TABLOCKX, HOLDLOCK)');

                $nextSlipId = ((int) DB::table('grade_slips')->max('grade_slip_id')) + 1;
                $versionNo = ((int) DB::table('grade_slips')
                    ->where('student_user_id', $studentId)
                    ->where('term_id', $termId)
                    ->max('version_no')) + 1;

                $snapshot = $this->buildSnapshot($student, $termId, $versionNo, $envelopeTimestamp);
                $bytes = CanonicalJson::encode($snapshot);
                $snapshotHash = hash('sha256', $bytes, true);
                $signature = hash_hmac('sha256', $bytes, $this->signingKeyForVersion($signingKeyVersion), true);

                $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WHERE head_id = 1');
                $sequence = ((int) ($head->last_sequence ?? 0)) + 1;
                $previousHash = is_string($head->last_hash ?? null) && strlen((string) $head->last_hash) === 32
                    ? (string) $head->last_hash
                    : LedgerCrypto::ZERO_HASH;

                $payload = [
                    'grade_slip_id' => $nextSlipId,
                    'student_user_id' => $studentId,
                    'term_id' => $termId,
                    'version_no' => $versionNo,
                    'snapshot_hash' => '0x'.bin2hex($snapshotHash),
                ];

                $envelope = [
                    'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                    'sequence_no' => $sequence,
                    'event_id' => (string) Str::uuid(),
                    'event_type' => 'SLIP_ISSUED',
                    'aggregate_type' => 'grade_slip',
                    'aggregate_id' => $nextSlipId,
                    'actor_user_id' => (int) $registrar->user_id,
                    'recorded_at_utc' => $envelopeTimestamp,
                    'key_version' => $keyVersion,
                    'payload' => $payload,
                ];

                $eventBytes = CanonicalJson::encode($envelope);
                $eventHash = $this->crypto->entryHash($keyVersion, $previousHash, $eventBytes);

                DB::select(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_IssueGradeSlip
                        @actor_user_id = ?, @student_user_id = ?, @term_id = ?, @version_no = ?,
                        @snapshot_bytes_hex = ?, @snapshot_hash_hex = ?, @signature_hex = ?, @signing_key_version = ?,
                        @verification_token_hash_hex = ?, @event_id = ?, @recorded_at_utc = ?,
                        @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?,
                        @expected_previous_sequence = ?, @grade_slip_id = @id OUTPUT;
                     SELECT @id AS grade_slip_id;',
                    [
                        $registrar->user_id,
                        $studentId,
                        $termId,
                        $versionNo,
                        '0x'.bin2hex($bytes),
                        '0x'.bin2hex($snapshotHash),
                        '0x'.bin2hex($signature),
                        $signingKeyVersion,
                        '0x'.bin2hex($tokenHash),
                        $envelope['event_id'],
                        $dbTimestamp,
                        '0x'.bin2hex($eventBytes),
                        '0x'.bin2hex($eventHash),
                        $keyVersion,
                        $sequence - 1,
                    ]
                );

                return ['slip_id' => $nextSlipId, 'snapshot' => $snapshot];
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'Ledger head changed concurrently')) {
                throw ValidationException::withMessages(['slip' => 'The ledger was updated concurrently. Please try again.']);
            }

            throw ValidationException::withMessages(['slip' => 'The grade slip could not be issued.']);
        }

        $verifyUrl = route('slips.verify.show', ['token' => $token]);
        $pdf = $this->renderPdf($result['snapshot'], $verifyUrl);

        return [
            'slip_id' => $result['slip_id'],
            'token' => $token,
            'verify_url' => $verifyUrl,
            'pdf' => $pdf,
            'snapshot' => $result['snapshot'],
        ];
    }

    public function revoke(User $registrar, int $slipId, string $reason): void
    {
        $row = DB::table('grade_slips')->where('grade_slip_id', $slipId)->first();

        if ($row === null) {
            throw ValidationException::withMessages(['slip' => 'The grade slip was not found.']);
        }

        $now = Carbon::now('UTC');
        $envelopeTimestamp = $now->format('Y-m-d\TH:i:s.u\Z');
        $dbTimestamp = $now->format('Y-m-d H:i:s.u');
        $keyVersion = $this->crypto->activeKeyVersion();

        try {
            DB::transaction(function () use ($registrar, $slipId, $reason, $envelopeTimestamp, $dbTimestamp, $keyVersion): void {
                $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WHERE head_id = 1');
                $sequence = ((int) ($head->last_sequence ?? 0)) + 1;
                $previousHash = is_string($head->last_hash ?? null) && strlen((string) $head->last_hash) === 32
                    ? (string) $head->last_hash
                    : LedgerCrypto::ZERO_HASH;

                $payload = [
                    'grade_slip_id' => $slipId,
                    'revocation_reason' => $reason,
                ];

                $envelope = [
                    'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                    'sequence_no' => $sequence,
                    'event_id' => (string) Str::uuid(),
                    'event_type' => 'SLIP_REVOKED',
                    'aggregate_type' => 'grade_slip',
                    'aggregate_id' => $slipId,
                    'actor_user_id' => (int) $registrar->user_id,
                    'recorded_at_utc' => $envelopeTimestamp,
                    'key_version' => $keyVersion,
                    'payload' => $payload,
                ];

                $eventBytes = CanonicalJson::encode($envelope);
                $eventHash = $this->crypto->entryHash($keyVersion, $previousHash, $eventBytes);

                DB::statement(
                    'EXEC dbo.usp_RevokeGradeSlip
                        @actor_user_id = ?, @grade_slip_id = ?, @revocation_reason = ?,
                        @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?, @entry_hash_hex = ?,
                        @key_version = ?, @expected_previous_sequence = ?',
                    [
                        $registrar->user_id,
                        $slipId,
                        $reason,
                        $envelope['event_id'],
                        $dbTimestamp,
                        '0x'.bin2hex($eventBytes),
                        '0x'.bin2hex($eventHash),
                        $keyVersion,
                        $sequence - 1,
                    ]
                );
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'Ledger head changed concurrently')) {
                throw ValidationException::withMessages(['slip' => 'The ledger was updated concurrently. Please try again.']);
            }

            if (str_contains($e->getMessage(), 'Only a currently valid slip')) {
                throw ValidationException::withMessages(['slip' => 'Only a currently valid slip can be revoked.']);
            }

            throw ValidationException::withMessages(['slip' => 'The grade slip could not be revoked.']);
        }
    }

    /**
     * Public verification: returns only the status (valid/superseded/revoked/
     * invalid) plus the verified snapshot internally for comparison; callers
     * must never disclose snapshot contents publicly.
     *
     * @return array{status: string, snapshot: array<string, mixed>|null, slip_id: int|null}
     */
    public function verify(string $token): array
    {
        $tokenHashHex = '0x'.bin2hex(hash('sha256', $token, true));

        $row = DB::selectOne(
            'SELECT grade_slip_id, snapshot_bytes, snapshot_hash, signature, signing_key_version, slip_status
             FROM dbo.grade_slips
             WHERE verification_token_hash = CONVERT(BINARY(32), ?, 1)',
            [$tokenHashHex]
        );

        if ($row === null) {
            return ['status' => 'invalid', 'snapshot' => null, 'slip_id' => null];
        }

        $bytes = (string) $row->snapshot_bytes;

        if (! hash_equals((string) $row->snapshot_hash, hash('sha256', $bytes, true))) {
            return ['status' => 'invalid', 'snapshot' => null, 'slip_id' => null];
        }

        try {
            $key = $this->signingKeyForVersion((string) $row->signing_key_version);
        } catch (ValidationException) {
            return ['status' => 'invalid', 'snapshot' => null, 'slip_id' => null];
        }

        if (! hash_equals(hash_hmac('sha256', $bytes, $key, true), (string) $row->signature)) {
            return ['status' => 'invalid', 'snapshot' => null, 'slip_id' => null];
        }

        $snapshot = json_decode($bytes, true);

        if (! is_array($snapshot)) {
            return ['status' => 'invalid', 'snapshot' => null, 'slip_id' => null];
        }

        return [
            'status' => strtolower((string) $row->slip_status),
            'snapshot' => $snapshot,
            'slip_id' => (int) $row->grade_slip_id,
        ];
    }

    /**
     * Compare printed values ("SUBJECT_CODE GRADE" per line) with the verified
     * snapshot; returns match/no-match only.
     */
    public function compare(string $token, string $printed): bool
    {
        $verified = $this->verify($token);

        if ($verified['status'] !== 'valid' || $verified['snapshot'] === null) {
            return false;
        }

        $grades = [];

        foreach (($verified['snapshot']['grades'] ?? []) as $grade) {
            $code = strtoupper((string) ($grade['subject_code'] ?? ''));
            $candidates = [];

            if (($grade['mark_type'] ?? '') === 'NUMERIC') {
                $candidates[] = (string) ($grade['seait_grade'] ?? '');
                $candidates[] = (string) ($grade['percentage_normalized'] ?? '');
            } else {
                $candidates[] = (string) ($grade['mark_type'] ?? '');
            }

            $grades[$code] = array_values(array_filter($candidates, static fn (string $value): bool => $value !== ''));
        }

        $pairs = 0;

        foreach (preg_split('/\r?\n/', $printed) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s+/', $line) ?: [];

            if (count($parts) < 2) {
                return false;
            }

            $code = strtoupper($parts[0]);
            $submitted = $parts[1];
            $pairs++;

            if (! isset($grades[$code])) {
                return false;
            }

            $matched = false;

            foreach ($grades[$code] as $candidate) {
                if (is_numeric($submitted) && is_numeric($candidate)) {
                    if (bccomp($submitted, $candidate, 4) === 0) {
                        $matched = true;
                        break;
                    }
                } elseif (strtoupper($submitted) === strtoupper($candidate)) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                return false;
            }
        }

        return $pairs > 0;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function renderPdf(array $snapshot, ?string $verifyUrl): string
    {
        $qrImg = '';

        if (is_string($verifyUrl) && $verifyUrl !== '') {
            // Dompdf's SVG adapter does not reliably render BaconQrCode's
            // inline SVG (verified visually 2026-12-25: QR missing from the
            // PDF). Rasterize the QR matrix to PNG with GD instead, which
            // Dompdf embeds as an image XObject.
            if (function_exists('imagecreatetruecolor')) {
                $qrImg = '<img src="data:image/png;base64,'.base64_encode($this->renderQrPng($verifyUrl)).'"'
                    .' alt="QR code linking to this slip\'s verification page" style="width:180px;height:180px;">';
            } else {
                $writer = new Writer(new ImageRenderer(new RendererStyle(180), new SvgImageBackEnd));
                $qrImg = $writer->writeString($verifyUrl);
            }
        }

        $bytes = CanonicalJson::encode($snapshot);
        $term = is_array($snapshot['term'] ?? null) ? $snapshot['term'] : [];

        $slipData = [
            'student_name' => (string) ($snapshot['student_name'] ?? ''),
            'student_number' => (string) ($snapshot['student_number'] ?? ''),
            'term_code' => (string) ($term['term_code'] ?? ''),
            'academic_year' => (string) ($term['academic_year'] ?? ''),
            'semester_name' => (string) ($term['semester_name'] ?? ''),
            'version_no' => (int) ($snapshot['version_no'] ?? 1),
            'issued_at_utc' => (string) ($snapshot['issued_at_utc'] ?? ''),
            'grades' => is_array($snapshot['grades'] ?? null) ? $snapshot['grades'] : [],
        ];

        return (string) Pdf::loadView('slips.pdf', [
            'slipData' => $slipData,
            'verifyUrl' => is_string($verifyUrl) && $verifyUrl !== ''
                ? $verifyUrl
                : 'Verification link was provided once at issuance.',
            'qrImg' => $qrImg,
            'snapshotHashShort' => substr(hash('sha256', $bytes), 0, 16),
        ])->output();
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Rasterize a QR code matrix to PNG bytes with GD (10 px per module,
     * 4-module quiet zone, error-correction level M).
     */
    private function renderQrPng(string $content): string
    {
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M())->getMatrix();
        $width = $matrix->getWidth();
        $height = $matrix->getHeight();
        $quietZone = 4;
        $scale = 10;
        $pixelWidth = ($width + ($quietZone * 2)) * $scale;
        $pixelHeight = ($height + ($quietZone * 2)) * $scale;

        $image = imagecreatetruecolor($pixelWidth, $pixelHeight);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, $pixelWidth, $pixelHeight, $white);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $left = ($x + $quietZone) * $scale;
                    $top = ($y + $quietZone) * $scale;
                    imagefilledrectangle($image, $left, $top, $left + $scale - 1, $top + $scale - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    private function buildSnapshot(object $student, int $termId, int $versionNo, string $issuedAtEnvelope): array
    {
        $term = DB::table('academic_terms')->where('term_id', $termId)->first();

        if ($term === null) {
            throw ValidationException::withMessages(['term' => 'The academic term was not found.']);
        }

        $rows = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('e.student_user_id', $student->user_id)
            ->where('s.term_id', $termId)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->orderBy('sub.subject_code')
            ->get([
                'sub.subject_code',
                'sub.subject_title',
                'sub.units',
                's.section_code',
                'ge.mark_type',
                'ge.percentage_normalized',
                'ge.seait_grade',
            ]);

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages([
                'slip' => 'No submitted or released grades exist for this student and term.',
            ]);
        }

        $grades = [];

        foreach ($rows as $row) {
            $grades[] = [
                'subject_code' => (string) $row->subject_code,
                'subject_title' => (string) $row->subject_title,
                'units' => (string) $row->units,
                'section_code' => (string) $row->section_code,
                'mark_type' => (string) $row->mark_type,
                'percentage_normalized' => $row->percentage_normalized !== null ? (string) $row->percentage_normalized : null,
                'seait_grade' => $row->seait_grade !== null ? (string) $row->seait_grade : null,
            ];
        }

        return [
            'schema_version' => self::SNAPSHOT_SCHEMA,
            'student_user_id' => (int) $student->user_id,
            'student_name' => (string) $student->display_name,
            'student_number' => $student->student_number !== null ? (string) $student->student_number : null,
            'term' => [
                'term_id' => (int) $term->term_id,
                'term_code' => (string) $term->term_code,
                'academic_year' => (string) $term->academic_year,
                'semester_name' => (string) $term->semester_name,
            ],
            'version_no' => $versionNo,
            'issued_at_utc' => $issuedAtEnvelope,
            'grades' => $grades,
        ];
    }
}
