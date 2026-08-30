<?php

declare(strict_types=1);

namespace Modules\Settings\App\Support;

use Modules\Core\App\Enums\ConfigValueType;
use Modules\Core\App\Support\ConfigRegistry;

/**
 * Scoped accessor over `config('settings_registry')`.
 *
 * The GENERIC registry lookups (all/get/has/keys/rules/type) are Core's —
 * this class is a thin scope-aware facade over
 * Modules\Core\App\Support\ConfigRegistry, which Core's `core_config` registry
 * uses too. Only the rules that are genuinely this module's own live here:
 * the `tenant_writable` whitelist, `is_encrypted`, feature-flag defaults, and
 * the tenant-provisioning default map.
 *
 * Keeping registry lookups behind one class is what keeps the "unknown keys
 * are rejected" rule (REQ-032-001) in a single place — Form Requests,
 * Services, Repositories and Resources all ask here rather than each reaching
 * into config() with their own array fiddling.
 */
final class SettingsRegistry
{
    public const SCOPE_PLATFORM = 'platform';

    public const SCOPE_TENANT = 'tenant';

    public const SCOPE_FEATURE_FLAGS = 'feature_flags';

    /**
     * Config path of a scope, as ConfigRegistry addresses it.
     */
    public static function path(string $scope): string
    {
        return "settings_registry.{$scope}";
    }

    /**
     * Every definition in a scope, keyed by setting key.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(string $scope): array
    {
        return ConfigRegistry::all(self::path($scope));
    }

    /**
     * A single key's definition, or null when the key is not registered.
     *
     * @return array<string, mixed>|null
     */
    public static function get(string $scope, string $key): ?array
    {
        return ConfigRegistry::get(self::path($scope), $key);
    }

    public static function has(string $scope, string $key): bool
    {
        return ConfigRegistry::has(self::path($scope), $key);
    }

    /**
     * @return array<int, string>
     */
    public static function keys(string $scope): array
    {
        return ConfigRegistry::keys(self::path($scope));
    }

    /**
     * Laravel validation rules registered for a key. Empty when unregistered —
     * callers must check has() first and fail 422 on an unknown key rather
     * than treating "no rules" as "anything goes".
     *
     * @return array<int, string>
     */
    public static function rules(string $scope, string $key): array
    {
        return ConfigRegistry::rules(self::path($scope), $key);
    }

    public static function type(string $scope, string $key): ?ConfigValueType
    {
        return ConfigRegistry::type(self::path($scope), $key);
    }

    /**
     * Whether a platform key's value is stored encrypted at rest.
     *
     * The registry — not the database column — is the source of truth here.
     * Deriving it from the row would make the value accessor depend on the
     * attribute-fill ORDER of `is_encrypted` vs `value`, which is a subtle
     * and avoidable footgun; the column is kept in sync for DB-level clarity.
     */
    public static function isEncrypted(string $key): bool
    {
        return (bool) ConfigRegistry::attribute(self::path(self::SCOPE_PLATFORM), $key, 'is_encrypted', false);
    }

    /**
     * Tenant keys a Tenant Admin may write on the tenant-api surface
     * (REQ-032-002 — "whitelisted keys only"). Platform Admins are not limited
     * by this list.
     *
     * @return array<int, string>
     */
    public static function tenantWritableKeys(): array
    {
        return ConfigRegistry::keysWhere(self::path(self::SCOPE_TENANT), 'tenant_writable');
    }

    public static function isTenantWritable(string $key): bool
    {
        return (bool) ConfigRegistry::attribute(self::path(self::SCOPE_TENANT), $key, 'tenant_writable', false);
    }

    /**
     * The platform-default value a feature flag evaluates to when neither a
     * tenant override nor a platform-wide row exists.
     */
    public static function featureFlagDefault(string $key): bool
    {
        return (bool) ConfigRegistry::attribute(self::path(self::SCOPE_FEATURE_FLAGS), $key, 'default', false);
    }

    /**
     * Map of tenant_settings column => the platform_settings key holding its
     * provisioning default (REQ-032-003). Derived by convention: a platform
     * key named `default_<column>` seeds `<column>`.
     *
     * @return array<string, string>
     */
    public static function tenantProvisioningDefaults(): array
    {
        $map = [];

        foreach (self::keys(self::SCOPE_TENANT) as $tenantKey) {
            $platformKey = 'default_'.$tenantKey;

            if (self::has(self::SCOPE_PLATFORM, $platformKey)) {
                $map[$tenantKey] = $platformKey;
            }
        }

        return $map;
    }
}
