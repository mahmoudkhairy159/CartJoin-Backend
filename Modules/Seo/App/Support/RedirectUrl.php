<?php

declare(strict_types=1);

namespace Modules\Seo\App\Support;

final class RedirectUrl
{
    public const MAX_LENGTH = 255;

    /** Normalize one root-relative storefront URL. Return null for unsafe input. */
    public static function relative(string $value, bool $allowFragment = false): ?string
    {
        $value = trim($value);
        if (! str_starts_with($value, '/') || str_starts_with($value, '//')
            || preg_match('~[\x00-\x20\x7f\\\\]|%(?![0-9a-f]{2})~i', $value) === 1) {
            return null;
        }

        [$url, $fragment] = array_pad(explode('#', $value, 2), 2, null);
        if ($fragment !== null && ! $allowFragment) {
            return null;
        }
        [$path, $query] = array_pad(explode('?', $url, 2), 2, null);
        $segments = [];
        foreach (explode('/', trim($path, '/')) as $segment) {
            $decoded = rawurldecode($segment);
            if ($decoded === '.' || $decoded === '..' || ! mb_check_encoding($decoded, 'UTF-8')
                || preg_match('~[\x00-\x1f\x7f/\\\\]~', $decoded) === 1) {
                return null;
            }
            if (class_exists(\Normalizer::class)) {
                $decoded = \Normalizer::normalize($decoded) ?: $decoded;
            }
            $segments[] = rawurlencode($decoded);
        }

        return '/'.implode('/', $segments)
            .($query === null || $query === '' ? '' : '?'.self::query($query))
            .($fragment === null || $fragment === '' ? '' : '#'.rawurlencode(rawurldecode($fragment)));
    }

    public static function pathname(string $path): string
    {
        return substr($path, 0, strcspn($path, '?#'));
    }

    public static function locale(string $path): ?string
    {
        foreach (explode('&', (string) parse_url($path, PHP_URL_QUERY)) as $parameter) {
            [$key, $value] = array_pad(explode('=', $parameter, 2), 2, null);
            if ($key === 'lang') {
                return in_array($value, ['en', 'ar'], true) ? $value : null;
            }
        }

        return null;
    }

    /** Query-specific rules win over path-only rules. A fragment is never sent by a browser. */
    public static function keys(string $path): array
    {
        [$address] = explode('#', $path, 2);
        [$pathname, $query] = array_pad(explode('?', $address, 2), 2, null);
        $generic = self::key($pathname);

        return $query === null ? [$generic] : [self::key($pathname.'?'.self::query($query, sort: true)), $generic];
    }

    public static function reserved(string $path): bool
    {
        $path = strtolower(self::pathname($path));

        return in_array($path, ['/', '/shop', '/brands', '/branches', '/flash', '/faqs', '/journal'], true) || preg_match(
            '~^/(?:api|assets|preview|auth|cart|checkout|account|order-drafts|track|maintenance|up|storage|vendor|flash|faqs|\.well-known)(?:/|$)|^/(?:robots\.txt|sitemap(?:-[^/]*)?\.xml|favicon\.ico|manifest\.webmanifest)$~D',
            $path,
        ) === 1;
    }

    private static function key(string $address): string
    {
        return hash('sha256', $address);
    }

    private static function query(string $query, bool $sort = false): string
    {
        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $pairs[] = [rawurlencode(urldecode($key)), $value === null ? null : rawurlencode(urldecode($value))];
        }
        if ($sort) {
            usort($pairs, fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        }

        return implode('&', array_map(fn (array $pair): string => $pair[0].($pair[1] === null ? '' : '='.$pair[1]), $pairs));
    }
}
