<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>BAKAS Grade Slip</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11pt; color: #1a1a1a; margin: 0; padding: 0; }
        h1 { font-size: 16pt; margin: 0 0 12pt 0; }
        h2 { font-size: 12pt; margin: 16pt 0 6pt 0; }
        p { margin: 0 0 6pt 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 8pt; }
        th, td { border: 1px solid #999999; padding: 4pt 6pt; font-size: 9pt; text-align: left; }
        th { background-color: #eeeeee; font-weight: bold; }
        .meta td { border: none; padding: 1pt 0; font-size: 11pt; }
        .footer { margin-top: 16pt; font-size: 8pt; color: #666666; border-top: 1px solid #cccccc; padding-top: 6pt; }
        code { font-family: DejaVu Sans Mono, monospace; font-size: 8pt; word-break: break-all; }
        .watermark { position: absolute; top: 150pt; left: 0; width: 100%; text-align: center; font-size: 36pt; font-weight: bold; color: #1F6B4C; opacity: 0.12; }
        .status-banner { border: 2pt solid #1F6B4C; background-color: #EEF5F0; padding: 8pt 10pt; margin: 0 0 12pt 0; font-size: 12pt; font-weight: bold; color: #123B2A; }
        .status-banner .slip-number { font-size: 10pt; font-weight: normal; }
        .completeness { border: 1px solid #999999; background-color: #f7f7f7; padding: 8pt 10pt; margin-top: 12pt; }
    </style>
</head>
<body>
    <div class="watermark" aria-hidden="true">{{ $watermarkText ?? 'VALID' }}</div>

    <h1>BAKAS Grade Slip</h1>

    <p class="status-banner" data-slip-status-banner>
        {{ $slipStatus ?? 'VALID' }}
        <span class="slip-number">Slip number: {{ $slipNumberLabel ?? 'SLIP #pending' }}</span>
    </p>

    <table class="meta">
        <tr>
            <td><strong>Student:</strong> {{ $slipData['student_name'] }}</td>
        </tr>
        <tr>
            <td><strong>Student number:</strong> {{ $slipData['student_number'] }}</td>
        </tr>
        <tr>
            <td>{{ $slipData['term_code'] }} — {{ $slipData['semester_name'] }} — {{ $slipData['academic_year'] }}</td>
        </tr>
    </table>

    <h2>Grades</h2>

    <table>
        <thead>
            <tr>
                <th>Subject code</th>
                <th>Subject title</th>
                <th>Units</th>
                <th>Mark type</th>
                <th>Normalized %</th>
                <th>SEAIT grade</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($slipData['grades'] as $grade)
                <tr>
                    <td>{{ $grade['subject_code'] }}</td>
                    <td>{{ $grade['subject_title'] }}</td>
                    <td>{{ $grade['units'] }}</td>
                    <td>{{ \App\Support\Ui\StatusCatalog::label('mark_type', $grade['mark_type']) }}</td>
                    <td>{{ ($grade['mark_type'] === 'NUMERIC') ? ($grade['percentage_normalized'] ?? '—') : '—' }}</td>
                    <td>{{ ($grade['mark_type'] === 'NUMERIC') ? ($grade['seait_grade'] ?? '—') : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="completeness" data-slip-completeness>
        <h2>Completeness</h2>
        <p>This slip is complete for its term: it lists {{ $subjectCountLabel ?? count($slipData['grades']).' subjects' }} for {{ $termLabel ?? ($slipData['term_code'].' - '.$slipData['semester_name'].' - '.$slipData['academic_year']) }}.</p>
        <p>Slip number: {{ $slipNumberLabel ?? 'SLIP #pending' }} &middot; Status: {{ $slipStatus ?? 'VALID' }}</p>
        <p>Verify online: <code>{{ $verifyUrl }}</code></p>
    </div>

    <h2>Verification</h2>

    <p>Verify online: <code>{{ $verifyUrl }}</code></p>

    {!! $qrImg !!}

    <p class="footer">Slip number: {{ $slipNumberLabel ?? 'SLIP #pending' }} &middot; Status: {{ $slipStatus ?? 'VALID' }} &middot; Version {{ $slipData['version_no'] }} &middot; Issued {{ \App\Support\Ui\HumanDate::format($slipData['issued_at_utc']) }} (Philippine Time, UTC+8) &middot; Snapshot {{ $snapshotHashShort }}</p>
</body>
</html>
