<?php

declare(strict_types=1);

namespace Modules\Settings\App\Support;

final class ReleaseGateRegistry
{
    /** A release can coordinate several code-registered server checks. */
    private const GATES = [
        FlashSaleRelease::KEY => ['flash-sales.buyer', 'tenant.flash-sales.publish'],
        'storefront.catalog-quick-filters' => ['storefront.catalog-quick-filters'],
    ];

    public static function keys(): array
    {
        return array_keys(self::GATES);
    }

    public static function gates(string $key): array
    {
        return self::GATES[$key] ?? [];
    }

    public static function releaseFor(string $gate): ?string
    {
        foreach (self::GATES as $release => $gates) {
            if (in_array($gate, $gates, true)) {
                return $release;
            }
        }

        return null;
    }
}
