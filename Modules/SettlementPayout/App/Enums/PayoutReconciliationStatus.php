<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum PayoutReconciliationStatus: int
{
    case QUEUED = 1;
    case MATCHED = 2;
    case UNMATCHED = 3;
    case DUPLICATE = 4;
    case RETURNED = 5;
    case MISMATCH = 6;

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return __('settlementpayout::app.reconciliation-status.'.$this->key());
    }

    public function needsReview(): bool
    {
        return ! in_array($this, [self::QUEUED, self::MATCHED], true);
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
