<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;

class VendorRolePermissionTypeCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?VendorRolePermissionType
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof VendorRolePermissionType) {
            return $value;
        }

        return VendorRolePermissionType::tryFrom((int) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof VendorRolePermissionType) {
            return $value->value;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $enum = VendorRolePermissionType::fromLabel($value);
            return $enum?->value;
        }

        return $value;
    }
}
