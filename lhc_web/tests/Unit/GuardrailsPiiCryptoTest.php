<?php

namespace Tests\Unit;

use LiveHelperChat\Validators\Guardrails\PII;
use Tests\TestCase;

/**
 * PII::detectPii() reports wallet addresses under the CRYPTO entity.
 */
class GuardrailsPiiCryptoTest extends TestCase
{
    private function crypto($text)
    {
        $result = PII::detectPii($text, ['entities' => [PII::CRYPTO]]);
        return $result['mapping'][PII::CRYPTO] ?? [];
    }

    public function test_bitcoin_address_is_detected()
    {
        $this->assertSame(['1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2'], $this->crypto('send to 1BvBMSEYstWetqTFn5Au4m4GFg7xJaNVN2 please'));
    }

    public function test_nano_addresses_are_detected()
    {
        $nano = 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3';
        $xrb = 'xrb_1111111111111111111111111111111111111111111111111111hifc8npp';
        $this->assertSame([$nano], $this->crypto('my XNO address is ' . $nano . '.'));
        $this->assertSame([$xrb], $this->crypto('legacy prefix: ' . $xrb));
    }

    public function test_text_that_is_not_a_nano_address_is_ignored()
    {
        // too short, and a character (l) outside Nano's base32 alphabet
        $this->assertSame([], $this->crypto('nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr'));
        $this->assertSame([], $this->crypto('nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohl'));
    }
}
