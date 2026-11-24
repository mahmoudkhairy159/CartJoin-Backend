<?php

declare(strict_types=1);

namespace Modules\Cms\App\Support;

final class CmsPageSlug
{
    public const RULE = 'regex:/^[\p{L}\p{N}][\p{L}\p{N}\p{M}_-]*$/uD';

    public static function valid(string $slug): bool
    {
        return mb_strlen($slug) <= 255 && preg_match(substr(self::RULE, 6), $slug) === 1;
    }

    public static function normalize(string $slug): string
    {
        $slug = class_exists(\Normalizer::class) ? (\Normalizer::normalize($slug) ?: $slug) : $slug;

        return mb_convert_case($slug, MB_CASE_FOLD, 'UTF-8');
    }

    public static function key(string $slug): string
    {
        return hash('sha256', self::normalize($slug));
    }

    public static function fromTitle(string $title): string
    {
        $slug = preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '-', self::normalize($title)) ?? '';
        $slug = preg_replace('/^[^\p{L}\p{N}]+/u', '', $slug) ?? '';

        return rtrim(mb_substr($slug, 0, 200), '-') ?: 'page';
    }

    public static function path(string $slug, ?string $locale = null): string
    {
        return '/page/'.rawurlencode($slug).(in_array($locale, ['en', 'ar'], true) ? '?lang='.$locale : '');
    }

    public static function localizedPaths(array $translations): array
    {
        $paths = [];
        foreach ($translations as $locale => $translation) {
            $slug = $translation['slug'] ?? null;
            if (in_array($locale, ['en', 'ar'], true) && is_string($slug) && self::valid($slug)) {
                $paths[$locale] = self::path($slug, $locale);
            }
        }

        return $paths;
    }
}
