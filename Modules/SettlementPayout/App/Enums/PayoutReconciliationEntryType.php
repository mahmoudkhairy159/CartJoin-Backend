<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum PayoutReconciliationEntryType: int
{
    case TRANSFER = 1;
    case RETURNED = 2;

    public function key(): string
    {
        return $this === self::TRANSFER ? 'transfer' : 'return';
    }

    public function label(): string
    {
        return __('settlementpayout::app.reconciliation-entry-type.'.$this->key());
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

    public static function isValidValue(int|string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT) !== false && in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
