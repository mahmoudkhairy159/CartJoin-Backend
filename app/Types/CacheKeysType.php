<?php

declare(strict_types=1);

namespace App\Types;

class CacheKeysType
{
    // countries in all languages

    public static function getCountriesCacheKeys(): array
    {
        $supportedLocales = ['en', 'ar'];
        $cacheKeys = [];

        foreach ($supportedLocales as $locale) {
            $cacheKeys[$locale] = "COUNTRIES_CACHE_{$locale}";
        }

        return $cacheKeys;
    }
    // countries in all languages

    // FEATURED BRANDS in all languages

    const CITIES_CACHE = 'CITIES_CACHE';

    // Was mistakenly set to 'CITIES_CACHE': because both constants resolved to
    // the same string, CacheServiceProvider's keyed array collapsed the two
    // entries and the states closure silently replaced the cities one, so
    // resolving the cities cache returned states.
    const STATES_CACHE = 'STATES_CACHE';

    const CITIES_CACHE_PREFIX = 'CITIES_CACHE_';

    const STATES_CACHE_PREFIX = 'STATES_CACHE_';

    // Dashboard Cache Keys (10 minutes TTL, locale-based)
    const DASHBOARD_ADMIN_CACHE_PREFIX = 'DASHBOARD_ADMIN_CACHE_';

    const DASHBOARD_TENANT_CACHE_PREFIX = 'DASHBOARD_TENANT_CACHE_';

    /**
     * Get the cache key for states by country ID.
     */
    public static function citiesCacheKey(int $countryId): string
    {
        return self::CITIES_CACHE_PREFIX.$countryId;
    }

    public static function statesCacheKey(int $countryId): string
    {
        return self::STATES_CACHE_PREFIX.$countryId;
    }

    /**
     * Get the cache key for admin dashboard by locale.
     */
    public static function dashboardAdminCacheKey(string $locale): string
    {
        return self::DASHBOARD_ADMIN_CACHE_PREFIX.$locale;
    }

    /**
     * Get the cache key for tenant dashboard by locale and tenant ID.
     */
    public static function dashboardTenantCacheKey(string $locale, int $tenantId): string
    {
        return self::DASHBOARD_TENANT_CACHE_PREFIX.$locale.'_'.$tenantId;
    }

    // CMS Content Block Cache Keys (per tenant + key)
    const CMS_CONTENT_BLOCK_CACHE_PREFIX = 'CMS_CONTENT_BLOCK_';

    // CMS Navigation Menu Cache Keys (per tenant + location)
    const CMS_NAVIGATION_MENU_CACHE_PREFIX = 'CMS_NAVIGATION_MENU_';

    // CMS Published Pages Cache Keys (per tenant)
    const CMS_PUBLISHED_PAGES_CACHE_PREFIX = 'CMS_PUBLISHED_PAGES_';

    /**
     * Get the cache key for a content block of a tenant by machine key.
     */
    public static function cmsContentBlockCacheKey(int $tenantId, string $key): string
    {
        return self::CMS_CONTENT_BLOCK_CACHE_PREFIX.$tenantId.':'.$key;
    }

    /**
     * Get the cache key for all active content blocks of a tenant.
     */
    public static function cmsContentBlocksAllCacheKey(int $tenantId): string
    {
        return self::CMS_CONTENT_BLOCK_CACHE_PREFIX.$tenantId.':__all__';
    }

    /**
     * Get the cache key for a navigation menu of a tenant by location.
     */
    public static function cmsNavigationMenuCacheKey(int $tenantId, string $location): string
    {
        return self::CMS_NAVIGATION_MENU_CACHE_PREFIX.$tenantId.':'.$location;
    }

    /**
     * Get the cache key for all published pages of a tenant.
     */
    public static function cmsPublishedPagesCacheKey(int $tenantId): string
    {
        return self::CMS_PUBLISHED_PAGES_CACHE_PREFIX.$tenantId;
    }

    /**
     * Get the cache key for a single published page by tenant and slug.
     */
    public static function cmsPublishedPageSlugCacheKey(int $tenantId, string $slug): string
    {
        return self::CMS_PUBLISHED_PAGES_CACHE_PREFIX.$tenantId.':slug:'.$slug;
    }
}
