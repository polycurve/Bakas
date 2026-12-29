<?php

/**
 * Critical-module coverage gate (Production Strengthening S-2).
 *
 * Parses a PHPUnit clover report (coverage.xml) and fails when any critical
 * module (auth, ledger, slips, evidence, authorization) drops below its
 * line-coverage floor, or disappears from the report entirely.
 *
 * Floors sit at or below the measured actuals from CI run 52479893912
 * (main @ 3dcd523, Lines 93.31% overall) so the gate enforces regression,
 * not aspiration:
 *
 *   AuthSession 83.82% -> 80    PasskeyStepUp 94.74% -> 90
 *   RecoveryCodeMatcher 100% -> 95    SqlRowVersion 100% -> 95
 *   TotpService 100% -> 95    CanonicalJson 100% -> 95
 *   GradeSubmissionService 89.73% -> 85    LedgerCrypto 100% -> 95
 *   LedgerVerifier 85.44% -> 80    SlipService 91.32% -> 85
 *   EvidenceScanState 100% -> 95    EvidenceScanner 81.03% -> 75
 *   UserPolicy 100% -> 95    EnforceSessionPolicy 97.14% -> 90
 *   EnsureUserHasRole 100% -> 95    SecurityHeaders 100% -> 95
 *
 * Raise a floor only after the higher actual has been observed on CI;
 * never lower one to make a red run green without recording why.
 *
 * Usage:
 *   php scripts/coverage-gate.php [coverage.xml]   gate (exit 1 on breach)
 *   php scripts/coverage-gate.php --list           print the floor map as JSON
 */

declare(strict_types=1);

/** @var array<string, float> class => minimum line-coverage percent */
$floors = [
    'App\Support\Auth\AuthSession' => 80.0,
    'App\Support\Auth\PasskeyStepUp' => 90.0,
    'App\Support\Auth\RecoveryCodeMatcher' => 95.0,
    'App\Support\Auth\SqlRowVersion' => 95.0,
    'App\Support\Auth\TotpService' => 95.0,
    'App\Support\Ledger\CanonicalJson' => 95.0,
    'App\Support\Ledger\GradeSubmissionService' => 85.0,
    'App\Support\Ledger\LedgerCrypto' => 95.0,
    'App\Support\Ledger\LedgerVerifier' => 80.0,
    'App\Support\Slips\SlipService' => 85.0,
    'App\Support\Evidence\EvidenceScanState' => 95.0,
    'App\Support\Evidence\EvidenceScanner' => 75.0,
    'App\Policies\UserPolicy' => 95.0,
    'App\Http\Middleware\EnforceSessionPolicy' => 90.0,
    'App\Http\Middleware\EnsureUserHasRole' => 95.0,
    'App\Http\Middleware\SecurityHeaders' => 95.0,
];

$argument = $argv[1] ?? null;

if ($argument === '--list') {
    echo json_encode($floors, JSON_PRETTY_PRINT).PHP_EOL;
    exit(0);
}

$reportPath = $argument ?? 'coverage.xml';

if (! is_file($reportPath)) {
    fwrite(STDERR, "Coverage report not found: {$reportPath}\n");
    exit(1);
}

$xml = simplexml_load_file($reportPath);

if ($xml === false) {
    fwrite(STDERR, "Coverage report is not valid XML: {$reportPath}\n");
    exit(1);
}

/** @var array<string, float> class => line-coverage percent */
$actuals = [];

// PHPUnit's Clover writer nests namespaced <file> nodes inside <package>,
// while global-namespace files sit directly under <project>.
$classNodes = $xml->xpath('/coverage/project//file/class') ?: [];

foreach ($classNodes as $class) {
    $name = (string) $class['name'];
    $metrics = $class->metrics;
    $statements = (int) ($metrics['statements'] ?? 0);
    $covered = (int) ($metrics['coveredstatements'] ?? 0);

    if ($name !== '' && $statements > 0) {
        $actuals[$name] = round($covered / $statements * 100, 2);
    }
}

$failures = 0;

foreach ($floors as $class => $floor) {
    if (! array_key_exists($class, $actuals)) {
        echo "MISSING {$class} (floor {$floor}%)\n";
        $failures++;

        continue;
    }

    $actual = $actuals[$class];

    if ($actual < $floor) {
        echo "FAIL {$class} {$actual}% < floor {$floor}%\n";
        $failures++;
    } else {
        echo "PASS {$class} {$actual}% >= floor {$floor}%\n";
    }
}

if ($failures > 0) {
    echo "Coverage gate: {$failures} critical module(s) below floor or missing.\n";
    exit(1);
}

echo 'Coverage gate: all '.count($floors)." critical modules at or above floor.\n";
exit(0);
