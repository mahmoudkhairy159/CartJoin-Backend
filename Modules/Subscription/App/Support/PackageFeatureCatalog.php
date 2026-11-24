<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Support;

final class PackageFeatureCatalog
{
    public const VERSION = 2;

    public const STOREFRONT_QUICK_FILTERS = 'tenant.storefront.catalog-quick-filters';

    private const AUDIENCES = [
        'tenant.catalog.import' => 'tenant',
        'tenant.catalog.export' => 'tenant',
        'tenant.reviews.respond' => 'tenant',
        'tenant.questions.answer' => 'tenant',
        'tenant.coupons.create' => 'tenant',
        'tenant.flash-sales.create' => 'tenant',
        'tenant.webhooks.create' => 'tenant',
        self::STOREFRONT_QUICK_FILTERS => 'tenant',
        'vendor.reviews.respond' => 'vendor',
        'vendor.questions.answer' => 'vendor',
        'customer.wishlist.add' => 'customer',
        'customer.stock-watch.subscribe' => 'customer',
        'customer.reviews.create' => 'customer',
        'customer.reviews.vote' => 'customer',
        'customer.questions.ask' => 'customer',
    ];

    // This compatibility list is fixed for plan rows published before the editor.
    private const LEGACY_KEYS = [
        'tenant.catalog.import',
        'tenant.reviews.respond',
        'vendor.reviews.respond',
        'customer.wishlist.add',
        'customer.stock-watch.subscribe',
    ];

    // Existing contracts allowed these actions before package controls covered them.
    private const VERSION_TWO_COMPATIBILITY = [
        'tenant.catalog.export',
        'tenant.questions.answer',
        'tenant.coupons.create',
        'tenant.flash-sales.create',
        'tenant.webhooks.create',
        'vendor.questions.answer',
        'customer.reviews.create',
        'customer.reviews.vote',
        'customer.questions.ask',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::AUDIENCES);
    }

    public static function audience(string $key): ?string
    {
        return self::AUDIENCES[$key] ?? null;
    }

    /**
     * @param  list<string>|null  $keys
     * @return list<array{key: string, audience: string, label: string, description: string}>
     */
    public static function definitions(?array $keys = null): array
    {
        $audiences = $keys === null ? self::AUDIENCES : array_intersect_key(self::AUDIENCES, array_flip($keys));
        $definitions = [];
        foreach ($audiences as $key => $audience) {
            $definitions[] = [
                'key' => $key,
                'audience' => $audience,
                'label' => __("subscription::features.$key.label"),
                'description' => __("subscription::features.$key.description"),
            ];
        }

        return $definitions;
    }

    /** @return list<string> */
    public static function legacyKeys(bool $marketplace): array
    {
        return self::effectivePlanKeys(self::LEGACY_KEYS, 1, $marketplace);
    }

    /** @param list<string> $keys
     * @return list<string>
     */
    public static function effectivePlanKeys(array $keys, int $version, bool $marketplace): array
    {
        if ($version < 2) {
            $keys = array_values(array_unique([...$keys, ...self::VERSION_TWO_COMPATIBILITY]));
        }

        return $marketplace ? $keys : self::withoutVendorKeys($keys);
    }

    /** @param list<string> $keys
     * @return list<string>
     */
    public static function withoutVendorKeys(array $keys): array
    {
        return array_values(array_filter($keys, static fn (string $key): bool => (self::AUDIENCES[$key] ?? null) !== 'vendor'));
    }
}
