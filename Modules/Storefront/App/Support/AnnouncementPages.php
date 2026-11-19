<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Support;

final class AnnouncementPages
{
    private const FLAGS = [
        'home' => 1,
        'shop' => 2,
        'product' => 4,
        'flash' => 8,
        'content' => 16,
        'cart' => 32,
        'checkout' => 64,
    ];

    public static function keys(): array
    {
        return array_keys(self::FLAGS);
    }

    public static function toMask(array $pages): int
    {
        $mask = 0;
        foreach ($pages as $page) {
            $mask |= self::FLAGS[$page];
        }

        return $mask;
    }

    public static function fromMask(int $mask): array
    {
        return array_keys(array_filter(self::FLAGS, static fn (int $flag) => ($mask & $flag) !== 0));
    }
}
