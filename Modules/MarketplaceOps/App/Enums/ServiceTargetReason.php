<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Enums;

enum ServiceTargetReason: int
{
    case MONITORED = 1;
    case NO_POLICY = 2;
    case NO_ACCEPTANCE = 3;
    case CLOCK_DISABLED = 4;
    case NO_CONFIRMATION_EVIDENCE = 5;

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
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return __('marketplaceops::app.enums.ServiceTargetReason.'.strtolower($this->name));
    }
}
