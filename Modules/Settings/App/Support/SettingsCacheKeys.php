<?php

declare(strict_types=1);

namespace Modules\Settings\App\Support;

/**
 * Cache key vocabulary for the settings layer (REQ-032-006).
 *
 * Keys follow the shape documented in documentation/modules/settings.md:
 * `settings:{scope}:{tenant_id?}:{key}`. Invalidation is a synchronous
 * Cache::forget() on write, before the response returns — no TTL-only expiry
 * for correctness-critical settings, and no cache tags in v1 (spec 032
 * research.md; multi-instance invalidation races are explicitly deferred).
 */
final class SettingsCacheKeys
{
    /**
     * Long TTL as a safety net only. Correctness comes from explicit
     * invalidation on every write, not from expiry.
     */
    public const TTL_SECONDS = 86400;

    public static function platform(string $key): string
    {
        return "settings:platform:{$key}";
    }

    public static function platformAll(): string
    {
        return 'settings:platform:all';
    }

    public static function tenant(int $tenantId): string
    {
        return "settings:tenant:{$tenantId}";
    }

    public static function featureFlag(string $key, ?int $tenantId = null): string
    {
        return 'settings:flag:'.($tenantId ?? 'platform').":{$key}";
    }
}
