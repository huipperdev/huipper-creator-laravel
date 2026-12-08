<?php

namespace App\Support\Money;

use InvalidArgumentException;

final readonly class Money
{
    public string $currency;

    public function __construct(
        public int $amountMinor,
        string $currency,
    ) {
        $normalized = strtoupper(trim($currency));
        if (strlen($normalized) !== 3 || ! ctype_alpha($normalized)) {
            throw new InvalidArgumentException("Invalid ISO-4217 currency code [{$currency}].");
        }
        $this->currency = $normalized;
    }

    public static function zero(string $currency = 'USD'): self
    {
        return new self(0, $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor + $other->amountMinor, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor - $other->amountMinor, $this->currency);
    }

    /**
     * Exact basis-point percentage calculation (e.g. 2000 bps = 20.00%) using half-up integer rounding.
     */
    public function percentageOfBasisPoints(int $basisPoints): self
    {
        if ($basisPoints < 0 || $basisPoints > 10_000) {
            throw new InvalidArgumentException('Basis points must be between 0 and 10000.');
        }

        $computed = intdiv(($this->amountMinor * $basisPoints) + 5_000, 10_000);

        return new self($computed, $this->currency);
    }

    public function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Mixed-currency arithmetic rejected: [{$this->currency}] vs [{$other->currency}]."
            );
        }
    }

    public function formatted(): string
    {
        $sign = $this->amountMinor < 0 ? '-' : '';
        $abs = abs($this->amountMinor);
        $major = intdiv($abs, 100);
        $minor = $abs % 100;
        $symbol = match ($this->currency) {
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            default => $this->currency.' ',
        };

        return sprintf('%s%s%d.%02d', $sign, $symbol, $major, $minor);
    }

    /**
     * @return array{amount_minor: int, currency: string, formatted: string}
     */
    public function toArray(): array
    {
        return [
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'formatted' => $this->formatted(),
        ];
    }
}
