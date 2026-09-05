<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Enums;

enum LoyaltyReservationStatus: int
{
    case ACTIVE = 1;
    case CONSUMED = 2;
    case RELEASED = 3;
    case EXPIRED = 4;

    /**
     * A cart-level reservation that was divided into per-order child
     * reservations at checkout (multi-vendor checkout: one authorisation,
     * N vendor orders). Terminal for the parent — its points now live on
     * the children, which are ordinary ACTIVE reservations. The account's
     * `reserved_points` and every lot's `reserved_points` are untouched by
     * the split, because the children sum exactly to the parent.
     */
    case SPLIT = 5;

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function fromKey(int|string $key): self
    {
        if (is_int($key) || ctype_digit((string) $key)) {
            return self::from((int) $key);
        }
        $name = strtoupper(str_replace(['-', ' '], '_', $key));
        foreach (self::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }
        throw new \ValueError("Invalid enum key [{$key}].");
    }

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return str($this->name)->replace('_', ' ')->title()->toString();
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::CONSUMED, self::RELEASED, self::EXPIRED, self::SPLIT], true);
    }
}
