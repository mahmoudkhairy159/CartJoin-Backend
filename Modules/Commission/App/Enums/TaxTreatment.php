<?php

declare(strict_types=1);

namespace Modules\Commission\App\Enums;

/**
 * The base policy switch for commission base tax treatment.
 */
enum TaxTreatment: string
{
    case EXCLUSIVE = 'exclusive';
    case INCLUSIVE = 'inclusive';
    case INHERIT = 'inherit';

    public function label(): string
    {
        return match ($this) {
            self::EXCLUSIVE => __('commission::app.tax-treatment.exclusive'),
            self::INCLUSIVE => __('commission::app.tax-treatment.inclusive'),
            self::INHERIT => __('commission::app.tax-treatment.inherit'),
        };
    }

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
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        return in_array((string) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
