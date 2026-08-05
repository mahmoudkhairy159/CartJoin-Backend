<?php

declare(strict_types=1);

namespace Modules\Commission\App\Enums;

/**
 * Derived (not stored) — represents which column of commission_rules is set.
 * Specificity ranking drives the resolver's tie-breaking (higher = more specific).
 */
enum CommissionRuleScope: string
{
    case TENANT = 'tenant';
    case VENDOR = 'vendor';
    case CATEGORY = 'category';
    case PRODUCT = 'product';

    /**
     * Higher specificity wins on a priority tie.
     */
    public function specificity(): int
    {
        return match ($this) {
            self::TENANT => 1,
            self::VENDOR => 2,
            self::CATEGORY => 3,
            self::PRODUCT => 4,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::TENANT => __('commission::app.rule-scope.tenant'),
            self::VENDOR => __('commission::app.rule-scope.vendor'),
            self::CATEGORY => __('commission::app.rule-scope.category'),
            self::PRODUCT => __('commission::app.rule-scope.product'),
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
