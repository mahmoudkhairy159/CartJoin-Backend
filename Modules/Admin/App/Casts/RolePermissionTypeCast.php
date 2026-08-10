<?php

declare(strict_types=1);

namespace Modules\Admin\App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Enums\RolePermissionType;

class RolePermissionTypeCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?RolePermissionType
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof RolePermissionType) {
            return $value;
        }

        return RolePermissionType::tryFrom((int) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof RolePermissionType) {
            return $value->value;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $enum = RolePermissionType::fromLabel($value);
            return $enum?->value;
        }

        return $value;
    }
}
