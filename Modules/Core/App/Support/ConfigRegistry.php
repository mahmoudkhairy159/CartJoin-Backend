<?php

declare(strict_types=1);

namespace Modules\Core\App\Support;

use Modules\Core\App\Enums\ConfigValueType;

/**
 * Read-only accessor over a typed key/value configuration registry.
 *
 * A "registry" here is a config array whose entries all share the shape
 * `['key', 'type', 'value', 'validation', 'section', 'display_name', ...]`.
 * The platform has two of them and they are addressed by their config path:
 *
 *   - `core_config`               (Modules/Core/config/core_config.php)
 *   - `settings_registry.platform`, `.tenant`, `.feature_flags`
 *     (Modules/Settings/config/settings_registry.php)
 *
 * Centralising the lookups here keeps the "unknown keys are rejected" rule in
 * ONE place. Previously Core's repository, Core's Form Request, and Settings'
 * SettingsRegistry each reached into config() with their own array fiddling —
 * three implementations of the same three lines, free to drift apart (and they
 * had: only one of them rejected an unregistered key).
 *
 * Module-specific rules (Settings' `tenant_writable` whitelist, `is_encrypted`,
 * feature-flag defaults) stay in Modules\Settings\App\Support\SettingsRegistry,
 * which delegates the generic lookups to this class.
 */
final class ConfigRegistry
{
    /**
     * Every definition in a registry, keyed by setting key.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(string $registry): array
    {
        $definitions = config($registry, []);

        return is_array($definitions) ? $definitions : [];
    }

    /**
     * A single key's definition, or null when the key is not registered.
     *
     * @return array<string, mixed>|null
     */
    public static function get(string $registry, string $key): ?array
    {
        $definition = config("{$registry}.{$key}");

        return is_array($definition) ? $definition : null;
    }

    public static function has(string $registry, string $key): bool
    {
        return self::get($registry, $key) !== null;
    }

    /**
     * @return array<int, string>
     */
    public static function keys(string $registry): array
    {
        return array_keys(self::all($registry));
    }

    /**
     * Laravel validation rules registered for a key. Empty when unregistered —
     * callers must check has() first and fail 422 on an unknown key rather
     * than treating "no rules" as "anything goes".
     *
     * @return array<int, string>
     */
    public static function rules(string $registry, string $key): array
    {
        $rules = self::get($registry, $key)['validation'] ?? [];

        return is_array($rules) ? $rules : [];
    }

    public static function type(string $registry, string $key): ?ConfigValueType
    {
        $type = self::get($registry, $key)['type'] ?? null;

        return is_string($type) ? ConfigValueType::tryFrom($type) : null;
    }

    /**
     * One attribute of a key's definition (`section`, `display_name`, a
     * module-specific flag, ...), with a fallback for absent keys.
     */
    public static function attribute(string $registry, string $key, string $attribute, mixed $default = null): mixed
    {
        return self::get($registry, $key)[$attribute] ?? $default;
    }

    /**
     * Keys whose definition has `$attribute` set to a truthy value — the
     * generic form of Settings' `tenant_writable` whitelist.
     *
     * @return array<int, string>
     */
    public static function keysWhere(string $registry, string $attribute): array
    {
        return array_keys(array_filter(
            self::all($registry),
            static fn (array $definition): bool => (bool) ($definition[$attribute] ?? false)
        ));
    }
}
