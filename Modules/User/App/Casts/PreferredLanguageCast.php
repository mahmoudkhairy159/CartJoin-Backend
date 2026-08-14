<?php

declare(strict_types=1);

namespace Modules\User\App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\User\App\Enums\PreferredLanguageEnum;

/**
 * DATA-002 — persists `users.preferable_language` as the project-standard
 * integer-backed enum while keeping every existing consumer's contract
 * (Notification, API resources, requests) unchanged: they all read/write
 * the stable locale code string (e.g. "en"), never the raw integer.
 *
 * @implements CastsAttributes<string, string|PreferredLanguageEnum>
 */
class PreferredLanguageCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return PreferredLanguageEnum::from((int) $value)->code();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof PreferredLanguageEnum) {
            return $value->value;
        }

        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (int) $value;
        }

        return PreferredLanguageEnum::fromLocaleCode((string) $value)->value;
    }
}
