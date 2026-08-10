<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Enums;

enum LoyaltyOutstandingPointsDisposition: int
{
    case REDEEM_DURING_WIND_DOWN = 1;
    case EXPIRE_AT_PUBLISHED_DEADLINE = 2;
    case MIGRATE_TO_REPLACEMENT_PROGRAM = 3;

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

        return self::fromName(strtoupper(str_replace(['-', ' '], '_', $key)));
    }

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return str($this->name)->replace('_', ' ')->title()->toString();
    }

    private static function fromName(string $name): self
    {
        foreach (self::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        throw new \ValueError("Invalid enum key [{$name}].");
    }
}
