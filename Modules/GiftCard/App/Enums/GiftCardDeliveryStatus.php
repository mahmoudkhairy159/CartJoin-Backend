<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Enums;

enum GiftCardDeliveryStatus: int
{
    case QUEUED = 1;
    case SENDING = 2;
    case SENT = 3;
    case FAILED = 4;
    case CANCELLED = 5;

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
        return ucfirst($this->key());
    }
}
