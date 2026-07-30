<?php

declare(strict_types=1);

namespace Modules\Settings\App\Support;

use Modules\Settings\App\Enums\SettingType;

/**
 * Read-only accessor over `config('settings_registry')`.
 *
 * Centralising registry lookups here keeps the "unknown keys are rejected"
 * rule (REQ-032-001) in ONE place — Form Requests, Services, Repositories and
 * Resources all ask this class rather than each reaching into config() with
 * their own array fiddling and drifting apart.
 */
final class SettingsRegistry
{
    public const SCOPE_PLATFORM = 'platform';

    public const SCOPE_TENANT = 'tenant';

    public const SCOPE_FEATURE_FLAGS = 'feature_flags';

    /**
     * Every definition in a scope, keyed by setting key.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(string $scope): array
    {
        return config("settings_registry.{$scope}", []);
    }

    /**
     * A single key's definition, or null when the key is not registered.
     *
     * @return array<string, mixed>|null
     */
    public static function get(string $scope, string $key): ?array
    {
        return config("settings_registry.{$scope}.{$key}");
    }

    public static function has(string $scope, string $key): bool
    {
        return self::get($scope, $key) !== null;
    }

    /**
     * @return array<int, string>
     */
    public static function keys(string $scope): array
    {
        return array_keys(self::all($scope));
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
        return self::get($scope, $key)['validation'] ?? [];
    }

    public static function type(string $scope, string $key): ?SettingType
    {
        $type = self::get($scope, $key)['type'] ?? null;

        return $type === null ? null : SettingType::tryFrom($type);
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
        return (bool) (self::get(self::SCOPE_PLATFORM, $key)['is_encrypted'] ?? false);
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
        return array_keys(array_filter(
            self::all(self::SCOPE_TENANT),
            static fn (array $definition): bool => (bool) ($definition['tenant_writable'] ?? false)
        ));
    }

    public static function isTenantWritable(string $key): bool
    {
        return (bool) (self::get(self::SCOPE_TENANT, $key)['tenant_writable'] ?? false);
    }

    /**
     * The platform-default value a feature flag evaluates to when neither a
     * tenant override nor a platform-wide row exists.
     */
    public static function featureFlagDefault(string $key): bool
    {
        return (bool) (self::get(self::SCOPE_FEATURE_FLAGS, $key)['default'] ?? false);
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
