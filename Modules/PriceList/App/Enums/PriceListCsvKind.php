<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Enums;

enum PriceListCsvKind: int
{
    case IMPORT = 1;
    case EXPORT = 2;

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
        return in_array((string) $value, array_map('strval', self::getValues()), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return __('pricelist::csv.kinds.'.strtolower($this->name));
    }

    public function permission(): string
    {
        return $this === self::IMPORT ? 'price_lists.manage_items' : 'price_lists.show';
    }
}
