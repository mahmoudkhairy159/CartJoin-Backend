<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Enums;

use ValueError;

enum MarketplaceMode: int
{
    case SINGLE_VENDOR = 1;
    case MULTI_VENDOR = 2;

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
            self::SINGLE_VENDOR => 'single_vendor',
            self::MULTI_VENDOR => 'multi_vendor',
        };
    }

    public static function fromLegacy(string $value): self
    {
        return match ($value) {
            'single_vendor' => self::SINGLE_VENDOR,
            'multi_vendor' => self::MULTI_VENDOR,
            default => throw new ValueError("Invalid marketplace mode: {$value}"),
        };
    }
}
