<?php

declare(strict_types=1);

namespace Modules\Core\App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

/** Expose stable API status names while storing a one-based integer. */
final class IntegerEnumName implements CastsAttributes, SerializesCastableAttributes
{
    public function __construct(private readonly string $enum, private readonly ?string $wireEnum = null) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }
        $wire = $this->enum::from((int) $value)->wireName();

        return $this->wireEnum === null ? $wire : $this->wireEnum::from($wire);
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): int
    {
        if ($value instanceof $this->enum) {
            return $value->value;
        }

        return $this->enum::fromWire($value instanceof \BackedEnum ? $value->value : $value)->value;
    }
}
