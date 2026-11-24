<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

enum ApplicationStatus: int
{
    case SUBMITTED = 1;
    case UNDER_REVIEW = 2;
    case APPROVED = 3;
    case REJECTED = 4;
    case PROVISIONED = 5;
    case CLOSED = 6;
    case CHANGES_REQUESTED = 7;

    public function label(): string
    {
        return __('subscription::app.ApplicationStatus.'.strtolower($this->name));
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
