<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum SettlementExceptionStatus: int
{
    case OPEN = 1;
    case ACKNOWLEDGED = 2;
    case RESOLVED = 3;

    public function key(): string
    {
        return strtolower($this->name);
    }

    public static function fromKey(string $key): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->key() === $key) {
                return $case;
            }
        }

        return null;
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
        return ctype_digit((string) $value) && self::tryFrom((int) $value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return __('settlementpayout::app.exceptions.status.'.str_replace('_', '-', $this->key()));
    }
}
