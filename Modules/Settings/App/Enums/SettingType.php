<?php

declare(strict_types=1);

namespace Modules\Settings\App\Enums;

/**
 * Value type of a registry setting.
 *
 * Mirrors Modules\Core\App\Models\CoreConfig's TYPE_* constants deliberately
 * (spec 032 research.md — Convention Over Invention), expressed as a backed
 * enum per the project's Enums convention. `file` is intentionally absent:
 * Settings stores typed scalars only; file-backed configuration stays in
 * Core's `core_configs` and the Tenant module's own upload pipeline.
 */
enum SettingType: string
{
    case STRING = 'string';
    case BOOLEAN = 'boolean';
    case NUMBER = 'number';

    /**
     * @return array<int, string>
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, string>
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * @return array<string, string>
     */
    public static function toArray(): array
    {
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidValue(string $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::STRING => 'String',
            self::BOOLEAN => 'Boolean',
            self::NUMBER => 'Number',
        };
    }

    /**
     * Coerce a raw (string) database value into this type's PHP representation.
     */
    public function cast(?string $raw): string|bool|float|int|null
    {
        if ($raw === null) {
            return null;
        }

        return match ($this) {
            self::STRING => $raw,
            self::BOOLEAN => (bool) (int) $raw,
            self::NUMBER => str_contains($raw, '.') ? (float) $raw : (int) $raw,
        };
    }

    /**
     * Coerce an inbound API value into the canonical string form stored in a
     * `value` text column.
     *
     * Booleans need this specifically: `(string) false` is the EMPTY STRING in
     * PHP, so a naive cast would persist a JSON `false` as `''` and it would
     * read back as `true` on the next `(bool) (int)` round trip. Since `cast()`
     * emits real JSON booleans (which is what makes an export payload directly
     * re-importable), every accepted boolean form — true/false, 1/0, "1"/"0" —
     * must funnel through here to '1'/'0'.
     */
    public function normalizeForStorage(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($this) {
            self::BOOLEAN => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            default => (string) $value,
        };
    }
}
