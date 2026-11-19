<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Enums;

enum FlashSaleAllocationStatus: int
{
    case HELD = 1;
    case COD_ACCEPTED = 2;
    case CAPTURED = 3;
    case RELEASED = 4;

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
        return array_column(self::cases(), 'name', 'value');
    }

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::HELD => 'Held',
            self::COD_ACCEPTED => 'COD accepted',
            self::CAPTURED => 'Captured',
            self::RELEASED => 'Released',
        };
    }
}
