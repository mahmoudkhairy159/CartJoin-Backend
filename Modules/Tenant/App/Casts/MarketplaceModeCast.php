<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\Tenant\App\Enums\MarketplaceMode;

/**
 * DATA-001: `tenant_settings.marketplace_mode` persists as a
 * tinyInteger-backed {@see MarketplaceMode}, but every external consumer
 * still reads/writes the pre-migration legacy string
 * ('single_vendor'/'multi_vendor'). This cast keeps that contract stable
 * while the column itself is a project-standard enum.
 */
class MarketplaceModeCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return MarketplaceMode::from((int) $value)->toLegacy();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof MarketplaceMode) {
            return $value->value;
        }

        if (is_int($value)) {
            return MarketplaceMode::from($value)->value;
        }

        return MarketplaceMode::fromLegacy((string) $value)->value;
    }
}
