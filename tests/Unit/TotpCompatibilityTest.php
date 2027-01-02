<?php

namespace Tests\Unit;

use App\Support\Auth\TotpService;
use Tests\TestCase;

/**
 * Regression guard for the 2026-12-25 enrollment bug: TotpService divided
 * Google2FA::getTimestamp() (already a 30-second time slice) by 30 again, so
 * the application verified codes for 15-minute slices that no standard
 * authenticator app could ever produce. These tests verify against an
 * independent RFC 6238 implementation.
 */
class TotpCompatibilityTest extends TestCase
{
    private function rfc6238(string $secret, int $step): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';

        foreach (str_split(strtoupper($secret)) as $char) {
            $bits .= str_pad(decbin((int) strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
        }

        $key = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $key .= chr(bindec(substr($bits, $i, 8)));
        }

        $binary = pack('N*', 0).pack('N*', $step);
        $hash = hash_hmac('sha1', $binary, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = (unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1000000;

        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }

    private function currentStep(): int
    {
        return intdiv(time(), 30);
    }

    public function test_accepts_standard_rfc6238_code_for_current_step(): void
    {
        $service = app(TotpService::class);
        $secret = 'AOA25G7DMF2FGPCXIWAVUV63Z3HE7SDH';
        $step = $this->currentStep();

        $code = $this->rfc6238($secret, $step);

        $this->assertSame($step, $service->verifyAndGetStep($secret, $code));
    }

    public function test_accepts_previous_step_code_within_window(): void
    {
        $service = app(TotpService::class);
        $secret = 'JBSWY3DPEHPK3PXP';
        $step = $this->currentStep();

        $previousCode = $this->rfc6238($secret, $step - 1);

        $this->assertSame($step - 1, $service->verifyAndGetStep($secret, $previousCode));
    }

    public function test_normalizes_whitespace_in_totp_codes(): void
    {
        $service = app(TotpService::class);
        $secret = 'JBSWY3DPEHPK3PXP';
        $step = $this->currentStep();
        $code = $this->rfc6238($secret, $step);
        $spaced = substr($code, 0, 3).' '.substr($code, 3, 3);
        $chunked = '  '.substr($code, 0, 2).'  '.substr($code, 2, 2)."\t".substr($code, 4, 2)." \n ";

        $this->assertSame($code, TotpService::normalizeCode($spaced));
        $this->assertSame($code, TotpService::normalizeCode($chunked));
        $this->assertSame($step, $service->verifyAndGetStep($secret, $spaced));
        $this->assertSame($step, $service->verifyAndGetStep($secret, $chunked));
        $this->assertNull($service->verifyAndGetStep($secret, '12 345'));
        $this->assertNull($service->verifyAndGetStep($secret, '123 abc'));
    }

    public function test_rejects_codes_outside_the_window(): void
    {
        $service = app(TotpService::class);
        $secret = 'JBSWY3DPEHPK3PXP';
        $step = $this->currentStep();

        $this->assertNull($service->verifyAndGetStep($secret, $this->rfc6238($secret, $step - 5)));
        $this->assertNull($service->verifyAndGetStep($secret, $this->rfc6238($secret, $step + 5)));
        $this->assertNull($service->verifyAndGetStep($secret, 'abcdef'));
    }

    public function test_provisioning_uri_carries_standard_parameters(): void
    {
        $service = app(TotpService::class);

        $uri = $service->provisioningUri('ABCDEFGHIJKLMNOP', 'registrar@bakas.test');

        $this->assertStringStartsWith('otpauth://totp/BAKAS%3Aregistrar%40bakas.test?', $uri);
        $this->assertStringContainsString('secret=ABCDEFGHIJKLMNOP', $uri);
        $this->assertStringContainsString('issuer=BAKAS', $uri);
        $this->assertStringContainsString('algorithm=SHA1', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
