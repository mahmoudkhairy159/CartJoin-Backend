<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Enums;

/**
 * Verification status for a vendor document.
 *
 * Mirrors the `vendor_documents.status` integer column
 * (1 = pending / 2 = approved / 3 = rejected). Admin-only — the vendor portal
 * cannot set this field directly (it defaults to `pending` on upload).
 */
enum VendorDocumentStatus: int
{
    case PENDING = 1;
    case APPROVED = 2;
    case REJECTED = 3;

    /**
     * Get all enum values as an array (for Rule::in(...) validation).
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    /**
     * Check if a value is a valid VendorDocumentStatus value.
     */
    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid VendorDocumentStatus name.
     */
    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    /**
     * Get a human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
        };
    }
}
