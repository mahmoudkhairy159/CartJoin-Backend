<?php

declare(strict_types=1);

namespace Modules\Cart\App\Enums;

enum CartRecoveryReason: int
{
    case DISABLED = 1;
    case SOURCE_TEST = 2;
    case CART_MISSING = 3;
    case CART_CHANGED = 4;
    case CART_EMPTY = 5;
    case CART_EXPIRED = 6;
    case ACCOUNT_INELIGIBLE = 7;
    case RELATIONSHIP_INELIGIBLE = 8;
    case CONSENT_MISSING = 9;
    case NOTICE_CHANGED = 10;
    case CONTACT_UNVERIFIED = 11;
    case CONTACT_CHANGED = 12;
    case PURCHASE_OBSERVED = 13;
    case FREQUENCY_LIMIT = 14;
    case TRANSPORT_UNAVAILABLE = 15;
    case ATTEMPT_FAILED = 16;
    case DEADLINE = 17;
    case STORE_INELIGIBLE = 18;
    case CART_UNAVAILABLE = 19;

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
