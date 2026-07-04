<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Enums;

enum InventoryLocationType: int
{
    case WAREHOUSE = 1;
    case STORE     = 2;
    case VIRTUAL   = 3;

    public function label(): string
    {
        return match($this) {
            self::WAREHOUSE => 'Warehouse',
            self::STORE     => 'Store',
            self::VIRTUAL   => 'Virtual',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn($case) => $case->label(), self::cases());
    }
}
