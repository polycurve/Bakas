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
    </style>
</head>
<body>
    <h1>BAKAS Grade Slip</h1>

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

    <h2>Verification</h2>

    <p>Verify online: <code>{{ $verifyUrl }}</code></p>

    {!! $qrImg !!}

    <p class="footer">Version {{ $slipData['version_no'] }} · Issued {{ $slipData['issued_at_utc'] }} UTC · Snapshot {{ $snapshotHashShort }}</p>
</body>
</html>
