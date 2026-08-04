<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Enums;

enum ReturnRefundMethod: int
{
    case ORIGINAL_PAYMENT = 1;
    case STORE_CREDIT = 2;
    case EXCHANGE = 3;

    public function label(): string
    {
        return match ($this) {
            self::ORIGINAL_PAYMENT => __('orderreturn::app.refund-method.original-payment'),
            self::STORE_CREDIT => __('orderreturn::app.refund-method.store-credit'),
            self::EXCHANGE => __('orderreturn::app.refund-method.exchange'),
        };
    }

    /**
     * The `method` string Refund's own `initiate()` expects.
     *
     * Store credit maps to Refund's `wallet` method, which today throws
     * FeatureUnavailableException — Wallet is unbuilt. That surfaces as a
     * clean 503 rather than a silent fallback to the customer's card.
     */
    public function refundMethodKey(): string
    {
        return match ($this) {
            self::ORIGINAL_PAYMENT => 'gateway',
            self::STORE_CREDIT => 'wallet',
            self::EXCHANGE => 'gateway',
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
        if (! is_numeric($value)) {
            return false;
        }

        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
