<?php

namespace Modules\Vendor\App\Enums;

/**
 * Verification status for a vendor document.
 *
 * Mirrors the `vendor_documents.status` enum column
 * (pending / approved / rejected). Admin-only — the vendor portal cannot set
 * this field directly (it defaults to `pending` on upload).
 */
enum VendorDocumentStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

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
     * Check if a value is a valid VendorDocumentStatus value.
     */
    public static function isValidValue(string $value): bool
    {
        return in_array($value, self::getValues(), true);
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
