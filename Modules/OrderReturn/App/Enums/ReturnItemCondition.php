<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Enums;

enum ReturnItemCondition: int
{
    case NEW = 1;
    case GOOD = 2;
    case DAMAGED = 3;
    case UNUSABLE = 4;

    public function label(): string
    {
        return match ($this) {
            self::NEW => __('orderreturn::app.return-item-condition.new'),
            self::GOOD => __('orderreturn::app.return-item-condition.good'),
            self::DAMAGED => __('orderreturn::app.return-item-condition.damaged'),
            self::UNUSABLE => __('orderreturn::app.return-item-condition.unusable'),
        };
    }

    /**
     * Whether goods in this condition may go back on the shelf at all
     * (REQ-053-004). The line's own `restock` flag is a second, independent
     * gate — both must pass.
     */
    public function isRestockable(): bool
    {
        return $this === self::NEW || $this === self::GOOD;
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
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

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

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
