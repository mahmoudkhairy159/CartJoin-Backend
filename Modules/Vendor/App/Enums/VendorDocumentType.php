<?php

namespace Modules\Vendor\App\Enums;

/**
 * Document category for a vendor's uploaded verification files.
 *
 * Mirrors the free-form `vendor_documents.type` string column — a whitelist
 * of accepted kinds so the admin/vendor surfaces validate against one source
 * of truth.
 */
enum VendorDocumentType: string
{
    case TRADE_LICENSE = 'trade_license';
    case TAX_CERTIFICATE = 'tax_certificate';
    case BANK_STATEMENT = 'bank_statement';
    case IDENTITY_DOCUMENT = 'identity_document';
    case OTHER = 'other';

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
     * Check if a value is a valid VendorDocumentType value.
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
            self::TRADE_LICENSE => 'Trade License',
            self::TAX_CERTIFICATE => 'Tax Certificate',
            self::BANK_STATEMENT => 'Bank Statement',
            self::IDENTITY_DOCUMENT => 'Identity Document',
            self::OTHER => 'Other',
        };
    }
}
