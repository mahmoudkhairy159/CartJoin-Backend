<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Enums;

enum ShipmentStatus: int
{
    case PENDING = 1;
    case PICKED = 2;
    case PACKED = 3;
    case DISPATCHED = 4;
    case IN_TRANSIT = 5;
    case DELIVERED = 6;
    case RETURNED = 7;

    public function manualNext(): array
    {
        return match ($this) {
            self::PENDING => [self::PICKED],
            self::PICKED => [self::PACKED],
            default => [],
        };
    }

    public function isPhysical(): bool
    {
        return in_array($this, [self::DISPATCHED, self::IN_TRANSIT, self::DELIVERED, self::RETURNED], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::DELIVERED, self::RETURNED], true);
    }

    /** A carrier may omit intermediate scans, but a terminal outcome is final. */
    public function canAdvanceTo(self $next): bool
    {
        return match ($this) {
            self::PENDING => $next !== self::PENDING,
            self::PICKED => $next !== self::PENDING && $next !== self::PICKED,
            self::PACKED => $next->isPhysical(),
            self::DISPATCHED => in_array($next, [self::IN_TRANSIT, self::DELIVERED, self::RETURNED], true),
            self::IN_TRANSIT => $next->isTerminal(),
            default => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('shipping::app.enums.shipment_status.pending'),
            self::PICKED => __('shipping::app.enums.shipment_status.picked'),
            self::PACKED => __('shipping::app.enums.shipment_status.packed'),
            self::DISPATCHED => __('shipping::app.enums.shipment_status.dispatched'),
            self::IN_TRANSIT => __('shipping::app.enums.shipment_status.in_transit'),
            self::DELIVERED => __('shipping::app.enums.shipment_status.delivered'),
            self::RETURNED => __('shipping::app.enums.shipment_status.returned'),
        };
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
