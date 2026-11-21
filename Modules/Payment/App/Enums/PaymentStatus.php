<?php

declare(strict_types=1);

namespace Modules\Payment\App\Enums;

enum PaymentStatus: string
{
    case PENDING = 'pending';
    case AWAITING_CONFIRMATION = 'awaiting_confirmation';
    case PENDING_APPROVAL = 'pending_approval';
    case PAID = 'paid';
    case FAILED = 'failed';
    case REFUNDED = 'refunded';
    case PARTIAL_REFUND = 'partial_refund';
    case EXPIRED = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('payment::app.payment-status.pending'),
            self::AWAITING_CONFIRMATION => __('payment::app.payment-status.awaiting-confirmation'),
            self::PENDING_APPROVAL => __('payment::app.payment-status.pending-approval'),
            self::PAID => __('payment::app.payment-status.paid'),
            self::FAILED => __('payment::app.payment-status.failed'),
            self::REFUNDED => __('payment::app.payment-status.refunded'),
            self::PARTIAL_REFUND => __('payment::app.payment-status.partial-refund'),
            self::EXPIRED => __('payment::app.payment-status.expired'),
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
