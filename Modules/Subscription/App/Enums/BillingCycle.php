<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

enum BillingCycle: int
{
    case MONTHLY = 1;
    case ANNUAL = 2;

    public function label(): string
    {
        return __('subscription::app.BillingCycle.'.strtolower($this->name));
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
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidValue(int|string $value): bool
    {
        return is_numeric($value) && in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
