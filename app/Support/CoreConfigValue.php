<?php

declare(strict_types=1);

namespace App\Support;

use Modules\Core\App\Contracts\CoreConfigServiceInterface;

final class CoreConfigValue
{
    public static function string(string $key, ?string $default = null): ?string
    {
        $value = self::value($key);

        return is_string($value) ? $value : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::value($key);

        return is_bool($value) ? $value : $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::value($key);

        return is_int($value) ? $value : $default;
    }

    private static function value(string $key): string|bool|float|int|null
    {
        return app(CoreConfigServiceInterface::class)->getValue($key);
    }
}
