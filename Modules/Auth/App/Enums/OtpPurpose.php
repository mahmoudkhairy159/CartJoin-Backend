<?php

declare(strict_types=1);

namespace Modules\Auth\App\Enums;

/**
 * DATA-001 — integer-backed closed set, persisted as a non-null tinyInteger
 * (see the `o_t_ps` `purpose` column). Previously a string-backed enum with
 * no helper set, stored in a nullable string column — allowing null/
 * arbitrary purpose values that broke isolation between reset,
 * verification, and phone-change secrets.
 */
enum OtpPurpose: int
{
    case RegisterVerification = 1;
    case PhoneVerification = 2;
    case PhoneChange = 3;
    case PasswordReset = 4;
    case GuestPurchaseClaim = 5;
    case GuestOrderTracking = 6;
    case AccountSetup = 7;
    case EmailChange = 8;

    public function label(): string
    {
        return match ($this) {
            self::RegisterVerification => 'register_verification',
            self::PhoneVerification => 'phone_verification',
            self::PhoneChange => 'phone_change',
            self::PasswordReset => 'password_reset',
            self::GuestOrderTracking => 'guest_order_tracking',
            self::GuestPurchaseClaim => 'guest_purchase_claim',
            self::AccountSetup => 'account_setup',
            self::EmailChange => 'email_change',
        };
    }

    public static function fromLabel(string $label): ?self
    {
        return match ($label) {
            'register_verification' => self::RegisterVerification,
            'phone_verification' => self::PhoneVerification,
            'phone_change' => self::PhoneChange,
            'password_reset' => self::PasswordReset,
            'guest_purchase_claim' => self::GuestPurchaseClaim,
            'account_setup' => self::AccountSetup,
            'email_change' => self::EmailChange,
            default => null,
        };
    }

    public static function getValues(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }

    public static function getNames(): array
    {
        return array_map(fn ($case) => $case->name, self::cases());
    }

    public static function toArray(): array
    {
        return array_combine(
            array_map(fn ($case) => $case->name, self::cases()),
            array_map(fn ($case) => $case->value, self::cases())
        );
    }

    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }
}
