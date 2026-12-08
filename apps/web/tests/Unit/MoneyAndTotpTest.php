<?php

namespace Tests\Unit;

use App\Support\Money\Money;
use App\Support\Security\TotpAuthenticator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyAndTotpTest extends TestCase
{
    public function test_money_minor_unit_arithmetic_and_commission_conservation(): void
    {
        // PRD Section 14 example: USD 10.00 sale, USD 0.60 provider fee, 20% (2000 bps) commission on net eligible (940)
        $gross = new Money(1000, 'usd');
        $providerFee = new Money(60, 'USD');
        $netEligible = $gross->subtract($providerFee);

        $platformCommission = $netEligible->percentageOfBasisPoints(2000);
        $creatorEarnings = $netEligible->subtract($platformCommission);

        $this->assertSame('USD', $gross->currency);
        $this->assertSame(188, $platformCommission->amountMinor);
        $this->assertSame(752, $creatorEarnings->amountMinor);
        $this->assertSame(
            $gross->amountMinor,
            $providerFee->amountMinor + $platformCommission->amountMinor + $creatorEarnings->amountMinor
        );
        $this->assertSame('$7.52', $creatorEarnings->formatted());
    }

    public function test_money_rejects_mixed_currency_arithmetic(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $usd = new Money(500, 'USD');
        $eur = new Money(500, 'EUR');
        $usd->add($eur);
    }

    public function test_totp_authenticator_generates_and_verifies_rfc6238_codes(): void
    {
        $totp = new TotpAuthenticator();
        $secret = $totp->generateSecret();
        $fixedTime = 1_796_800_000;

        $code = $totp->codeAt($secret, $fixedTime);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue($totp->verifyCode($secret, $code, $fixedTime));
        $this->assertTrue($totp->verifyCode($secret, $code, $fixedTime + 25));
        $this->assertFalse($totp->verifyCode($secret, '000000', $fixedTime + 120));
        $this->assertCount(8, $totp->generateRecoveryCodes());
    }
}
