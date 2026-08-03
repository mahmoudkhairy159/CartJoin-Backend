<?php

declare(strict_types=1);

namespace Modules\Payment\App\Enums;

enum PaymentIntentStatus: string
{
    case PENDING = 'pending';
    case REQUIRES_ACTION = 'requires_action';
    case PROCESSING = 'processing';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('payment::app.payment-intent-status.pending'),
            self::REQUIRES_ACTION => __('payment::app.payment-intent-status.requires-action'),
            self::PROCESSING => __('payment::app.payment-intent-status.processing'),
            self::SUCCEEDED => __('payment::app.payment-intent-status.succeeded'),
            self::FAILED => __('payment::app.payment-intent-status.failed'),
            self::CANCELLED => __('payment::app.payment-intent-status.cancelled'),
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
