<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Enums;

use ValueError;

enum TaxMode: int
{
    case INCLUSIVE = 1;
    case EXCLUSIVE = 2;
    case NONE = 3;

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

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return str($this->name)->replace('_', ' ')->title()->toString();
    }

    /**
     * The pre-DATA-001 string value stored/accepted everywhere outside this
     * model (validation registry, resources, API payloads). Keeping this
     * mapping means every existing consumer is unaffected by the underlying
     * tinyInteger column.
     */
    public function toLegacy(): string
    {
        return match ($this) {
            self::INCLUSIVE => 'inclusive',
            self::EXCLUSIVE => 'exclusive',
            self::NONE => 'none',
        };
    }

    public static function fromLegacy(string $value): self
    {
        return match ($value) {
            'inclusive' => self::INCLUSIVE,
            'exclusive' => self::EXCLUSIVE,
            'none' => self::NONE,
            default => throw new ValueError("Invalid tax mode: {$value}"),
        };
    }
}
