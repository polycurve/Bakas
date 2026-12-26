<?php

namespace App\Support\Ledger;

use InvalidArgumentException;

/**
 * Versioned HMAC-SHA-256 ledger hashing. Keys live outside SQL Server
 * (deployment secrets / local gitignored env files) and are never stored in
 * the ledger database. Historical events keep the key_version they were
 * written with; rotate by adding a new key version, never rewriting old rows.
 */
class LedgerCrypto
{
    public const DOMAIN_PREFIX = "BAKAS-LEDGER-V1\n";

    public const SCHEMA_VERSION = 'BAKAS-LEDGER-EVENT-V1';

    public const ZERO_HASH = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00";

    /**
     * Fail fast at resolution time when the active HMAC key is missing or
     * too weak to be a credible MAC key (at least 32 characters). Historical
     * key versions are validated when used via keyForVersion().
     */
    public function __construct()
    {
        $this->keyForVersion($this->activeKeyVersion());
    }

    public function activeKeyVersion(): string
    {
        return (string) config('bakas.ledger.active_key_version', 'v1');
    }

    public function keyForVersion(string $version): string
    {
        $keys = (array) config('bakas.ledger.keys', []);
        $key = $keys[$version] ?? null;

        if (! is_string($key) || strlen($key) < 32) {
            throw new InvalidArgumentException("Ledger HMAC key version [{$version}] must be configured with at least 32 characters.");
        }

        return $key;
    }

    /**
     * entry_hash = HMAC-SHA-256(K_v, UTF8("BAKAS-LEDGER-V1\n") || P || "\n" || B)
     */
    public function entryHash(string $keyVersion, string $previousHash32, string $canonicalBytes): string
    {
        $input = self::DOMAIN_PREFIX.$previousHash32."\n".$canonicalBytes;

        return hash_hmac('sha256', $input, $this->keyForVersion($keyVersion), true);
    }

    public function contentHash(string $canonicalBytes): string
    {
        return hash('sha256', $canonicalBytes, true);
    }
}
