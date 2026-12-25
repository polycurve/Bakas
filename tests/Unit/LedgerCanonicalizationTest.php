<?php

namespace Tests\Unit;

use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use InvalidArgumentException;
use Tests\TestCase;

class LedgerCanonicalizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)]]);
    }

    public function test_canonical_json_sorts_keys_recursively_and_emits_no_whitespace(): void
    {
        $encoded = CanonicalJson::encode(['b' => 1, 'a' => ['z' => 'x', 'y' => [2, 1]]]);

        $this->assertSame('{"a":{"y":[2,1],"z":"x"},"b":1}', $encoded);
        $this->assertStringNotContainsString(' ', $encoded);
    }

    public function test_canonical_json_normalizes_strings_to_unicode_nfc(): void
    {
        $decomposed = "Caf\u{0065}\u{0301}";
        $composed = "Caf\u{00E9}";

        $this->assertSame(
            CanonicalJson::encode(['name' => $composed]),
            CanonicalJson::encode(['name' => $decomposed])
        );
        $this->assertStringContainsString($composed, CanonicalJson::encode(['name' => $decomposed]));
    }

    public function test_canonical_json_keeps_list_order(): void
    {
        $this->assertSame('[3,2,1]', CanonicalJson::encode([3, 2, 1]));
    }

    public function test_entry_hash_is_deterministic_32_bytes_and_depends_on_all_inputs(): void
    {
        $crypto = new LedgerCrypto;
        $bytes = CanonicalJson::encode(['event_type' => 'GRADE_SUBMITTED', 'sequence_no' => 1]);

        $hash = $crypto->entryHash('v1', LedgerCrypto::ZERO_HASH, $bytes);

        $this->assertSame(32, strlen($hash));
        $this->assertSame($hash, $crypto->entryHash('v1', LedgerCrypto::ZERO_HASH, $bytes));
        $this->assertNotSame($hash, $crypto->entryHash('v1', str_repeat("\x01", 32), $bytes));
        $this->assertNotSame($hash, $crypto->entryHash('v1', LedgerCrypto::ZERO_HASH, $bytes.' '));

        $expected = hash_hmac('sha256', "BAKAS-LEDGER-V1\n".LedgerCrypto::ZERO_HASH."\n".$bytes, str_repeat('ab', 32), true);
        $this->assertSame($expected, $hash);
    }

    public function test_content_hash_is_sha256_of_canonical_bytes(): void
    {
        $crypto = new LedgerCrypto;
        $payload = CanonicalJson::encode(['seait_grade' => '1.9']);

        $this->assertSame(hash('sha256', $payload, true), $crypto->contentHash($payload));
    }

    public function test_unknown_key_version_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new LedgerCrypto)->keyForVersion('v9');
    }
}
