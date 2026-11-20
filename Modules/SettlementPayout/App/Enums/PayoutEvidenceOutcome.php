<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum PayoutEvidenceOutcome: int
{
    case PAID = 1;
    case NOT_EXECUTED = 2;

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return __('settlementpayout::app.payout-evidence.'.$this->key());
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
        return is_numeric($value) && in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
