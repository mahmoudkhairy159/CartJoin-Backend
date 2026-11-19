<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

enum MerchantBillingLifecycleEventKind: int
{
    case OPENED = 1;
    case PAYMENT_FAILED = 2;
    case PAYMENT_RECOVERED = 3;
    case SERVICE_RESTORED = 4;
    case TERM_APPLIED = 5;
    case RESOLVED_NO_CHARGE = 6;
    case VOIDED = 7;
    case INTENTIONAL_CANCEL = 8;
    case CANCELLATION_SCHEDULED = 9;
    case CANCELLATION_REVOKED = 10;
    case CAPTURE_OBSERVED = 11;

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

    public static function isValidValue(int|string $value): bool
    {
        return is_numeric($value) && in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
