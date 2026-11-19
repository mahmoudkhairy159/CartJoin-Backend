<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Enums;

enum InvoiceSeries: string
{
    case STANDARD = 'standard';
    case CREDIT_NOTE = 'credit_note';
    // Reserved, not exposed by any endpoint per spec Out of Scope.
    case PROFORMA = 'proforma';

    public function label(): string
    {
        return match ($this) {
            self::STANDARD => __('invoice::app.invoice-series.standard'),
            self::CREDIT_NOTE => __('invoice::app.invoice-series.credit-note'),
            self::PROFORMA => __('invoice::app.invoice-series.proforma'),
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
        return in_array((string) $value, self::getValues(), true);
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
     * Short, human-readable prefix used by InvoiceNumberGenerator when
     * formatting `invoices.invoice_number` / `credit_notes.credit_note_number`.
     */
    public function prefix(): string
    {
        return match ($this) {
            self::STANDARD => 'INV',
            self::CREDIT_NOTE => 'CN',
            self::PROFORMA => 'PF',
        };
    }

    public function sequenceCode(): int
    {
        return match ($this) {
            self::STANDARD => 1,
            self::CREDIT_NOTE => 2,
            self::PROFORMA => 3,
        };
    }
}
