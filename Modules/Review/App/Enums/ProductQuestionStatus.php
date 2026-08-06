<?php

declare(strict_types=1);

namespace Modules\Review\App\Enums;

// Int-backed and 1-indexed (project convention: 0 is never an enum value).
// Persisted as tinyInteger on `product_questions.status`.
enum ProductQuestionStatus: int
{
    case PENDING = 1;
    case PUBLISHED = 2;
    case HIDDEN = 3;

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('review::app.question-status.pending'),
            self::PUBLISHED => __('review::app.question-status.published'),
            self::HIDDEN => __('review::app.question-status.hidden'),
        };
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
