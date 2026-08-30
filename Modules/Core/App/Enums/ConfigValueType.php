<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

/**
 * The value type of a registry-declared configuration key.
 *
 * SINGLE SOURCE OF TRUTH for the platform's configuration type vocabulary.
 * Both typed key/value registries use it:
 *
 *   - Core's `core_config` registry -> `core_configs` table (public/branding
 *     configuration, including FILE-backed keys).
 *   - Settings' `settings_registry` -> `platform_settings` / `tenant_settings`
 *     (typed scalars only; a FILE key is never registered there).
 *
 * It replaces the previous pair of parallel declarations — CoreConfig's
 * `TYPE_*` string constants plus CoreConfigRepository::castValue(), and
 * Modules\Settings\App\Enums\SettingType with its own cast()/
 * normalizeForStorage() — which had already begun to drift: Core cast booleans
 * to int and numbers to float, Settings cast booleans to bool and numbers to
 * int|float. Both behaviours are preserved here as two explicitly named
 * methods on one enum (see cast() vs castNumeric()) so the difference is a
 * documented choice of wire format rather than an accident of which module you
 * happen to be in.
 *
 * `string` is the backing type (not int) because these values are persisted in
 * the `type` VARCHAR column of both tables and are echoed on already-published
 * API responses; a tinyInteger backing would be a breaking data migration for
 * no gain. The project's "enums are tinyInteger" convention applies to model
 * status/state columns, not to this registry vocabulary.
 */
enum ConfigValueType: string
{
    case STRING = 'string';
    case BOOLEAN = 'boolean';
    case NUMBER = 'number';

    /**
     * A stored file path, exposed as a public URL. Only Core registers keys of
     * this type — Settings stores typed scalars and delegates file-backed
     * configuration to Core's upload pipeline.
     */
    case FILE = 'file';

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
            self::FILE => 'File',
        };
    }

    /**
     * Coerce a raw column value into this type's canonical PHP representation:
     * real booleans, and int-or-float depending on whether the stored number
     * has a decimal point.
     *
     * This is the form the Settings module emits, and it is what makes an
     * export payload directly re-importable — a JSON `true` round-trips back
     * through normalizeForStorage() unchanged.
     *
     * FILE resolves to the raw stored path; turning that path into a public
     * URL needs the model instance, so it stays with the caller that has one.
     */
    public function cast(?string $raw): string|bool|float|int|null
    {
        if ($raw === null) {
            return null;
        }

        return match ($this) {
            self::STRING, self::FILE => $raw,
            self::BOOLEAN => (bool) (int) $raw,
            self::NUMBER => str_contains($raw, '.') ? (float) $raw : (int) $raw,
        };
    }

    /**
     * Coerce a raw column value into the NUMERIC JSON form Core's config
     * endpoints have always emitted: a boolean as `0`/`1`, and a number always
     * as a float.
     *
     * Kept distinct from cast() on purpose. The admin/tenant/user config
     * clients are already integrated against this shape, so switching Core to
     * canonical types would change `maintenance_mode` from `0` to `false` and
     * `auth_user_otp_ttl_minutes` from `5.0` to `5` on live responses. New
     * registries should prefer cast().
     */
    public function castNumeric(?string $raw): string|float|int|null
    {
        if ($raw === null) {
            return null;
        }

        return match ($this) {
            self::STRING, self::FILE => $raw,
            self::BOOLEAN => (int) $raw,
            self::NUMBER => (float) $raw,
        };
    }

    /**
     * Coerce an inbound API value into the canonical string form stored in a
     * `value` text column.
     *
     * Booleans need this specifically: `(string) false` is the EMPTY STRING in
     * PHP, so a naive cast would persist a JSON `false` as `''`. Every accepted
     * boolean form — true/false, 1/0, "1"/"0" — funnels through here to
     * '1'/'0'.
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
