<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Enums;

enum InventoryMovementType: int
{
    case IN = 1;
    case OUT = 2;
    case TRANSFER = 3;
    case ADJUSTMENT = 4;
    case RETURN = 5;
    case TRANSFER_IN = 6;
    case TRANSFER_OUT = 7;
    case ADJUSTMENT_IN = 8;
    case ADJUSTMENT_OUT = 9;

    public function label(): string
    {
        return match ($this) {
            self::IN => 'In',
            self::OUT => 'Out',
            self::TRANSFER => 'Transfer',
            self::ADJUSTMENT => 'Adjustment',
            self::RETURN => 'Return',
            self::TRANSFER_IN => 'Transfer In',
            self::TRANSFER_OUT => 'Transfer Out',
            self::ADJUSTMENT_IN => 'Adjustment In',
            self::ADJUSTMENT_OUT => 'Adjustment Out',
        };
    }

    /**
     * Whether this movement increases (+) on_hand at its target location.
     */
    public function increasesStock(): bool
    {
        return in_array($this, [
            self::IN,
            self::RETURN,
            self::TRANSFER_IN,
            self::ADJUSTMENT_IN,
        ], true);
    }

    /**
     * Stable "direction" used to record a signed quantity in the audit log.
     * Positive for stock-in movements, negative for stock-out movements,
     * and the raw value otherwise (adjustments already carry a signed delta).
     */
    public function sign(int $quantity): int
    {
        return $this->increasesStock() ? abs($quantity) : -$quantity;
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
