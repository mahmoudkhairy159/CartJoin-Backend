<?php

declare(strict_types=1);

namespace Modules\Product\App\Support;

final class ProductSlug
{
    public static function valid(string $slug): bool
    {
        return $slug !== '' && $slug !== '.' && $slug !== '..' && mb_strlen($slug) <= 255
            && preg_match('~[/?#\\\\\x00-\x20\x7f]~u', $slug) === 0;
    }

    public static function key(string $slug): string
    {
        if (class_exists(\Normalizer::class)) {
            $slug = \Normalizer::normalize($slug) ?: $slug;
        }

        return hash('sha256', mb_convert_case($slug, MB_CASE_FOLD, 'UTF-8'));
    }
}
