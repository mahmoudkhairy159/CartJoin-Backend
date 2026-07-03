<?php

declare(strict_types=1);

namespace Modules\Pricing\App\DTOs;

use InvalidArgumentException;

/**
 * Decimal-safe money value object. All arithmetic uses bcmath at scale 2 to
 * avoid the float contamination that the Pricing module exists to prevent
 * (research.md R1). Amounts are stored/returned as strings.
 */
final readonly class Money
{
    public function __construct(
        public string $amount,
        public string $currency,
    ) {
        if (! preg_match('/^-?\d+(\.\d+)?$/', $amount)) {
            throw new InvalidArgumentException("Invalid money amount: {$amount}");
        }
    }

    public static function zero(string $currency): self
    {
        return new self('0.00', $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(bcadd($this->amount, $other->amount, 2), $this->currency);
    }

    public function sub(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(bcsub($this->amount, $other->amount, 2), $this->currency);
    }

    /**
     * Multiply by a numeric factor (e.g. tax rate, quantity).
     * Default scale 2; pass a higher scale for intermediate tax math.
     */
    public function mul(string $factor, int $scale = 2): self
    {
        return new self(bcmul($this->amount, $factor, $scale), $this->currency);
    }

    /**
     * Divide by a numeric factor (e.g. (1 + rate) for inclusive-tax back-solve).
     */
    public function div(string $divisor, int $scale = 2): self
    {
        if (bccomp($divisor, '0', $scale) === 0) {
            throw new InvalidArgumentException('Money division by zero.');
        }

        return new self(bcdiv($this->amount, $divisor, $scale), $this->currency);
    }

    public function cmp(self $other): int
    {
        $this->assertSameCurrency($other);

        return bccomp($this->amount, $other->amount, 2);
    }

    public function isNegative(): bool
    {
        return bccomp($this->amount, '0', 2) < 0;
    }

    public function isZero(): bool
    {
        return bccomp($this->amount, '0', 2) === 0;
    }

    /**
     * Return a copy whose amount is floored at 0.00 (negative clamp).
     */
    public function clampToZero(): self
    {
        return $this->isNegative() ? new self('0.00', $this->currency) : $this;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Currency mismatch: {$this->currency} vs {$other->currency}"
            );
        }
    }
}
