<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Enums;

enum InventoryAdjustmentStatus: int
{
    case PENDING = 1;
    case APPLIED = 2;

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::APPLIED => 'Applied',
        };
    }

    public function isPending(): bool
    {
        return $this === self::PENDING;
    }

    public function isApplied(): bool
    {
        return $this === self::APPLIED;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
