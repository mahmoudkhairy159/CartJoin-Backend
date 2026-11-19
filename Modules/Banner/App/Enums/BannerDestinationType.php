<?php

declare(strict_types=1);

namespace Modules\Banner\App\Enums;

enum BannerDestinationType: int
{
    case PRODUCT = 1;
    case CATEGORY = 2;
    case PAGE = 3;
    case FLASH_SALE = 4;

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return __('banner::app.banners.destinations.'.$this->key());
    }

    public static function fromKey(?string $key): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->key() === $key) {
                return $case;
            }
        }

        return null;
    }

    public static function keys(): array
    {
        return array_map(static fn (self $case): string => $case->key(), self::cases());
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
        return in_array((string) $value, array_map('strval', self::getValues()), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
