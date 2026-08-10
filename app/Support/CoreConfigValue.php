<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

final class CoreConfigValue
{
    /** @var array<string, string|null> */
    private static array $cache = [];

    public static function string(string $key, ?string $default = null): ?string
    {
        $value = self::raw($key);

        return $value !== null ? $value : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::raw($key);
        if ($value === null) {
            return $default;
        }

        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::raw($key);
        if ($value === null) {
            return $default;
        }

        return (int) $value;
    }

    private static function raw(string $key): ?string
    {
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        try {
            // Deliberately hybrid T?: a null tenant row is the platform default.
            $value = DB::table('core_configs')->where('key', $key)->value('value');
            self::$cache[$key] = $value !== null ? (string) $value : null;

            return self::$cache[$key];
        } catch (Throwable) {
            // Database may not be available yet (migrations/early boot).
            self::$cache[$key] = null;

            return null;
        }
    }
}
