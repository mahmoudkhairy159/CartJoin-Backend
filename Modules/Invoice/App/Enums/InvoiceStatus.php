<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Enums;

enum InvoiceStatus: int
{
    case DRAFT = 1;
    case ISSUED = 2;
    case PAID = 3;
    case PARTIALLY_PAID = 4;
    case CANCELLED = 5;
    case CREDITED = 6;
    case PARTIALLY_CREDITED = 7;

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('invoice::app.invoice-status.draft'),
            self::ISSUED => __('invoice::app.invoice-status.issued'),
            self::PAID => __('invoice::app.invoice-status.paid'),
            self::PARTIALLY_PAID => __('invoice::app.invoice-status.partially-paid'),
            self::CANCELLED => __('invoice::app.invoice-status.cancelled'),
            self::CREDITED => __('invoice::app.invoice-status.credited'),
            self::PARTIALLY_CREDITED => __('invoice::app.invoice-status.partially-credited'),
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
     * Statuses that still permit InvoiceService::cancel() (REQ-078-007).
     *
     * @return list<int>
     */
    public static function cancellableValues(): array
    {
        return [
            self::DRAFT->value,
            self::ISSUED->value,
        ];
    }

    /**
     * Statuses from which a payment capture may move an invoice to `paid`.
     *
     * `CANCELLED`, `CREDITED` and `PARTIALLY_CREDITED` are deliberately
     * excluded: they are terminal or adjustment states reached by a
     * deliberate, audited transition (`InvoiceService::cancel()`,
     * `CreditNoteService`), and a late-running payment listener must never
     * silently overwrite one. Without this guard, a queued
     * `MarkInvoicePaidOnPaymentSucceeded` that lands after the invoice was
     * cancelled would flip a cancelled invoice back to `paid` while its only
     * order sits in `cancelled` — exactly the order/invoice divergence
     * REQ-079-007 forbids.
     *
     * @return list<int>
     */
    public static function payableValues(): array
    {
        return [
            self::DRAFT->value,
            self::ISSUED->value,
            self::PARTIALLY_PAID->value,
        ];
    }

    /**
     * Statuses from which a settled refund may move an invoice to
     * `credited` / `partially_credited`. Crediting presupposes money was
     * actually captured, so only paid (or already partially credited)
     * invoices qualify.
     *
     * @return list<int>
     */
    public static function creditableValues(): array
    {
        return [
            self::PAID->value,
            self::PARTIALLY_PAID->value,
            self::PARTIALLY_CREDITED->value,
        ];
    }
}
