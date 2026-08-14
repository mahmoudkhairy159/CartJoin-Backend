<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;

class TenantRolePermissionTypeCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?TenantRolePermissionType
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof TenantRolePermissionType) {
            return $value;
        }

        return TenantRolePermissionType::tryFrom((int) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof TenantRolePermissionType) {
            return $value->value;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $enum = TenantRolePermissionType::fromLabel($value);

            return $enum?->value;
        }

        return $value;
    }
}
