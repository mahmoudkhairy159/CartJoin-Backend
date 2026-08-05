<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Enums;

enum LoyaltyProgramStatus: int
{
    case DRAFT = 1;
    case SCHEDULED = 2;
    case ACTIVE = 3;
    case PAUSED = 4;
    case WINDING_DOWN = 5;
    case INACTIVE = 6;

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
}
