<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Production Strengthening S-2: scripts/coverage-gate.php enforces per-module
 * line-coverage floors (at or below CI actuals) over the clover report.
 * The gate's floor map is read via `--list` so this test pins behavior
 * (pass at floor, fail below floor, fail on a missing class) without
 * duplicating the map.
 */
class CoverageGateTest extends TestCase
{
    private string $script;

    protected function setUp(): void
    {
        parent::setUp();

        $this->script = base_path('scripts/coverage-gate.php');
        $this->assertFileExists($this->script);
    }

    /**
     * @return array<string, float>
     */
    private function floors(): array
    {
        [$output, $code] = $this->runGate(['--list']);
        $this->assertSame(0, $code, $output);
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
        $this->assertNotEmpty($decoded);

        return $decoded;
    }

    /**
     * @param  array<string, float>  $floors
     * @param  array<string, int>  $coveredOverride  class => covered statements (of 100)
     * @param  list<string>  $omit  classes to leave out of the fixture
     */
    private function fixture(array $floors, array $coveredOverride = [], array $omit = []): string
    {
        $packages = '';
        foreach ($floors as $class => $floor) {
            if (in_array($class, $omit, true)) {
                continue;
            }
            $covered = $coveredOverride[$class] ?? (int) $floor;
            $namespace = substr($class, 0, (int) strrpos($class, '\\'));
            $packages .= '<package name="'.$namespace.'">'
                .'<file name="/app/'.str_replace('\\', '/', $class).'.php">'
                .'<class name="'.$class.'" namespace="'.$namespace.'"><metrics elements="100" coveredelements="'.$covered.'" statements="100" coveredstatements="'.$covered.'"/></class>'
                .'<metrics elements="100" coveredelements="'.$covered.'" statements="100" coveredstatements="'.$covered.'"/>'
                .'</file></package>';
        }

        $path = tempnam(sys_get_temp_dir(), 'bakas-coverage-').'.xml';
        file_put_contents($path, '<?xml version="1.0" encoding="UTF-8"?><coverage><project>'.$packages.'</project></coverage>');

        return $path;
    }

    /**
     * @param  list<string>  $args
     * @return array{0: string, 1: int}
     */
    private function runGate(array $args): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open([PHP_BINARY, $this->script, ...$args], $descriptors, $pipes);
        $this->assertIsResource($process);

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return [$stdout.$stderr, $code];
    }

    public function test_gate_passes_when_every_critical_module_meets_its_floor(): void
    {
        $floors = $this->floors();
        $fixture = $this->fixture($floors);
        try {
            [$output, $code] = $this->runGate([$fixture]);
            $this->assertSame(0, $code, $output);
            $this->assertStringContainsString('PASS', $output);
        } finally {
            @unlink($fixture);
        }
    }

    public function test_gate_fails_when_a_critical_module_drops_below_its_floor(): void
    {
        $floors = $this->floors();
        $first = array_key_first($floors);
        $fixture = $this->fixture($floors, [$first => max(0, (int) $floors[$first] - 5)]);
        try {
            [$output, $code] = $this->runGate([$fixture]);
            $this->assertSame(1, $code, $output);
            $this->assertStringContainsString($first, $output);
            $this->assertStringContainsString('FAIL', $output);
        } finally {
            @unlink($fixture);
        }
    }

    public function test_gate_fails_when_a_critical_module_is_missing_from_the_report(): void
    {
        $floors = $this->floors();
        $first = array_key_first($floors);
        $fixture = $this->fixture($floors, [], [$first]);
        try {
            [$output, $code] = $this->runGate([$fixture]);
            $this->assertSame(1, $code, $output);
            $this->assertStringContainsString($first, $output);
            $this->assertStringContainsString('MISSING', $output);
        } finally {
            @unlink($fixture);
        }
    }
}
