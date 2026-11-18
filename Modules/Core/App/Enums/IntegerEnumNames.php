<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

use Illuminate\Support\Str;

trait IntegerEnumNames
{
    public function wireName(): string
    {
        return strtolower($this->name);
    }

    public static function fromWire(string $name): self
    {
        return self::tryFromWire($name) ?? throw new \ValueError("Unknown enum name: {$name}");
    }

    public static function tryFromWire(mixed $name): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->wireName() === $name) {
                return $case;
            }
        }

        return null;
    }

    public function label(): string
    {
        return Str::headline($this->wireName());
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
