<?php

declare(strict_types=1);

namespace Modules\Seo\App\Enums;

// Int-backed. Persisted as unsignedSmallInteger on `seo_redirects.type`.
//
// NOTE — recorded exception to the general "first valid enum value is 1"
// convention (see specs/072-seo/research.md R7): HTTP redirect status codes
// are a domain-standard closed set fixed by RFC 9110, and persisting them as
// their actual code is the only value-preserving choice. The non-negotiable
// parts of Constitution Principle III remain satisfied: the column is an
// integer type (not a database-native enum), and `0` is never a value.
enum SeoRedirectType: int
{
    case MOVED_PERMANENTLY = 301;
    case FOUND = 302;

    public function label(): string
    {
        return match ($this) {
            self::MOVED_PERMANENTLY => __('seo::app.redirect-type.moved-permanently'),
            self::FOUND => __('seo::app.redirect-type.found'),
        };
    }

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
