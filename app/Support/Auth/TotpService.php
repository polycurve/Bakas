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
     * Verify a 6-digit TOTP code and return the matched 30-second time step
     * (used for replay protection), or null when the code does not match.
     */
    public function verifyAndGetStep(string $secret, string $code): ?int
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $currentStep = intdiv((int) $this->google2fa->getTimestamp(), 30);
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
