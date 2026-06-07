<?php

namespace Modules\Tenant\App\Enums;

enum PaymentTermsEnum: int
{
    case MONTHLY = 1;

    case QUARTERLY = 2;
    case HALF_YEARLY = 3;
    case YEARLY = 4;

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
     * Check if a value is a valid PaymentTermsEnum value.
     */
    public static function isValidValue(string $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid PaymentTermsEnum name.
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
            self::MONTHLY => 'Monthly',
            self::QUARTERLY => 'Quarterly',
            self::HALF_YEARLY => 'Half-Yearly',
            self::YEARLY => 'Yearly',
        };
    }

    /**
     * Get all available types (values).
     */
    public static function getAvailableTypes(): array
    {
        return self::getValues();
    }
}
