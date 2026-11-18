<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Enums;

use Illuminate\Support\Str;

trait PromotionKindHelpers
{
    public function label(): string
    {
        return Str::headline($this->name);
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
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }
}
