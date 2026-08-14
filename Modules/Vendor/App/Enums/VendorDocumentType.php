<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Enums;

/**
 * Document category for a vendor's uploaded verification files.
 *
 * Mirrors the `vendor_documents.type` integer column
 * (1 = trade_license / 2 = tax_certificate / 3 = bank_statement /
 * 4 = identity_document / 5 = other).
 */
enum VendorDocumentType: int
{
    case TRADE_LICENSE = 1;
    case TAX_CERTIFICATE = 2;
    case BANK_STATEMENT = 3;
    case IDENTITY_DOCUMENT = 4;
    case OTHER = 5;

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
     * Check if a value is a valid VendorDocumentType value.
     */
    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    /**
     * Check if a name is a valid VendorDocumentType name.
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
            self::TRADE_LICENSE => 'Trade License',
            self::TAX_CERTIFICATE => 'Tax Certificate',
            self::BANK_STATEMENT => 'Bank Statement',
            self::IDENTITY_DOCUMENT => 'Identity Document',
            self::OTHER => 'Other',
        };
    }
}
