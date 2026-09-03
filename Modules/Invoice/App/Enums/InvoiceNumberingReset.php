<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Enums;

enum InvoiceNumberingReset: int
{
    case NEVER = 1;
    case YEARLY = 2;
    case MONTHLY = 3;

    public function label(): string
    {
        return match ($this) {
            self::NEVER => __('invoice::app.invoice-numbering-reset.never'),
            self::YEARLY => __('invoice::app.invoice-numbering-reset.yearly'),
            self::MONTHLY => __('invoice::app.invoice-numbering-reset.monthly'),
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

    /**
     * Sentinel `period` value for a sequence that never resets (data-model.md).
     */
    public const NEVER_RESET_PERIOD = '000000';

    /**
     * Compute the `invoice_number_sequences.period` value for this reset
     * policy as of the given instant.
     */
    public function periodFor(\DateTimeInterface $at): string
    {
        return match ($this) {
            self::NEVER => self::NEVER_RESET_PERIOD,
            self::YEARLY => $at->format('Y').'00',
            self::MONTHLY => $at->format('Ym'),
        };
    }
}
