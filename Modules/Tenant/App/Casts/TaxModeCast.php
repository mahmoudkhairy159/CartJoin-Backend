<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\Tenant\App\Enums\TaxMode;

/**
 * DATA-001: `tenant_settings.tax_mode` persists as a tinyInteger-backed
 * {@see TaxMode}, but every external consumer (validation registry,
 * resources, filters, API payloads) still reads/writes the pre-migration
 * legacy string ('inclusive'/'exclusive'/'none'). This cast keeps that
 * contract stable while the column itself is a project-standard enum.
 */
class TaxModeCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return TaxMode::from((int) $value)->toLegacy();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof TaxMode) {
            return $value->value;
        }

        if (is_int($value)) {
            return TaxMode::from($value)->value;
        }

        return TaxMode::fromLegacy((string) $value)->value;
    }
}
