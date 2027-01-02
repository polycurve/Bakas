<?php

namespace App\Support\Auth;

use PragmaRX\Google2FA\Google2FA;

class TotpService
{
    public function __construct(private readonly Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * Build the otpauth:// provisioning URI used by authenticator apps and
     * QR codes. Explicit parameters document the shared defaults (SHA-1,
     * 6 digits, 30 seconds) so every app interprets the secret the same way.
     */
    public function provisioningUri(string $secret, string $accountName, ?string $issuer = null): string
    {
        $issuer = $issuer ?? (string) config('app.name', 'BAKAS');
        $label = rawurlencode($issuer.':'.$accountName);

        return "otpauth://totp/{$label}?secret={$secret}"
            .'&issuer='.rawurlencode($issuer)
            .'&algorithm=SHA1&digits=6&period=30';
    }

    /**
     * Strip whitespace from a user-entered TOTP code so formatted codes such
     * as "123 456" are handled consistently across validation and verification.
     */
    public static function normalizeCode(?string $code): string
    {
        if ($code === null) {
            return '';
        }

        return preg_replace('/\s+/', '', $code) ?? '';
    }

    /**
     * Verify a 6-digit TOTP code and return the matched 30-second time step
     * (used for replay protection), or null when the code does not match.
     */
    public function verifyAndGetStep(string $secret, string $code): ?int
    {
        $code = self::normalizeCode($code);

        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        // Google2FA::getTimestamp() already returns the 30-second time slice
        // (int) (time() / keyRegeneration), not seconds since the epoch.
        $currentStep = (int) $this->google2fa->getTimestamp();
        $window = (int) config('bakas.auth.totp_window', 1);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $step = $currentStep + $offset;

            if (hash_equals((string) $this->google2fa->oathTotp($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }
}
