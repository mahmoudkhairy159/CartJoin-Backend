<?php

declare(strict_types=1);

namespace Modules\Product\App\Enums;

enum ProductReviewAction: int
{
    case SUBMITTED = 1;
    case APPROVED = 2;
    case REJECTED = 3;
    case INVALIDATED = 4;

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

    public function label(): string
    {
        return __('product::app.review.actions.'.strtolower($this->name));
    }
}
