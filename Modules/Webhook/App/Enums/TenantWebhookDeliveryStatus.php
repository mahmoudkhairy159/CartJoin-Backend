<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Enums;

enum TenantWebhookDeliveryStatus: int
{
    case PENDING = 1;
    case DELIVERED = 2;
    case FAILED = 3;
    case EXHAUSTED = 4;
    case CANCELLED = 5;

    public function label(): string
    {
        return __(sprintf('webhook::app.delivery-status.%s', strtolower($this->name)));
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
        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }
}
