<?php

declare(strict_types=1);

namespace Modules\Order\App\Enums;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case PROCESSING = 'processing';
    case SHIPPED = 'shipped';
    case DELIVERED = 'delivered';
    case CANCELLED = 'cancelled';
    case REFUND_REQUESTED = 'refund_requested';
    case REFUNDED = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('order::app.order-status.pending'),
            self::CONFIRMED => __('order::app.order-status.confirmed'),
            self::PROCESSING => __('order::app.order-status.processing'),
            self::SHIPPED => __('order::app.order-status.shipped'),
            self::DELIVERED => __('order::app.order-status.delivered'),
            self::CANCELLED => __('order::app.order-status.cancelled'),
            self::REFUND_REQUESTED => __('order::app.order-status.refund-requested'),
            self::REFUNDED => __('order::app.order-status.refunded'),
        };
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
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        return in_array((string) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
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
