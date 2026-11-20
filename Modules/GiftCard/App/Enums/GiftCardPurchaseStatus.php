<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Enums;

enum GiftCardPurchaseStatus: int
{
    case PENDING_PAYMENT = 1;
    case ACTIVE = 2;
    case CANCELLED = 3;
    case REFUNDED = 4;
    case REVIEW = 5;
    case REFUND_PENDING = 6;
    case REVERSED = 7;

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

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return str($this->key())->replace('_', ' ')->title()->toString();
    }
}
