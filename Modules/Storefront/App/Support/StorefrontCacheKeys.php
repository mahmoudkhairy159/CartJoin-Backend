<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Support;

/**
 * Cache key builders for composed storefront responses (spec 073-storefront,
 * REQ-073-006).
 *
 * Every key is namespaced per tenant so the vendor-suspension listener can
 * flush one tenant's pages without touching any other tenant's cache
 * (Constitution Principle I — flushing tenant A never affects tenant B).
 */
final class StorefrontCacheKeys
{
    public const TAG = 'storefront';

    public const TTL_SECONDS = 600;

    /**
     * The per-tenant prefix every key shares, used by the flush listener.
     */
    public static function tenantPrefix(int $tenantId): string
    {
        return self::TAG.':'.$tenantId;
    }

    /**
     * Where the list of keys cached for a tenant lives.
     *
     * The flush is exact rather than tag- or store-wide: composed pages
     * record themselves here as they are written, and flushForTenant()
     * forgets precisely those keys on any cache store.
     */
    public static function registry(int $tenantId): string
    {
        return self::tenantPrefix($tenantId).':keys';
    }

    public static function home(int $tenantId, string $locale, int $currencyId): string
    {
        return self::tenantPrefix($tenantId).':'.$locale.':'.$currencyId.':home';
    }

    public static function product(int $tenantId, string $locale, int $currencyId, string $slug): string
    {
        return self::tenantPrefix($tenantId).':'.$locale.':'.$currencyId.':product:'.$slug;
    }

    public static function listing(int $tenantId, string $locale, int $currencyId, string $filterHash): string
    {
        return self::tenantPrefix($tenantId).':'.$locale.':'.$currencyId.':listing:'.$filterHash;
    }

    /**
     * A short, stable hash of the filter array, so identical filter sets share
     * a cache entry regardless of key order.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function filterHash(array $filters): string
    {
        ksort($filters);

        return md5(serialize($filters));
    }
}
