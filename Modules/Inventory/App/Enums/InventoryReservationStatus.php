<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Enums;

enum InventoryReservationStatus: int
{
    case ACTIVE = 1;
    case RELEASED = 2;
    case CONFIRMED = 3;

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::RELEASED => 'Released',
            self::CONFIRMED => 'Confirmed',
        };
    }

    public function isActive(): bool
    {
        return $this === self::ACTIVE;
    }

    public function isReleased(): bool
    {
        return $this === self::RELEASED;
    }

    public function isConfirmed(): bool
    {
        return $this === self::CONFIRMED;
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
