<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

enum MarketingTestAcceptanceKind: int
{
    case EMAIL_TEST = 1;
    case CART_SMS_TEST = 2;
    case REVIEW_INBOX = 3;
    case REVIEW_SMS_TEST = 4;

    public function label(): string
    {
        return strtolower($this->name);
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

    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
