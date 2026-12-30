<?php

namespace Tests\Feature\Panel;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

/** Against the published test numbers of RFC 6238 (SHA-1, last six digits). */
class TotpTest extends TestCase
{
    public function test_the_numbers_of_the_standard(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, Totp::code($secret, intdiv($time, 30)), (string) $time);
        }
    }

    public function test_a_code_works_for_a_short_time_and_once(): void
    {
        $secret = Totp::secret();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $now = 1_800_000_000;
        $step = intdiv($now, 30);
        $code = Totp::code($secret, $step);

        $this->assertSame($step, Totp::verify($secret, $code, null, $now));
        $this->assertSame($step, Totp::verify($secret, substr($code, 0, 3).' '.substr($code, 3), null, $now + 30), 'a slow phone clock');
        $this->assertNull(Totp::verify($secret, $code, null, $now + 90));
        $this->assertNull(Totp::verify($secret, $code, $step, $now), 'already used');
        $this->assertNull(Totp::verify($secret, '', null, $now));
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $now));
    }
}
