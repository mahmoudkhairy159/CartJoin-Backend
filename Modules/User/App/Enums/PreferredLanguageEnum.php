<?php

declare(strict_types=1);

namespace Modules\User\App\Enums;

use Modules\BaseModule\App\Enums\LocaleEnum;

/**
 * DATA-002 — the project-standard persisted representation of
 * `users.preferable_language`. Integer-backed (never a database-native
 * enum), tinyInteger column, first value is 1. Case order/values are frozen
 * once shipped — do not renumber existing cases.
 *
 * The locale *code* (e.g. "en", "ar") used by config/API/translation stays
 * owned by `Modules\BaseModule\App\Enums\LocaleEnum`; this enum only maps
 * each of those codes to its persisted integer via `fromLocaleCode()` /
 * `toLocaleEnum()`.
 */
enum PreferredLanguageEnum: int
{
    case English = 1;
    case Arabic = 2;
    case French = 3;
    case German = 4;
    case Spanish = 5;
    case Italian = 6;
    case Portuguese = 7;
    case Russian = 8;
    case Chinese = 9;
    case Japanese = 10;
    case Korean = 11;
    case Turkish = 12;
    case Dutch = 13;
    case Polish = 14;
    case Swedish = 15;
    case Danish = 16;
    case Finnish = 17;
    case Norwegian = 18;
    case Czech = 19;
    case Hungarian = 20;
    case Romanian = 21;
    case Slovak = 22;
    case Bulgarian = 23;
    case Croatian = 24;
    case Greek = 25;
    case Hebrew = 26;
    case Indonesian = 27;
    case Malay = 28;
    case Thai = 29;
    case Vietnamese = 30;
    case Ukrainian = 31;
    case Persian = 32;
    case Hindi = 33;
    case Bengali = 34;
    case Urdu = 35;
    case Swahili = 36;

    public static function default(): self
    {
        return self::English;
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
            array_column(self::cases(), 'value')
        );
    }

    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return $this->toLocaleEnum()->label();
    }

    /** Map a `LocaleEnum` string code (e.g. "en") to its persisted integer case. */
    public static function fromLocaleCode(string $code): self
    {
        $locale = LocaleEnum::from($code);

        return self::cases()[array_search($locale->name, array_column(LocaleEnum::cases(), 'name'), true)];
    }

    /** Map the persisted integer back to the `LocaleEnum` string code case. */
    public function toLocaleEnum(): LocaleEnum
    {
        return LocaleEnum::cases()[array_search($this->name, array_column(self::cases(), 'name'), true)];
    }

    public function code(): string
    {
        return $this->toLocaleEnum()->value;
    }
}
