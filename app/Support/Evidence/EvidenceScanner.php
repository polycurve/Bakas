<?php

namespace App\Support\Evidence;

/**
 * Malware scanning for uploaded evidence files.
 *
 * Controlled by config('bakas.evidence.scan_command'): a command template in
 * which `{file}` is replaced with the shell-escaped path of the uploaded
 * file. The wrapper contract is:
 *
 *   exit 0  -> clean
 *   exit 2  -> infected
 *   anything else (spawn failure, timeout, missing {file} placeholder)
 *           -> unavailable
 *
 * When no command is configured the scanner is disabled and uploads proceed
 * with the allowlist/size/hash protections only (previous behaviour).
 * When a command IS configured, callers must fail closed on 'infected' and
 * 'unavailable'. See docs/implementation/MALWARE_SCANNING.md, e.g. Windows
 * Defender: MpCmdRun.exe -Scan -ScanType 3 -File {file} -DisableRemediation
 * (verified: clean file exits 0, EICAR test file exits 2).
 */
class EvidenceScanner
{
    public const CLEAN = 'clean';

    public const INFECTED = 'infected';

    public const UNAVAILABLE = 'unavailable';

    public const DISABLED = 'disabled';

    public function isConfigured(): bool
    {
        $command = config('bakas.evidence.scan_command');

        return is_string($command) && trim($command) !== '';
    }

    public function scan(string $path): string
    {
        if (! $this->isConfigured()) {
            return self::DISABLED;
        }

        if (! is_file($path) || ! is_readable($path)) {
            return self::UNAVAILABLE;
        }

        $template = (string) config('bakas.evidence.scan_command');

        if (! str_contains($template, '{file}')) {
            return self::UNAVAILABLE;
        }

        // MpCmdRun silently *skips* forward-slash paths on Windows and exits
        // 0 (verified 2026-12-25) — normalize separators before handing the
        // path to any external scanner.
        $scannerPath = DIRECTORY_SEPARATOR === '\\' ? str_replace('/', '\\', $path) : $path;
        $command = str_replace('{file}', escapeshellarg($scannerPath), $template);
        $timeoutSeconds = max(1, (int) config('bakas.evidence.scan_timeout_seconds', 60));

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            return self::UNAVAILABLE;
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $deadline = microtime(true) + $timeoutSeconds;
        $timedOut = false;
        $output = '';

        while (true) {
            $status = proc_get_status($process);

            if (! $status['running']) {
                break;
            }

            if (microtime(true) >= $deadline) {
                $timedOut = true;
                proc_terminate($process);
                break;
            }

            $chunk = fread($pipes[1], 8192);
            if ($chunk !== false && $chunk !== '') {
                $output .= $chunk;
                if (strlen($output) > 65536) {
                    $output = substr($output, -65536);
                }
            }
            fread($pipes[2], 8192);
            usleep(100_000);
        }

        // Drain any trailing output.
        while (! feof($pipes[1])) {
            $chunk = fread($pipes[1], 8192);
            if ($chunk === false) {
                break;
            }
            $output .= $chunk;
        }
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        if ($timedOut) {
            return self::UNAVAILABLE;
        }

        // Safety net: MpCmdRun reports "was skipped" (exit 0) when it does
        // not actually scan the file. Never let a skip pass as clean.
        if ($exitCode === 0 && str_contains($output, 'was skipped')) {
            return self::UNAVAILABLE;
        }

        return match ($exitCode) {
            0 => self::CLEAN,
            2 => self::INFECTED,
            default => self::UNAVAILABLE,
        };
    }
}
