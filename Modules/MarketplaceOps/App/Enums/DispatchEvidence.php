<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Enums;

enum DispatchEvidence: int
{
    case AWAITING = 1;
    case RECORDED = 2;
    case TIME_UNKNOWN = 3;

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
        return __('marketplaceops::app.enums.DispatchEvidence.'.strtolower($this->name));
    }
}
