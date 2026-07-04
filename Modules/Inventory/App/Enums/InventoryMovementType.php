<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Enums;

enum InventoryMovementType: int
{
    case IN         = 1;
    case OUT        = 2;
    case TRANSFER   = 3;
    case ADJUSTMENT = 4;

    public function label(): string
    {
        return match($this) {
            self::IN         => 'In',
            self::OUT        => 'Out',
            self::TRANSFER   => 'Transfer',
            self::ADJUSTMENT => 'Adjustment',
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
