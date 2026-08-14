<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Enums;

use ValueError;

enum Gender: int
{
    case MALE = 1;
    case FEMALE = 2;


    /**
     * Get all enum values as an array.
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    /**
     * Check if a value is a valid Gender value.
     */
    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid Gender name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get a human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::MALE => 'Male',
            self::FEMALE => 'Female',
        };
    }

    /**
     * The pre-DATA-002 string value stored in the database-native enum
     * column / accepted by FormRequest validation. Kept for migration
     * backfill and any remaining string consumers.
     */
    public function toLegacy(): string
    {
        return match ($this) {
            self::MALE => 'male',
            self::FEMALE => 'female',
        };
    }

    public static function fromLegacy(string $value): self
    {
        return match ($value) {
            'male' => self::MALE,
            'female' => self::FEMALE,
            default => throw new ValueError("Invalid gender: {$value}"),
        };
    }
}
