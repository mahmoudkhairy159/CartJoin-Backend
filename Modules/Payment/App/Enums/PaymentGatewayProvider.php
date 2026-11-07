<?php

declare(strict_types=1);

namespace Modules\Payment\App\Enums;

/**
 * Only providers with a registered "payment-gateway.{value}" driver binding
 * (see PaymentServiceProvider::registerServices()) may appear here. Stripe
 * and Tap were previously listed as selectable/persistable with no bound
 * driver, letting a tenant configure a payment method that crashes on first
 * use (BUG-009). Add a case only alongside its driver binding.
 */
enum PaymentGatewayProvider: string
{
    case COD = 'cod';
    case BANK_TRANSFER = 'bank_transfer';
    case PAYMOB = 'paymob';
    case SYSTEM_CREDIT = 'system_credit';

    /** @return list<string> Empty means no platform restriction. */
    public static function parseAllowlist(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        return array_map(static fn (string $provider): string => strtolower(trim($provider)), explode(',', $value));
    }

    public function label(): string
    {
        return match ($this) {
            self::COD => __('payment::app.gateway-provider.cod'),
            self::BANK_TRANSFER => __('payment::app.gateway-provider.bank-transfer'),
            self::PAYMOB => __('payment::app.gateway-provider.paymob'),
            self::SYSTEM_CREDIT => __('payment::app.gateway-provider.system-credit'),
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

    /**
     * Providers selectable by tenants when configuring gateways.
     * system_credit is excluded — it is never persisted as a payment_gateways row.
     *
     * @return array<int, string>
     */
    public static function selectableValues(): array
    {
        return array_values(array_filter(
            self::getValues(),
            fn (string $value) => $value !== self::SYSTEM_CREDIT->value,
        ));
    }
}
